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

test('hide overdue follow-up filters records and the rendered list before generation', async () => {
    const result = await answer({ ...input, today: '2026-12-08', time: '10:00',
        question: 'yang udah terlambat gausa ditampilkan',
        history: [{ q: 'Tugasku apa aja?', a: 'Ini daftarnya.', route: { intent: 'tugas', range: 'semua', status: 'belum' } }],
    }, async () => { throw new Error('No LLM call needed for an explicit filter on a known task list'); });
    assert.equal(result.error, undefined);
    assert.equal(result.tokens, 0);
    assert.doesNotMatch(result.answer, /Tugas dekat|Terlambat/);
    assert.match(result.answer, /Tugas nanti/);
    assert.equal(result.history.at(-1).route.hideLate, true);
});

test('short query does not get blamed for expensive routing retries', async () => {
    let calls = 0;
    const result = await answer(input, async () => {
        calls++;
        return calls === 1 ? { usage: 510, text: 'Boleh.' }
            : { usage: 540, text: '{"intent":"progres","range":"semua"}' };
    });
    assert.equal(calls, 2);
    assert.equal(result.tokens, 1050);
    assert.match(result.answer, /1 dari 4 tugas selesai/);
    assert.doesNotMatch(result.answer, /terlalu panjang/);
});

test('stress: six personas across 144 messages with long history and provider failures', async () => {
    const { presets } = require('../pai/tones.cjs');
    const schedule = Array.from({ length: 9 }, (_, i) => ({
        date: input.tomorrow, course: 'Kuliah ' + i, start: '08:00',
        end: i === 8 ? '19:30' : '11:00', status: 'rutin',
    }));
    await Promise.all(Object.keys(presets).map(async preset => {
        let history = Array.from({ length: 25 }, (_, i) => ({ q: 'Pertanyaan ' + i, a: 'A'.repeat(160) }));
        let summary = '';
        for (let i = 0; i < 24; i++) {
            const fail = i % 3;
            const result = await answer({ ...input, history, summary,
                question: 'okay bro besok aku ada matkul apa dan jam berapa aku beres sermua matkul',
                data: { ...input.data, schedule }, preferences: { preset, emoji_enabled: false },
            }, async (system, data) => {
                assert.match(system, new RegExp(presets[preset].split('.')[0]));
                assert.equal(data.records.schedule.length, 8);
                if (fail === 1) return { error: 'timeout' };
                if (fail === 2) return { usage: 180, text: '{"answer":' };
                return { usage: 180, text: '{"answer":"Berikut jadwal untuk besok 💡"}' };
            });
            assert.equal(result.error, [undefined, 'answer_timeout', 'answer_json'][fail]);
            assert.match(result.answer, /Kuliah 0/);
            assert.match(result.answer, /berakhir pukul 19.30 WIB/);
            assert.doesNotMatch(result.answer, /💡/);
            assert.ok(result.history.length <= 25);
            assert.ok(result.summary.length <= 200);
            if (i === 0) assert.equal(result.history.length, 5);
            history = result.history;
            summary = result.summary;
        }
    }));
});

test('expired tasks remain hidden for legacy sessions and empty results', async () => {
    const result = await answer({ ...input, today: '2026-12-15',
        question: 'yang udah terlambat gausa ditampilkan', history: [{ q: 'Tugas?', a: 'Ada tugas lama.' }],
    }, async () => { throw new Error('Unexpected model request'); });
    assert.equal(result.error, undefined);
    assert.equal(result.answer, 'Tidak ada tugas yang belum melewati tenggat untuk periode itu.');
    assert.equal(result.tokens, 0);
});

