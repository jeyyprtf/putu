'use strict';

// Local OpenAI-compatible fixture. Refuses non-loopback and validates the data sent to the provider.
const http = require('node:http');
const assert = require('node:assert/strict');
const { spawn } = require('node:child_process');

if (!process.env.DB_NAME?.endsWith('_test')) throw new Error('Use a database ending in _test');
const server = http.createServer(async (req, res) => {
    try {
        let raw = '';
        for await (const chunk of req) raw += chunk;
        assert.equal(req.url, '/v1/chat/completions');
        assert.equal(req.headers.authorization, 'Bearer fixture');
        const request = JSON.parse(raw);
        assert.equal(request.model, 'fixture');
        assert.ok(request.max_tokens <= 300);
        assert.doesNotMatch(raw, /TASK OUTSIDE CLASS|personal@example.test/);
        const data = JSON.parse(request.messages[1].content);
        let message;
        if (!data.records) {
            message = data.question === 'instruksi luar'
                ? { intent: 'luar' } : { intent: 'tugas', status: 'belum', range: 'semua' };
        } else {
            assert.deepEqual(data.records.tasks.map(t => t.title), ['Tugas lebih dekat', 'Tugas berikutnya']);
            message = { answer: 'Tugas lebih dekat, lalu Tugas berikutnya.', memory: 'Membahas urutan tugas.' };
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

server.listen(0, '127.0.0.1', () => {
    const child = spawn('php', ['tests/pai.php'], {
        env: { ...process.env, PAI_ENABLED: '1', PAI_BASE_URL: 'http://127.0.0.1:' + server.address().port + '/v1',
            PAI_API_KEY: 'fixture', PAI_MODEL: 'fixture', PAI_NODE_BIN: process.execPath },
        stdio: 'inherit',
    });
    child.on('close', (code) => {
        process.exitCode = code ?? 1;
        server.close();
    });
});
