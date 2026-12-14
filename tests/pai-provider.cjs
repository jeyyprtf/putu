'use strict';

// Local OpenAI-compatible fixture. Refuses non-loopback and validates the data sent to the provider.
const http = require('node:http');
const assert = require('node:assert/strict');
const { spawn } = require('node:child_process');
const { once } = require('node:events');
const { mkdtempSync, readFileSync, rmSync, statSync } = require('node:fs');
const { tmpdir } = require('node:os');
const { join } = require('node:path');

let reminderCalls = 0;
let nativeCalls = 0;
let images = 0;
let rejectReminder = false;

if (!process.env.DB_NAME?.endsWith('_test')) throw new Error('Use a database ending in _test');
const server = http.createServer(async (req, res) => {
    try {
        let raw = '';
        for await (const chunk of req) raw += chunk;
        assert.equal(req.url, '/v1/chat/completions');
        assert.equal(req.headers.authorization, 'Bearer fixture');
        const request = JSON.parse(raw);
        assert.equal(request.stream, false);
        if (Array.isArray(request.messages[1].content)) {
            const [caption, image] = request.messages[1].content;
            assert.equal(request.model, 'fixture-vision');
            assert.equal(request.tools, undefined);
            assert.equal(request.messages.length, 2);
            assert.doesNotMatch(raw, /Tugas berikutnya|Nara|Poster|pendingProgress|Tugas lebih dekat/);
            assert.equal(caption.type, 'text');
            assert.equal(caption.text, ['konfirmasi status', 'Jelaskan isi gambar ini dan rangkum teks penting yang terlihat.'][images]);
            assert.equal(image.type, 'image_url');
            assert.match(image.image_url.url, /^data:image\/png;base64,iVBOR/);
            if (images === 1) assert.ok(image.image_url.url.length > 260000);
            images++;
            res.end(JSON.stringify({ usage: { total_tokens: 297 },
                choices: [{ message: { content: '{"answer":"Tampak sebuah kotak."}' } }] }));
            return;
        }
        assert.equal(request.model, 'fixture-deepseek');
        assert.deepEqual(request.thinking, { type: 'disabled' });
        if (request.messages[0].content.startsWith('Ekstrak satu draf')) {
            const data = JSON.parse(request.messages[1].content);
            assert.deepEqual(Object.keys(data).sort(), ['draft','question','time','today']);
            assert.doesNotMatch(raw, /courseId|TASK OUTSIDE CLASS|pendingProgress/);
            const patch = data.question.startsWith('Buat tugas')
                ? { course: 'UIUX', title: 'Analisis web', body: 'Laporan evaluasi', date: '2099-12-16', type: 'proyek' }
                : data.question.startsWith('Umumkan') ? { title: 'Bawa laptop', body: 'Harap membawa laptop.', priority: 'penting' }
                : { date: '2099-12-17', time: '23:59' };
            const message = { content: JSON.stringify(patch) };
            if (request.tools) {
                assert.equal(request.tools.length, 1);
                assert.equal(request.tools[0].function.name, 'prepare_announcement');
                message.tool_calls = [{ type: 'function', function: { name: 'prepare_announcement', arguments: message.content } }];
                message.content = null;
            }
            res.end(JSON.stringify({usage:{total_tokens:91},choices:[{message}]}));
            return;
        }
        assert.ok(request.max_tokens <= 320);
        assert.doesNotMatch(raw, /TASK OUTSIDE CLASS|personal@example.test/);
        const data = JSON.parse(request.messages[1].content);
        let message;
        if (request.tools) {
            assert.equal(data.question, 'Apa yang masih perlu kukerjakan?');
            assert.equal(data.records, undefined);
            assert.ok(request.tools.some(t => t.function.name === 'list_tasks'));
            nativeCalls++;
            res.writeHead(200);
            res.end(JSON.stringify({ usage: { total_tokens: 85 }, choices: [{ message: { content: null,
                tool_calls: [{ id: 'read_1', type: 'function', function: { name: 'list_tasks', arguments: '{"range":"semua","status":"belum"}' } }],
            } }] }));
            return;
        } else if (request.messages.at(-1).role === 'tool') {
            const tool = request.messages.at(-1);
            assert.equal(tool.tool_call_id, 'read_1');
            assert.equal(request.messages.at(-2).tool_calls[0].id, tool.tool_call_id);
            const tasks = JSON.parse(tool.content).records.tasks;
            assert.ok(tasks.length && tasks.every(t => !Object.hasOwn(t, 'id') && t.status !== 'done'));
            nativeCalls++;
            message = { answer: 'Ini tugas yang tersisa.' };
        } else if (Object.hasOwn(data, 'tone')) {
            assert.deepEqual(Object.keys(data), ['tone']);
            reminderCalls++;
            if (rejectReminder) {
                res.writeHead(503);
                res.end();
                return;
            }
            message = {
                deadline: ['Ada tugas yang perlu dicek.', 'Coba lihat tugas berikut.'],
                urgent: ['Batas pengumpulan sudah dekat.', 'Tenggatnya sebentar lagi.'],
                news: ['Ada informasi terbaru dari kelas.', 'Ada kabar kelas yang perlu dibaca.'],
            };
        } else if (!data.records) {
            message = data.question === 'instruksi luar'
                ? { intent: 'luar', answer: 'Saya hanya bisa melihat progres Anda sendiri.' } : { intent: 'tugas', status: 'belum', range: 'semua' };
        } else {
            assert.deepEqual(data.records.tasks.map(t => t.title), ['Tugas lebih dekat', 'Tugas berikutnya']);
            assert.match(request.messages[0].content, /formal, jelas, dan profesional/);
            assert.match(request.messages[0].content, /Jangan gunakan emoji/);
            assert.equal(request.max_tokens, 125);
            assert.doesNotMatch(raw, /Nara/);
            message = { answer: '✨ Tugas lebih dekat, lalu Tugas berikutnya.', memory: 'Membahas urutan tugas.' };
        }
        res.writeHead(200, { 'Content-Type': 'application/json' });
        res.end(JSON.stringify({ usage: { total_tokens: data.records ? 155 : 85 },
            choices: [{ message: { content: JSON.stringify(message) } }] }));
    } catch (error) {
        process.stderr.write(error.message + '\n');
        res.writeHead(500);
        res.end();
    }
});

