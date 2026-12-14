<?php

require_once __DIR__ . '/tugas.php';
require_once __DIR__ . '/pai-tasks.php';

const PAI_PROGRESS_LABELS = ['todo' => 'Belum dikerjakan', 'doing' => 'Sedang dikerjakan', 'done' => 'Selesai'];

function pai_normalize_command(string $question): string
{
    $text = mb_strtolower(rtrim(trim($question), '.!?'));
    $text = preg_replace('/\s+/', ' ', $text);
    if (str_ends_with($question, '?') && $text === 'konfirmasi status') return 'konfirmasi';
    $text = preg_replace('/^semua (?:sudah|udah) selesai[, ]+(?=tandai )/', '', $text);
    $text = preg_replace('/^(?:(?:oke|okay|bro|tolong|enggak|nggak|bisa|bantu|pai|dong)\b[\s,]+)+(?=(?:uabh|ubah|update|ganti|set|tandai|jadikan|tandain|ubahin|selesaikan)\b)/', '', $text);
    $text = preg_replace('/^(?:uabh|ubahin)\b/', 'ubah', $text);
    $text = preg_replace('/^tandain\b/', 'tandai', $text);
    $text = preg_replace('/^selesaikan (.+)$/', 'tandai $1 selesai', $text);
    if (!preg_match('/^(?:konfirmasi|batal)\b/', $text)) $text = preg_replace('/ (?:dong|ya)$/', '', $text);
    $text = preg_replace('/^ubah status (?:selesai|sedang dikerjakan|belum dikerjakan) di tugas /', 'ubah tugas ', $text);
    $text = preg_replace('/^(?:yang|yg) (pertama|kedua|ketiga|keempat|kelima|keenam|ketujuh|\d+) (?:udah|sudah) (?:selesai|beres|kelar)$/',
        'tandai nomor $1 selesai', $text);
    return preg_replace('/ (?:udah|sudah) (?:selesai|beres|kelar)$/', ' selesai', $text);
}

function pai_progress_command(string $question): bool
{
    $text = pai_normalize_command($question);
    if (preg_match('/^(?:konfirmasi(?: stat\w*)?|batal(?: status)?)$/', $text)) return true;
    if (str_ends_with($question, '?') && preg_match('/^(?:yang|yg) /i', $question)) return false;
    return preg_match('/^(?:ubah|update|ganti|set|tandai|jadikan)\b/', $text)
        && preg_match('/\b(?:status(?:nya)?|tugas\w*|selesai|dikerjakan|kelar|beres)\b/', $text);
}

function pai_progress_targets(int $class, int $user, int|string $selector, ?bool $personal = null): array
{
    $source = pai_task_source();
    $params = compact('class', 'user');
    $scope = $personal === null ? '' : ($personal ? ' AND personal' : ' AND NOT personal');
    $sql = "SELECT id, title, course, personal, status,
        to_char(deadline AT TIME ZONE 'Asia/Jakarta', 'YYYY-MM-DD HH24:MI') AS deadline
        $source WHERE archived_at IS NULL $scope";
    if (is_int($selector)) return db_all($sql . ' AND id = :selector', $params + compact('selector'));
    $needle = mb_strtolower(trim($selector));
    if ($needle === '') return [];
    $rows = db_all($sql . ' AND strpos(lower(title), :needle) = 1 ORDER BY title, id LIMIT 26', $params + compact('needle'));
    if (count($rows) > 25) return $rows;
    if ($rows) {
        $exact = array_filter($rows, static fn($row) => mb_strtolower($row['title']) === $needle);
        return array_values($exact ?: $rows);
    }
    // Only suggest close spellings for a preview. Never fuzzy-match a confirmation.
    if (strlen($needle) < 4 || strlen($needle) > 100) return [];
    $distance = strlen($needle) >= 7 ? 2 : 1;
    $rows = db_all($sql . ' AND abs(octet_length(title) - :length) <= :distance ORDER BY id LIMIT 251',
        $params + ['length' => strlen($needle), 'distance' => $distance]);
    if (count($rows) > 250) return [];
    return array_values(array_filter($rows, static fn($row) => levenshtein(mb_strtolower($row['title']), $needle) <= $distance));
}

function pai_task_description(array $row): string
{
    return preg_replace('/\s+/', ' ', $row['title'] . ($row['personal'] ? ' · Pribadi' : '')
        . ' · ' . ($row['course'] ?: 'Tanpa mata kuliah') . ' · ' . ($row['deadline'] ? $row['deadline'] . ' WIB' : 'Tanpa tenggat'));
}

