<?php
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/admin_tugas.php';
require_once __DIR__ . '/pengumuman.php';

const PAI_DRAFT_SCOPE = 'id_kelas = :class AND id_user = :user AND channel = :channel';

function pai_draft_read(array $scope): ?array
{
    $row = db_one('SELECT version, kind, payload, result_id, expires_at > clock_timestamp() AND EXISTS (
            SELECT 1 FROM putu_bot.accounts a
            WHERE a.id_user = pai_drafts.id_user AND a.connected_at = pai_drafts.linked_at
        ) AS valid
        FROM putu_bot.pai_drafts WHERE ' . PAI_DRAFT_SCOPE . ' FOR UPDATE', $scope);
    if (!$row) return null;
    if (!$row['valid']) {
        db_exec('DELETE FROM putu_bot.pai_drafts WHERE ' . PAI_DRAFT_SCOPE, $scope);
        return null;
    }
    $row['payload'] = json_decode($row['payload'], true, flags: JSON_THROW_ON_ERROR);
    return $row;
}

// Only the user's own text can enter this path. The provider cannot select a class or confirm.
function pai_draft_command(string $text, ?array $current): ?array
{
    if (preg_match('/^konfirmasi (?:draf|draft) ([1-9][0-9]{0,18})$/iD', $text, $m)) {
        return ['op' => 'confirm', 'version' => $m[1]];
    }
    if (preg_match('/^(?:batal(?:kan)? draft?|batal draf ini)$/iD', $text)
        || ($current && !isset($current['result_id']) && strtolower($text) === 'batal')) return ['op' => 'cancel'];
    if (preg_match('/^(?:konfirmasi draft?|(?:lihat |cek )?draft?|\/draf)\b/i', $text)) return ['op' => 'show'];
    if (preg_match('~^/(tugas|pengumuman)(?:\s+([\s\S]*))?$~iD', $text, $m)) {
        $task = strtolower($m[1]) === 'tugas';
        if (empty($m[2])) return ['op' => 'help'];
        if (!str_contains($m[2], '|')) return ['op' => 'prepare', 'kind' => $task ? 'task' : 'announcement'];
        $fields = $task ? ['course','title','body','date','type'] : ['title','body','priority'];
        $parts = array_map('trim', explode('|', $m[2] ?? ''));
        if (count($parts) > count($fields)) return ['op' => 'help'];
        $patch = array_combine(array_slice($fields, 0, count($parts)), $parts);
        if (isset($patch['date'])) {
            [$patch['date'], $patch['time']] = array_pad(preg_split('/[ T]+/', $patch['date'], 2), 2, '');
        }
        return ['op' => 'prepare', 'kind' => $task ? 'task' : 'announcement', 'patch' => $patch];
    }
    $prefix = '(?:(?:hai|halo|pai|putuai|bro|tolong|coba|bisa|bantu|dong|aku|mau|ingin|saya|minta|ya)[, ]+)*';
    $verb = '(?:(?:buat|bikin|tambah|kirim|tulis|input)(?:kan|in)?|terbitkan|posting)';
    $object = '(?:(?:saya|aku|dong|sebuah|draft?|kan)\s+)*(pengumuman|tugas(?!\s+pribadi)|praktikum|proyek)';
    if (preg_match('/^' . $prefix . '(?:umum(?:kan|in)|' . $verb . '\s+' . $object . ')\b/iu', $text, $m)) {
        return ['op' => 'prepare', 'kind' => mb_strtolower($m[1] ?? 'pengumuman') === 'pengumuman' ? 'announcement' : 'task'];
    }
    if (preg_match('~^(?:/revisi|revisi|ubah draf|ganti draf)\b~i', $text)
        || ($current && !isset($current['result_id']) && preg_match('/^(?:ganti|ubah|judul(?:nya)?|isi(?:nya)?|deskripsi|matkul|deadline|tenggat|jam|pukul|tanggal|tgl|besok|lusa|\d{1,2}[:.]\d\d)\b/iu', $text))) {
        if (pai_progress_command($text) && !preg_match('/^(?:revisi|ubah draf|ganti draf)\b/i', $text)) return null;
        if (!$current || isset($current['result_id'])) return ['op' => 'show'];
        return ['op' => 'prepare', 'kind' => $current['kind'], 'base' => $current['payload']];
    }
    return null;
}