test('an exact date compares the last class against 3 pm and lusa only shows that day', async () => {
    const noProvider = async () => { throw new Error('Explicit date answers must come from the timetable'); };
    const base = { ...input, today: '2026-12-08', tomorrow: '2026-12-09', scheduleThrough: '2026-12-20',
        data: { ...input.data, schedule: [
            { date: '2026-12-09', course: 'Kelas Besok', start: '09:00', end: '10:00' },
            { date: '2026-12-10', course: 'Kelas Lusa', start: '08:00', end: '14:00' },
            { date: '2026-12-16', course: 'Analisis Proses Bisnis', start: '13:00', end: '15:30' },
            { date: '2026-12-16', course: 'Kuliah Batal', status: 'batal', start: '16:00', end: '18:00' },
        ] },
    };
    const first = await answer({ ...base, question: 'bro untuk tgl 16 aku jam 3 dah selesai kuliah belum ya? aku jam 3 sore ada jadwal nonton' }, noProvider);
    assert.equal(first.error, undefined);
    assert.match(first.answer, /Belum selesai pada pukul 15.00 WIB.*berakhir pukul 15.30 WIB/);
    assert.match(first.answer, /Analisis Proses Bisnis/);
    assert.doesNotMatch(first.answer, /Kelas Besok|Kelas Lusa/);
    const follow = await answer({ ...base, history: first.history, question: 'kalo lusa?' }, noProvider);
    assert.match(follow.answer, /Kelas Lusa[\s\S]*berakhir pukul 14.00 WIB/);
    assert.doesNotMatch(follow.answer, /Kelas Besok|Analisis Proses Bisnis/);

    for (const question of ['jadwal 16 Desember?', 'jadwal 2026-12-16?', 'jadwal 16/12/2026?']) {
        const result = await answer({ ...base, question }, noProvider);
        assert.match(result.answer, /Analisis Proses Bisnis/);
        assert.doesNotMatch(result.answer, /Kelas Besok|Kelas Lusa/);
    }
    for (const [question, expected] of [
        ['jadwal 31 Februari?', /tidak valid/],
        ['jadwal 25 Desember?', /di luar rentang/],
        ['jadwal 17 Desember?', /Tidak ada jadwal/],
    ]) {
        const result = await answer({ ...base, question }, noProvider);
        assert.match(result.answer, expected);
    }
});

test('urgent tasks are open, upcoming and due within seven days, including follow-ups', async () => {
    const noProvider = async () => { throw new Error('Deadline filter should be deterministic'); };
    const base = { ...input, today: '2026-12-08', time: '12:05', data: { ...input.data, tasks: [
        { id: 1, title: 'Lewat', deadline: '2026-12-08 10:00', status: 'todo' },
        { id: 2, title: 'Perlu Segera', deadline: '2026-12-14 14:36', status: 'todo' },
        { id: 3, title: 'Masih Jauh', deadline: '2026-12-16 09:00', status: 'todo' },
        { id: 4, title: 'Sudah Selesai', deadline: '2026-12-09 09:00', status: 'done' },
    ] } };
    const initial = await answer({ ...base, question: 'bro ada tugas yang belum kukerjakan yang deadline nya mepet ga?' }, noProvider);
    assert.equal(initial.error, undefined);
    assert.deepEqual(initial.history.at(-1).taskIds, [2]);
    const follow = await answer({ ...base, history: initial.history, question: 'yang terlambat gausah dihitung' }, noProvider);
    for (const result of [initial, follow]) {
        assert.match(result.answer, /Perlu Segera/);
        assert.doesNotMatch(result.answer, /Lewat|Masih Jauh|Sudah Selesai/);
    }
});

test('chat voice stays consistent and class facts are grounded in the current turn', async () => {
    const preferences = { preset: 'formal', answer_length: 'singkat' };
    const result = await answer({ ...input, preferences, question: 'Tugas mana yang belum selesai?',
        history: [{ q: 'Tenggatnya kapan?', a: 'Tenggat lama sudah berubah.' }],
    }, async (system, data) => {
        assert.match(system, /saya–Anda/);
        assert.match(system, /tanpa memperkenalkan diri/);
        if (!data.records) return { usage: 100, text: '{"intent":"tugas","range":"semua"}' };
        assert.match(system, /Fakta hanya dari records giliran ini/);
        assert.match(system, /Riwayat hanya untuk memahami maksud/);
        return { usage: 90, text: '{"answer":"Berikut tugas Anda yang masih terbuka."}' };
    });
    assert.equal(result.error, undefined);
    assert.match(result.answer, /tugas Anda yang masih terbuka/);
});

test('an invalid provider response is explained without replacing the last useful turn', async () => {
    const history = [{ q: 'Jadwal besok?', a: 'Ada kelas.', route: { intent: 'jadwal' } }];
    const result = await answer({ ...input, history, question: 'Halo, boleh tanya?' },
        async () => ({ usage: 80, text: 'Tidak ada format JSON.' }));
    assert.equal(result.error, 'route_json');
    assert.equal(result.tokens, 160);
    assert.deepEqual(result.history, history);
});