function pai_apply_progress(int $class, int $user, array $change): bool
{
    $id = (int) $change['id'];
    $status = $change['status'];
    // Coordinate with concurrent edits from the web before comparing the preview.
    if ($id > 0) {
        db_one('SELECT id_tugas FROM tugas WHERE id_tugas = :id FOR UPDATE', compact('id'));
        db_one('SELECT status FROM progres_tugas WHERE id_tugas = :id AND id_user = :user FOR UPDATE', compact('id', 'user'));
    } else {
        db_one('SELECT status FROM tugas_pribadi WHERE id_tugas_pribadi = :id AND id_user = :user FOR UPDATE',
            ['id' => -$id, 'user' => $user]);
    }
    $target = pai_progress_targets($class, $user, $id)[0] ?? null;
    if (!$target || !isset(PAI_PROGRESS_LABELS[$status])) return false;
    // JSONB reorders keys, compare values strictly by field.
    foreach ($target as $key => $value) {
        if (($change['before'][$key] ?? null) !== $value) return false;
    }
    if ($target['status'] === $status) return true;
    if ($id < 0) {
        $saved = db_exec('UPDATE tugas_pribadi SET status = :status WHERE id_user = :user
            AND id_tugas_pribadi = :id AND diarsipkan_at IS NULL AND status = :before',
            compact('status', 'user') + ['id' => -$id, 'before' => $target['status']]) === 1;
    } else {
        $saved = progres_set($user, $id, $status);
    }
    return $saved && (pai_progress_targets($class, $user, $id)[0]['status'] ?? null) === $status;
}