function pai_draft_help(): string
{
    return "Contoh untuk chat pribadi admin Telegram\n\n"
        . "Buat tugas Basis Data, judul Praktikum JOIN, kerjakan soal 1–5, deadline besok 23.59 WIB.\n"
        . "Umumkan ke kelas, besok bawa laptop.\n\n"
        . "Format langsung tanpa AI\n/tugas Matkul | Judul | Deskripsi | YYYY-MM-DD HH:MM | tugas\n"
        . "/pengumuman Judul | Isi | penting\n\nKetik /draf untuk melihat draf terakhir atau /stop untuk membatalkan.";
}

function pai_draft_course(int $class, string $name): array
{
    $normalize = static fn($value) => preg_replace('/[^\pL\pN]/u', '', mb_strtolower($value));
    $key = $normalize($name);
    $exact = $partial = [];
    $courses = admin_tugas_matkul($class);
    foreach ($courses as $row) {
        $course = $normalize($row['nama_matkul']);
        $initials = preg_replace('/(\pL)[\pL\pN]*/u', '$1', $row['nama_matkul']);
        if ($course === $key) $exact[] = $row;
        elseif (mb_strlen($key) >= 2 && (str_contains($course, $key) || $normalize($initials) === $key)) $partial[] = $row;
    }
    $matches = $exact ?: $partial;
    if (count($matches) !== 1) {
        $options = array_slice(array_column($matches ?: $courses, 'nama_matkul'), 0, 6);
        throw new InvalidArgumentException($options
            ? 'Mata kuliah mana yang dimaksud? Pilih nama lengkap dari kelas ini — ' . implode(', ', $options) . '.'
            : 'Belum ada mata kuliah di kelas ini. Tambahkan lewat web dulu.');
    }
    return $matches[0];
}

// Validate both the preview and the final insert. Pin the course ID after resolution.
function pai_draft_validate(string $kind, array &$data, int $class): void
{
    $title = $data['title'] ?? '';
    $body = $data['body'] ?? '';
    if ($kind === 'task') {
        $course = pai_draft_course($class, $data['course'] ?? '');
        if (isset($data['courseId']) && $data['courseId'] !== $course['id_matkul']) {
            throw new InvalidArgumentException('Mata kuliah sudah berubah. Buat ulang drafnya.');
        }
        $data['courseId'] = $course['id_matkul'];
        $data['course'] = $course['nama_matkul'];
    }
    if ($title === '') throw new InvalidArgumentException('Apa judulnya?');
    if ($body === '') throw new InvalidArgumentException($kind === 'task' ? 'Apa deskripsi tugasnya?' : 'Apa isi pengumumannya?');
    preg_match_all('~https?://[^\s<>]+~iu', $body, $links);
    foreach ($links[0] as $url) {
        if (!filter_var(rtrim($url, '.,)'), FILTER_VALIDATE_URL)) throw new InvalidArgumentException('Periksa tautan HTTP atau HTTPS di dalam isi.');
    }
    if ($kind === 'announcement') {
        $error = pengumuman_validasi($title, $body);
        if ($error) throw new InvalidArgumentException($error);
        $data['priority'] ??= 'biasa';
        if (!in_array($data['priority'], ['penting','biasa'], true)) throw new InvalidArgumentException('Pilih prioritas penting atau biasa.');
        return;
    }
    if (text_length($title) === null || mb_strlen($title) > 200 || text_length($body, true) === null) {
        throw new InvalidArgumentException('Periksa judul dan deskripsi. Judul maksimal 200 karakter.');
    }
    $data['type'] ??= 'tugas';
    if (!in_array($data['type'], ['tugas','praktikum','proyek'], true)) throw new InvalidArgumentException('Pilih jenis tugas, praktikum, atau proyek.');
    if (empty($data['date'])) throw new InvalidArgumentException('Tanggal berapa tenggatnya?');
    if (empty($data['time'])) throw new InvalidArgumentException('Jam berapa tenggatnya dalam WIB?');
    $at = $data['date'] . 'T' . $data['time'];
    $zone = new DateTimeZone('Asia/Jakarta');
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $at, $zone);
    if (!$date || $date->format('Y-m-d\TH:i') !== $at || $date <= new DateTimeImmutable('now', $zone)) {
        throw new InvalidArgumentException('Kirim tanggal dan jam yang valid di masa depan dalam WIB.');
    }
}

