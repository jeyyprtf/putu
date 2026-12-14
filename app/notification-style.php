<?php

require_once __DIR__ . '/pai-preferences.php';
require_once __DIR__ . '/notification-storage.php';

const NOTIFICATION_STYLE_FILE = 'pai-reminder-copy.json';

const NOTIFICATION_VARIANTS = [
    'default' => [
        'deadline' => ['Ada tugas yang perlu kamu cek.', 'Ini pengingat untuk tugasmu.'],
        'urgent' => ['Batas pengumpulan sudah dekat.', 'Tenggat tugas ini sebentar lagi.'],
        'news' => ['Ada kabar dari kelasmu.', 'Cek pengumuman kelas yang baru.'],
    ],
    'formal' => [
        'deadline' => ['Mohon periksa tenggat tugas berikut.', 'Berikut pengingat pengumpulan tugas.'],
        'urgent' => ['Batas pengumpulan tugas segera berakhir.', 'Mohon periksa tugas dengan tenggat terdekat.'],
        'news' => ['Berikut pengumuman terbaru untuk kelas Anda.', 'Mohon perhatikan informasi terbaru dari kelas.'],
    ],
    'semangat' => [
        'deadline' => ['Yuk, cek tugas ini dan mulai dari satu langkah kecil!', 'Masih ada waktu buat lanjut. Semangat!'],
        'urgent' => ['Tenggatnya sudah dekat. Yuk, fokus selesaikan bagian terakhir!', 'Sedikit lagi, semangat! Tenggatnya makin dekat.'],
        'news' => ['Ada kabar kelas baru. Yuk, cek bareng!', 'Info terbaru sudah masuk. Yuk, luangkan waktu buat baca!'],
    ],
    'gen_z' => [
        'deadline' => ['Biar nggak kelewat, cek tugas ini dulu.', 'Heads up, ada tugas yang perlu dicek.'],
        'urgent' => ['Tenggat mepet nih. Cek tugasnya dulu, ya.', 'Deadline udah deket. Saatnya cek yang satu ini.'],
        'news' => ['Ada info baru nih dari kelas.', 'Heads up, kabar kelas baru aja masuk.'],
    ],
    'bestie' => [
        'deadline' => ['Bestie, tugas yang ini udah kamu cek belum?', 'Coba cek tugas yang satu ini kalau sempat, ya.'],
        'urgent' => ['Tenggatnya udah dekat. Aku ingetin biar nggak kelewat.', 'Dikit lagi nih waktunya. Cek tugasnya dulu, yuk.'],
        'news' => ['Aku bawain kabar terbaru dari kelasmu.', 'Ada pengumuman buat kelasmu, nih.'],
    ],
    'sweet' => [
        'deadline' => ['Kalau ada waktu, yuk cek tugas ini pelan-pelan.', 'Sayang, aku ingetin tugasmu dulu, ya.'],
        'urgent' => ['Tenggatnya sebentar lagi. Yuk, fokus ke bagian yang tersisa.', 'Aku ingetin pelan-pelan, batas pengumpulannya sudah dekat.'],
        'news' => ['Ada satu kabar dari kelas yang bisa kamu baca saat senggang.', 'Ini kabar baru dari kelasmu. Boleh dicek sebentar, ya.'],
    ],
];

function notification_style_validate(mixed $variants): ?array
{
    if (!is_array($variants)) return null;
    $result = [];
    foreach (['deadline', 'urgent', 'news'] as $kind) {
        $lines = $variants[$kind] ?? null;
        if (!is_array($lines) || !array_is_list($lines) || count($lines) !== 2) return null;
        foreach ($lines as $line) {
            if (!is_string($line) || !preg_match("/^[\\p{L}][\\p{L}\\p{M} ,.!?'’-]{4,89}$/uD", trim($line))
                || preg_match('/(?:www\\.|https?|\\.(?:com|net|org|id)\\b)/i', $line)) return null;
            $result[$kind][] = trim($line);
        }
        if (mb_strtolower($result[$kind][0]) === mb_strtolower($result[$kind][1])) return null;
    }
    return $result;
}

function notification_style_cache(): array
{
    $directory = notification_state_dir();
    $file = $directory . '/' . NOTIFICATION_STYLE_FILE;
    static $checkedAt = [];
    static $cache = [];

    if (($checkedAt[$file] ?? 0) <= time()) {
        $checkedAt[$file] = time() + 30;
        $cache[$file] = [];
        $raw = @file_get_contents($file, false, null, 0, 32768);
        $value = $raw === false ? null : json_decode($raw, true);
        if (($value['version'] ?? null) !== 1 || !is_array($value['presets'] ?? null)) return [];
        foreach (PAI_PRESETS as $id => $label) {
            $variants = notification_style_validate($value['presets'][$id] ?? null);
            if ($variants !== null) $cache[$file][$id] = $variants;
        }
    }
    return $cache[$file];
}

function notification_style_intro(array $item, ?int $now = null): string
{
    if (!in_array($item['channel'], ['telegram', 'whatsapp'], true)
        || ($item['reminder_style'] ?? true) === false || $item['kind'] === 'test') return '';

    $preset = $item['preset'] ?? 'default';
    if (!isset(NOTIFICATION_VARIANTS[$preset])) $preset = 'default';
    $variant = $item['kind'] !== 'deadline' ? 'news'
        : (strtotime($item['deadline']) - ($now ?? time()) <= 3 * 3600 ? 'urgent' : 'deadline');
    $lines = (notification_style_cache()[$preset] ?? NOTIFICATION_VARIANTS[$preset])[$variant];
    // Choose a stable variant within the current urgency group.
    $key = implode('/', [$item['id_user'] ?? 0, $item['source_id'] ?? 0, $item['version'] ?? '', $item['channel']]);
    $index = (int) (crc32($key) % count($lines));
    $nickname = $item['nickname'] ?? '';
    $line = $lines[$index];
    if ($preset === 'bestie' || $preset === 'sweet') {
        if ($nickname === '' && $preset === 'bestie') {
            $nickname = match ($item['user_gender'] ?? '') {
                'male' => 'Bro', 'female' => 'Bes', default => '',
            };
        }
        if ($nickname !== '') $line = preg_replace('/^(?:bestie|bes|bro|sayang),\s*/iu', '', $line);
    }
    return $nickname === '' ? $line : $nickname . ', ' . lcfirst($line);
}