/** Parse explicit commands locally. The language model never supplies IDs or mutations. */
function pai_progress_action(string $question, array $history, int $class, int $user, DateTimeImmutable $now, array $preferences): array
{
    $preset = $preferences['preset'];
    $emoji = $preferences['emoji_enabled'];
    $last = end($history) ?: [];
    $pending = $last['pendingProgress'] ?? null;
    $references = $last['taskIds'] ?? [];
    $command = pai_normalize_command($question);
    // Never retain past snapshots after the next turn, even for a corrected confirmation.
    foreach ($history as $index => $_) unset($history[$index]['pendingProgress']);
    $reply = static function (string $text, array $extra = []) use ($history, $question, $emoji): array {
        if ($emoji) {
            $icon = isset($extra['pendingProgress']) ? '📝' : (str_starts_with($text, 'Status tugas sudah diperbarui.') ? '✅' : '📌');
            $text = preg_replace('/^([^\n]+)/u', '$1 ' . $icon, $text, 1);
        } else {
            $text = preg_replace('/[0-9#*]\x{FE0F}?\x{20E3}|[\p{Extended_Pictographic}\p{Regional_Indicator}\p{Emoji_Modifier}\x{FE0F}\x{200D}]/u', '', $text);
        }
        $history[] = ['q' => mb_substr($question, 0, 240), 'a' => mb_substr($text, 0, 400)] + $extra;
        return ['answer' => $text, 'history' => array_slice($history, -25)];
    };
    if (str_starts_with($command, 'konfirmasi') && $command !== 'konfirmasi status') {
        if (!$pending || $pending['expires'] <= $now->getTimestamp()) return $reply('Tidak ada perubahan status yang menunggu konfirmasi.');
        return $reply('Belum disimpan. Balas “konfirmasi status” atau “batal status”.',
            ['pendingProgress' => $pending, 'taskIds' => $references]);
    }
    if ($command === 'batal' || $command === 'batal status') return $reply('Perubahan status dibatalkan.', ['taskIds' => $references]);
    if ($command === 'konfirmasi status') {
        if (!is_array($pending) || ($pending['expires'] ?? 0) <= $now->getTimestamp()) {
            return $reply('Tidak ada perubahan status yang masih menunggu konfirmasi. Kirim ulang perintahnya.');
        }
        db()->exec('SAVEPOINT pai_progress');
        $lines = [];
        foreach ($pending['changes'] as $change) {
            if (!pai_apply_progress($class, $user, $change)) {
                db()->exec('ROLLBACK TO SAVEPOINT pai_progress');
                db()->exec('RELEASE SAVEPOINT pai_progress');
                return $reply('Status belum diubah karena ada tugas yang berubah atau sudah tidak tersedia. Cek daftar tugas lagi.');
            }
            $lines[] = pai_task_description($change['before']) . ' → ' . PAI_PROGRESS_LABELS[$change['status']];
        }
        db()->exec('RELEASE SAVEPOINT pai_progress');
        return $reply("Status tugas sudah diperbarui.\n\n" . implode("\n", $lines), ['taskIds' => $references]);
    }

    if (preg_match('/di ?arsip|di ?semat/', $command)) {
        return $reply('Arsip terpisah dari status pengerjaan. Untuk mengeluarkan tugas dari arsip, buka Arsip di PUTU.');
    }
    $parts = preg_split('/\b(?:selesai(?: dikerjakan)?|sedang dikerjakan|belum dikerjakan)(?:\s+ya)?\K[,\s]+(?:sedangkan|dan|lalu)\s+/iu', $command, 6);
    $changes = [];
    $lines = [];
    $help = 'Tugas mana yang dimaksud? Contoh perintah “tandai tugas nomor 1 selesai” atau “ubah tugas Poster jadi sedang dikerjakan”.';
    foreach ($parts as $part) {
        $part = preg_replace('/ (?:beres|kelar)$/', ' selesai', $part);
        $part = preg_replace('/^(?:ubah|update|ganti|set|tandai|jadikan)?\s*(?:status(?:nya)?\s+)?/iu', '', $part);
        if (!preg_match('/^(.*?)\s*(?:(?:menjadi|jadi(?: status)?|ke|sebagai)\s+)?\b(belum dikerjakan|sedang dikerjakan|selesai(?: dikerjakan)?)\s*(?:ya)?$/iu', $part, $match)) {
            return $reply($help, ['taskIds' => $references]);
        }
        $name = trim($match[1]);
        $status = str_starts_with($match[2], 'selesai') ? 'done' : (str_starts_with($match[2], 'sedang') ? 'doing' : 'todo');
        $personal = null;
        if (preg_match('/^tugas (pribadi|kelas) (.+)$/', $name, $scope)) {
            $personal = $scope[1] === 'pribadi';
            $name = $scope[2];
        }
        $selectors = [$name];
        if (preg_match('/^semua(?: tugas)?(?: ini| itu| tadi)?$/', $name)) {
            if (!$references) return $reply('Tampilkan daftar tugas dulu agar jelas tugas mana saja yang akan ditandai.');
            $selectors = array_map('intval', $references);
        } elseif (preg_match('/^(?:tugas )?(?:nomor |no\.?\s*|yang |yg )([1-7]|pertama|kedua|ketiga|keempat|kelima|keenam|ketujuh)$/u', $name, $ordinal)) {
            $index = array_flip(['pertama','kedua','ketiga','keempat','kelima','keenam','ketujuh'])[$ordinal[1]] ?? ((int) $ordinal[1] - 1);
            $selectors = isset($references[$index]) ? [(int) $references[$index]] : [];
        } elseif (preg_match('/^([1-7]) tugas(?:ku)? (?:ini|itu|tadi)$/u', $name, $count)) {
            $selectors = count($references) === (int) $count[1] ? array_map('intval', $references) : [];
        }
        if (!$selectors || $name === '') return $reply($help, ['taskIds' => $references]);
        foreach ($selectors as $selector) {
            $targets = pai_progress_targets($class, $user, $selector, $personal);
            if (!$targets && is_string($selector) && str_starts_with($selector, 'tugas ')) {
                $targets = pai_progress_targets($class, $user, substr($selector, 6), $personal);
            }
            if (count($targets) !== 1) {
                $message = $targets ? 'Ada beberapa tugas yang cocok.' : 'Tugas itu tidak ditemukan dalam daftar aktif.';
                if ($targets && count($targets) <= 7) {
                    $options = [];
                    foreach ($targets as $i => $target) {
                        $options[] = ($i + 1) . '. ' . pai_task_description($target);
                    }
                    return $reply($message . "\n\n" . implode("\n", $options) . "\n\nSebut nomor tugasnya dan status yang diinginkan.",
                        ['taskIds' => array_map('intval', array_column($targets, 'id'))]);
                }
                return $reply($message . ' ' . $help, ['taskIds' => $references]);
            }
            $target = $targets[0];
            if (isset($changes[$target['id']]) || count($changes) >= 7) return $reply($help, ['taskIds' => $references]);
            $changes[$target['id']] = ['id' => (int) $target['id'], 'status' => $status, 'before' => $target];
            $lines[] = pai_task_description($target) . ' → ' . PAI_PROGRESS_LABELS[$status];
        }
    }

    $intro = match ($preset) {
        'formal' => 'Mohon periksa perubahan status berikut.',
        'sweet' => $preferences['nickname'] !== '' ? 'Aku bantu cek, ya. Sudah sesuai?' : 'Aku siap bantu, sayang. Cek dulu, sudah sesuai?',
        'bestie' => $preferences['nickname'] !== '' ? 'Cek bareng dulu, udah pas?' : match ($preferences['user_gender']) {
            'male' => 'Bro, cek dulu. Udah pas?',
            'female' => 'Bes, cek bareng dulu yuk. Udah pas?',
            default => 'Cek bareng dulu, bestie. Udah pas?',
        },
        'semangat' => 'Yuk, cek progres yang mau dicatat!',
        'gen_z' => 'Udah pas belum nih?',
        default => 'Cek dulu perubahan ini, ya.',
    };
    return $reply($intro . "\n\n" . implode("\n", $lines)
        . "\n\nBalas “konfirmasi status” untuk menyimpan atau “batal status” untuk membatalkan. Konfirmasi berlaku 5 menit.",
        ['taskIds' => array_map('intval', array_column($changes, 'id')),
            'pendingProgress' => ['changes' => array_values($changes), 'expires' => $now->getTimestamp() + 300]]);
}