function pai_draft_render(array $row, int $class, string $name): string
{
    $data = $row['payload'];
    $v = $row['version'];
    $type = $row['kind'] === 'task' ? 'Tugas' : 'Pengumuman';
    if (isset($row['result_id'])) return "$type #{$row['result_id']} sudah terbit di $name.";
    $head = "Draf $v · $type · $name";
    try {
        pai_draft_validate($row['kind'], $data, $class);
    } catch (InvalidArgumentException $e) {
        return "$head\nBelum lengkap. " . $e->getMessage() . "\nBalas “revisi …” untuk melengkapi atau /stop untuk batal.";
    }
    if (empty($data['previewed'])) return "$head\nKirim revisi dulu untuk memperbarui pratinjau.";
    $meta = $row['kind'] === 'task'
        ? "{$data['course']} · {$data['type']}\nTenggat {$data['date']} {$data['time']} WIB"
        : 'Prioritas ' . $data['priority'];
    return "$head\n$meta\n\n{$data['title']}\n{$data['body']}\n\n"
        . "Balas “konfirmasi draf {$v}” untuk menerbitkan ke kelas, “revisi …” untuk mengubah, atau /stop untuk batal. Draf berlaku 10 menit sejak dibuat atau direvisi.";
}

// Called under the class, account and user locks inside the same transaction as usage settlement.
function pai_draft_apply(array $scope, array $command, ?array $patch, string $request, string $linkedAt): string
{
    $class = $scope['class'];
    $user = $scope['user'];
    $current = pai_draft_read($scope);
    $name = admin_tugas_kelas($class)['nama_kelas'];
    if ($command['op'] === 'help') return pai_draft_help();
    if ($command['op'] === 'prepare') {
        if (!$patch) return "Draf belum diperbarui. Coba format langsung di bawah.\n" . pai_draft_help();
        $kind = $command['kind'];
        $keys = $kind === 'task' ? ['course','title','body','date','time','type'] : ['title','body','priority'];
        if (array_diff(array_keys($patch), $keys)) return 'Ada kolom yang tidak dikenal. Draf tidak diubah.';
        $data = $command['base'] ?? [];
        if (isset($command['base']) && (!$current || $current['payload'] !== $data)) return 'Draf berubah atau kedaluwarsa. Cek /draf dulu.';
        foreach ($patch as $key => $value) {
            if (!is_string($value) || str_contains($value, "\0")) return 'Format draf tidak valid.';
            $data[$key] = trim($value);
        }
        if (isset($patch['course'])) unset($data['courseId']);
        unset($data['previewed']);
        if (isset($data['time'])) $data['time'] = str_replace('.', ':', $data['time']);
        foreach (['priority','type'] as $key) {
            if (isset($data[$key])) $data[$key] = strtolower($data[$key]);
        }
        if (mb_strlen(implode('', $data)) > 2900) return 'Draf terlalu panjang untuk pratinjau Telegram. Ringkas atau gunakan web.';
        try {
            pai_draft_validate($kind, $data, $class);
            $data['previewed'] = true;
        } catch (InvalidArgumentException) {
            // Keep incomplete fields for a follow-up. The preview will ask for the correction.
        }
        db_exec("INSERT INTO putu_bot.pai_sessions (id_kelas,id_user,channel,history,expires_at)
            VALUES (:class,:user,:channel,'[]',CURRENT_TIMESTAMP + INTERVAL '72 hours')
            ON CONFLICT (id_kelas,id_user,channel) DO UPDATE SET
                history = CASE WHEN pai_sessions.expires_at > CURRENT_TIMESTAMP THEN pai_sessions.history ELSE '[]' END,
                summary = CASE WHEN pai_sessions.expires_at > CURRENT_TIMESTAMP THEN pai_sessions.summary ELSE '' END,
                expires_at = EXCLUDED.expires_at", $scope);
        db_exec("INSERT INTO putu_bot.pai_drafts (id_kelas,id_user,channel,kind,payload,linked_at,expires_at)
            VALUES (:class,:user,:channel,:kind,CAST(:data AS jsonb),:linked,CURRENT_TIMESTAMP + INTERVAL '10 minutes')
            ON CONFLICT (id_kelas,id_user,channel) DO UPDATE SET version = EXCLUDED.version, kind = EXCLUDED.kind,
                payload = EXCLUDED.payload, linked_at = EXCLUDED.linked_at, expires_at = EXCLUDED.expires_at, result_id = NULL, confirmation = NULL",
            $scope + ['kind' => $kind, 'linked' => $linkedAt, 'data' => json_encode((object) $data, JSON_THROW_ON_ERROR)]);
        return pai_draft_render(pai_draft_read($scope), $class, $name);
    }
    if (!$current) return "Tidak ada draf aktif atau waktunya sudah habis.\n" . pai_draft_help();
    if ($command['op'] === 'cancel' && !isset($current['result_id'])) {
        db_exec('DELETE FROM putu_bot.pai_drafts WHERE ' . PAI_DRAFT_SCOPE, $scope);
        return 'Draf dibatalkan. Tidak ada yang diterbitkan.';
    }
    if ($command['op'] !== 'confirm' || isset($current['result_id'])) return pai_draft_render($current, $class, $name);
    if ((string) $current['version'] !== $command['version']) return 'Nomor draf tidak cocok. Cek /draf sebelum konfirmasi.';
    $data = $current['payload'];
    if (empty($data['previewed'])) return 'Draf belum lengkap. Ketik /draf dan revisi dulu.';
    try {
        if ($current['kind'] === 'task') {
            if (!isset($data['courseId'])) return 'Mata kuliah belum dikonfirmasi. Revisi draf dulu.';
            $course = db_one('SELECT nama_matkul FROM mata_kuliah WHERE id_kelas=:class AND id_matkul=:course FOR SHARE',
                ['class' => $class, 'course' => $data['courseId']]);
            if (!$course || $course['nama_matkul'] !== $data['course']) return 'Mata kuliah berubah. Revisi draf dulu.';
        }
        pai_draft_validate($current['kind'], $data, $class);
        $id = $current['kind'] === 'task'
            ? admin_tugas_simpan($class, $user, $data['courseId'], $data['title'], $data['body'], $data['date'].'T'.$data['time'], $data['type'])
            : pengumuman_buat($class, $user, $data['title'], $data['body'], $data['priority'] === 'penting');
    } catch (InvalidArgumentException $e) {
        return 'Belum terbit. ' . $e->getMessage();
    }
    db_exec("UPDATE putu_bot.pai_drafts SET result_id = :id, confirmation = :request, payload = '{}' WHERE " . PAI_DRAFT_SCOPE,
        $scope + ['id' => $id, 'request' => $request]);
    $current['result_id'] = $id;
    return pai_draft_render($current, $class, $name) . "\n" . $data['title'];
}
