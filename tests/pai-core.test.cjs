'use strict';

const assert = require('node:assert/strict');
const test = require('node:test');
const { answer } = require('../pai/assistant.cjs');

const input = {
    question: 'Apa yang perlu aku lakukan besok?', today: '2026-12-07', tomorrow: '2026-12-08',
    endWeek: '2026-12-13', summary: '', history: [],
    data: {
        tasks: [
            { title: 'Tugas nanti', deadline: '2026-12-08 13:00', status: 'todo' },
            { title: 'Tugas selesai', deadline: '2026-12-08 08:00', status: 'done' },
            { title: 'Tugas dekat', deadline: '2026-12-08 09:00', status: 'doing' },
            { title: 'Tugas minggu depan', deadline: '2026-12-14 09:00', status: 'todo' },
        ],
        schedule: [{ date: '2026-12-08', course: 'Basis Data' }, { date: '2026-12-09', course: 'Algoritma' }],
        announcements: [{ date: '2026-12-08', title: 'Pengumuman fixture' }],
        progress: { total: 4, done: 1, doing: 1 },
    },
};

test('briefing includes records for the selected date', async () => {
    let called = 0;
    const result = await answer(input, async (_, data) => {
        called++;
        if (called === 1) return { usage: 10, text: '{"intent":"briefing","range":"besok","status":"belum"}' };
        assert.deepEqual(data.records.schedule.map(s => s.course), ['Basis Data']);
        assert.deepEqual(data.records.announcements.map(a => a.title), ['Pengumuman fixture']);
        assert.deepEqual(data.records.tasks.map(t => t.title), ['Tugas dekat', 'Tugas nanti']);
        return { usage: 20, text: '{"answer":"Ada Basis Data dan dua tugas."}' };
    });
    assert.equal(result.answer, 'Ada Basis Data dan dua tugas.');
    assert.equal(result.tokens, 30);
});

test('history compresses to a summary and recent turns, with a maximum of 25 turns', async () => {
    const history = Array.from({length: 30}, (_, i) => ({ q: 'Pertanyaan ' + i, a: 'Jawaban ' + i }));
    const result = await answer({...input, history}, async (_, data) => {
        if (!data.records) return { usage: 10, text: '{"intent":"prioritas","range":"besok"}' };
        assert.equal(data.compress, true);
        assert.deepEqual(data.records.tasks.map(t => t.title), ['Tugas dekat', 'Tugas nanti']);
        return { usage: 20, text: '{"answer":"Kerjakan Tugas dekat dulu.","memory":"User ingin prioritas besok."}' };
    });
    assert.equal(result.tokens, 30);
    assert.match(result.answer, /1\. Tugas dekat[\s\S]*\n\n2\. Tugas nanti/);
    assert.equal(result.history.length, 5);
    assert.equal(result.history[0].q, 'Pertanyaan 26');
    assert.equal(result.summary, 'User ingin prioritas besok.');
});

test('unrecognized intent does not forward records, and incomplete usage bills confirmed calls only', async () => {
    const invalid = await answer(input, async (_, data) => {
        assert.equal(data.records, undefined);
        return { usage: 27, text: '{"intent":"arbitrary_sql"}' };
    });
    assert.equal(invalid.tokens, 54);
    assert.equal(invalid.error, 'route_invalid');
    assert.match(invalid.answer, /konteks/);
    const incomplete = await answer(input, async (_, data) => data.records
        ? { text: '{"answer":"unmetered"}' }
        : { usage: 60, text: '{"intent":"progres","range":"semua"}' });
    assert.equal(incomplete.tokens, 60);
    assert.match(incomplete.answer, /1 dari 4 tugas selesai/);
    assert.equal(incomplete.error, 'answer_usage');
    assert.equal(incomplete.usageUnknown, true);
});

test('social and privacy replies use the preset without sending class records or nickname', async () => {
    let history = [];
    const preferences = { preset: 'bestie', nickname: 'Ken', emoji_enabled: false };
    for (const [question, reply] of [
        ['Hei beo', 'Heii!'],
        ['Kalo bikinin kopi?', 'Aku cuma bisa nemenin lewat chat.'],
        ['Kalo cek progres tugas temenku?', 'Progres temanmu privat.'],
    ]) {
        const result = await answer({ ...input, question, history, preferences }, async (system, data) => {
            assert.match(system, /sahabat/);
            assert.equal(data.records, undefined);
            assert.doesNotMatch(JSON.stringify(data), /Ken/);
            return { usage: 80, text: JSON.stringify({ intent: 'luar', answer: reply + '✨' }) };
        });
        assert.equal(result.answer, (history.length ? '' : 'Ken, ') + reply);
        history = result.history;
    }
    assert.equal(history.length, 3);
});

test('truncated progress response keeps verified figures and bills both calls', async () => {
    const result = await answer({ ...input, question: 'tugas tugasku apa aman semua?' }, async (_, data) =>
        data.records ? { usage: 200, text: '{"answer":"Belum' }
            : { usage: 100, text: '{"intent":"progres","range":"semua"}' });
    assert.match(result.answer, /1 dari 4 tugas selesai\.\n\n1\. Tugas dekat/);
    assert.equal(result.error, 'answer_json');
    assert.equal(result.tokens, 300);
});

test('default and formal schedules keep verified details separate from conversational copy', async () => {
    const course = { date: input.today, course: 'Pemrograman Web', start: '10:00', end: '12:30',
        room: 'Lab Komputer 1 · Gedung Teknik', type: 'Luring', status: 'rutin' };
    const ask = (preset, schedule) => answer({ ...input, question: 'Hari ini kuliah apa?',
        preferences: { preset, emoji_enabled: preset !== 'formal' }, data: { ...input.data, schedule } },
    async (_, data) => ({ usage: 100, text: JSON.stringify(data.records
        ? { answer: schedule.length === 1 ? 'Hari ini ada kuliah' : 'Ini jadwal hari ini.', closing: 'Semangat! 💪🏻' }
        : { intent: 'jadwal', range: 'hari_ini' }) }));
    const one = await ask('default', [course]);
    assert.equal(one.answer, 'Hari ini ada kuliah Pemrograman Web\n  - Pukul: 10.00 – 12.30 WIB\n  - Lab Komputer 1\n  - Gedung Teknik\n  - Luring\n\nSemangat! 💪🏻');
    const many = await ask('formal', [course, { ...course, course: 'Basis Data', room: null, type: 'Daring' }]);
    assert.match(many.answer, /Basis Data\n  - Pukul: .* WIB\n  - Daring\n\nSemangat!$/);
    assert.doesNotMatch(many.answer, /null|💪|rutin/);
});

test('HTTP-success prose is retried for routing and accepted for a scoped final answer', async () => {
    let calls = 0;
    const result = await answer({ ...input, question: 'bisa track progres tugasku?' }, async (system, data) => {
        calls++;
        if (calls === 1) {
            assert.equal(data.records, undefined);
            return { usage: 100, text: 'Bisa, saya bantu pantau tugas Anda.' };
        }
        if (calls === 2) {
            assert.match(system, /wajib berupa objek JSON/);
            assert.equal(data.records, undefined);
            return { usage: 110, text: '{"intent":"progres","range":"semua"}' };
        }
        assert.deepEqual(data.records.progressAllDates, { total: 4, done: 1, doing: 1 });
        return { usage: 140, text: 'Satu dari empat tugas sudah selesai.' };
    });
    assert.equal(calls, 3);
    assert.match(result.answer, /^Satu dari empat tugas sudah selesai\.\n\n1\. Tugas dekat/);
    assert.equal(result.tokens, 350);
});