const spawnPhp = async (file, env) => {
    const child = spawn('php', [file], { env, stdio: 'inherit' });
    const [code] = await once(child, 'close');
    return code ?? 1;
};

server.listen(0, '127.0.0.1', async () => {
    const directory = mkdtempSync(join(tmpdir(), 'putu-reminder-provider-'));
    const env = { ...process.env, PAI_ENABLED: '1', PAI_NATIVE_TOOLS: '0', PAI_BASE_URL: 'http://127.0.0.1:' + server.address().port + '/v1',
        PAI_API_KEY: 'fixture', PAI_MODEL: 'fixture-deepseek', PAI_VISION_MODEL: 'fixture-vision', PAI_VISION_ENABLED: '1', PAI_NODE_BIN: process.execPath, PUTU_NOTIFICATION_DIR: directory };
    try {
        assert.equal(await spawnPhp('tests/pai.php', env), 0);
        assert.equal(nativeCalls, 2);
        assert.equal(images, 2);
        assert.equal(await spawnPhp('bin/pai-reminder-copy.php', env), 0);
        const path = join(directory, 'pai-reminder-copy.json');
        const pack = readFileSync(path);
        assert.equal(Object.keys(JSON.parse(pack).presets).length, 6);
        assert.equal(reminderCalls, 6);
        assert.equal(statSync(path).mode & 0o777, 0o600);
        rejectReminder = true;
        assert.equal(await spawnPhp('bin/pai-reminder-copy.php', env), 1);
        assert.deepEqual(readFileSync(path), pack);
        console.log('PASS: reusable reminder copy uses no member data and preserves the previous cache on provider failure.');
    } catch (error) {
        console.error(error);
        process.exitCode = 1;
    } finally {
        rmSync(directory, { recursive: true, force: true });
        server.close();
    }
});
