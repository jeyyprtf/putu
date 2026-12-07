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
    assert.match(result.answer, /1\. Tugas dekat[^\n]*\n2\. Tugas nanti/);
    assert.equal(result.history.length, 5);
    assert.equal(result.history[0].q, 'Pertanyaan 26');
    assert.equal(result.summary, 'User ingin prioritas besok.');
});

test('unrecognized intent does not forward records, and incomplete usage bills confirmed calls only', async () => {
    const invalid = await answer(input, async (_, data) => {
        assert.equal(data.records, undefined);
        return { usage: 27, text: '{"intent":"arbitrary_sql"}' };
    });
    assert.equal(invalid.tokens, 27);
    assert.equal(invalid.answer, null);
    const incomplete = await answer(input, async (_, data) => data.records
        ? { text: '{"answer":"unmetered"}' }
        : { usage: 60, text: '{"intent":"progres","range":"semua"}' });
    assert.equal(incomplete.tokens, 60);
    assert.equal(incomplete.answer, null);
    assert.equal(incomplete.usageUnknown, true);
});
