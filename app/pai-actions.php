<?php

require_once __DIR__ . '/tugas.php';

const PAI_PROGRESS_LABELS = ['todo' => 'Belum dikerjakan', 'doing' => 'Sedang dikerjakan', 'done' => 'Selesai'];

function pai_progress_command(string $question): bool
{
    if (preg_match('/^(?:konfirmasi|batal) status[.!]?$/iu', $question)) return true;
    if (!preg_match('/^(?:(?:oke|okay|bro|tolong|enggak|nggak|bisa|bantu)\b[\s,]+)*(?:ubah|update|ganti|set|tandai|jadikan)\b/iu', $question)) {
        return false;
    }
    return preg_match('/\b(?:status(?:nya)?|tugas\w*|selesai|dikerjakan)\b/iu', $question) === 1;
}

/** Resolve only active, unarchived tasks in the authenticated class. */
function pai_progress_targets(int $class, int $user, int|string $selector): array
{
    $byId = is_int($selector);
    $filter = $byId ? 't.id_tugas = :target' : 'strpos(lower(t.judul_tugas), lower(:target)) = 1';
    $rows = db_all("SELECT t.id_tugas AS id, t.judul_tugas AS title,
            m.nama_matkul AS course, to_char(t.deadline AT TIME ZONE 'Asia/Jakarta', 'YYYY-MM-DD HH24:MI') AS deadline
        FROM tugas t JOIN mata_kuliah m USING (id_matkul)
        LEFT JOIN progres_tugas p ON p.id_tugas = t.id_tugas AND p.id_user = :user
        WHERE m.id_kelas = :class AND t.aktif AND p.diarsipkan_at IS NULL AND $filter
        ORDER BY t.judul_tugas, t.id_tugas LIMIT 26",
        ['class' => $class, 'user' => $user, 'target' => $selector]);
    if ($byId || $rows === []) return $rows;
    if (count($rows) > 25) return $rows; // A broad prefix always requires clarification.
    $needle = mb_strtolower($selector);
    $exact = array_values(array_filter($rows, static fn(array $row): bool => mb_strtolower($row['title']) === $needle));
    return $exact ?: $rows;
}

/** Parse explicit commands locally. The language model never supplies IDs or mutations. */
function pai_progress_action(string $question, array $history, int $class, int $user, DateTimeImmutable $now): array
{
    $last = end($history) ?: [];
    $pending = $last['pendingProgress'] ?? null;
    $references = $last['taskIds'] ?? [];
    $command = mb_strtolower(rtrim(trim($question), '.!?'));
    $reply = static function (string $text, array $extra = []) use ($history, $question): array {
        $history[] = ['q' => mb_substr($question, 0, 240), 'a' => mb_substr($text, 0, 400)] + $extra;
        return ['answer' => $text, 'history' => array_slice($history, -25)];
    };
    if ($command === 'batal status') return $reply('Perubahan status dibatalkan.', ['taskIds' => $references]);
    if ($command === 'konfirmasi status') {
        if (!is_array($pending) || ($pending['expires'] ?? 0) < $now->getTimestamp()) {
            return $reply('Tidak ada perubahan status yang masih menunggu konfirmasi. Kirim ulang perintahnya.');
        }
        db()->exec('SAVEPOINT pai_progress');
        $lines = [];
        foreach ($pending['changes'] as $change) {
            $target = pai_progress_targets($class, $user, (int) $change['id']);
            $status = $change['status'];
            if (!$target || !isset(PAI_PROGRESS_LABELS[$status]) || !progres_set($user, (int) $change['id'], $status)) {
                db()->exec('ROLLBACK TO SAVEPOINT pai_progress');
                db()->exec('RELEASE SAVEPOINT pai_progress');
                return $reply('Status belum diubah karena ada tugas yang sudah tidak tersedia. Cek daftar tugas lagi.');
            }
            $lines[] = $target[0]['title'] . ' → ' . PAI_PROGRESS_LABELS[$status];
        }
        db()->exec('RELEASE SAVEPOINT pai_progress');
        return $reply("Status tugas sudah diperbarui.\n\n" . implode("\n", $lines), ['taskIds' => $references]);
    }

    $parts = preg_split('/\b(?:selesai(?: dikerjakan)?|sedang dikerjakan|belum dikerjakan)(?:\s+ya)?\K[,\s]+(?:sedangkan|dan|lalu)\s+/iu', $command, 6);
    $changes = [];
    $lines = [];
    $help = 'Sebutkan tugas dan statusnya, misalnya “ubah status tugas Basis Data jadi selesai”. Kalau merujuk daftar terakhir, gunakan “ubah tugas nomor 1 jadi selesai”.';
    foreach ($parts as $part) {
        $part = preg_replace('/^(?:(?:oke|okay|bro|tolong|enggak|nggak|bisa|bantu)\b[\s,]+)*(?:ubah|update|ganti|set|tandai|jadikan)?\s*(?:status(?:nya)?\s+)?/iu', '', $part);
        if (!preg_match('/^(.*?)\s*(?:(?:menjadi|jadi(?: status)?|ke|sebagai)\s+)?\b(belum dikerjakan|sedang dikerjakan|selesai(?: dikerjakan)?)\s*(?:ya)?$/iu', $part, $match)) {
            return $reply($help, ['taskIds' => $references]);
        }
        $name = trim($match[1]);
        $status = str_starts_with($match[2], 'selesai') ? 'done' : (str_starts_with($match[2], 'sedang') ? 'doing' : 'todo');
        $selectors = [$name];
        if (preg_match('/^(?:tugas )?(?:nomor |no\.?\s*)([1-7])$/u', $name, $ordinal)) {
            $selectors = isset($references[(int) $ordinal[1] - 1]) ? [(int) $references[(int) $ordinal[1] - 1]] : [];
        } elseif (preg_match('/^([1-7]) tugas(?:ku)? (?:ini|itu|tadi)$/u', $name, $count)) {
            $selectors = count($references) === (int) $count[1] ? array_map('intval', $references) : [];
        }
        if (!$selectors || $name === '') return $reply($help, ['taskIds' => $references]);
        foreach ($selectors as $selector) {
            $targets = pai_progress_targets($class, $user, $selector);
            if (!$targets && is_string($selector) && str_starts_with($selector, 'tugas ')) {
                $targets = pai_progress_targets($class, $user, substr($selector, 6));
            }
            if (count($targets) !== 1) {
                $message = $targets ? 'Ada beberapa tugas yang cocok.' : 'Tugas itu tidak ditemukan di daftar aktifmu.';
                if ($targets && count($targets) <= 7) {
                    $options = [];
                    foreach ($targets as $i => $target) {
                        $options[] = ($i + 1) . '. ' . $target['title'] . ' · ' . $target['course'] . ' · ' . $target['deadline'];
                    }
                    return $reply($message . "\n\n" . implode("\n", $options) . "\n\nSebut nomor tugasnya dan status yang diinginkan.",
                        ['taskIds' => array_map('intval', array_column($targets, 'id'))]);
                }
                return $reply($message . ' ' . $help, ['taskIds' => $references]);
            }
            $target = $targets[0];
            if (isset($changes[$target['id']]) || count($changes) >= 7) return $reply($help, ['taskIds' => $references]);
            $changes[$target['id']] = ['id' => (int) $target['id'], 'status' => $status];
            $lines[] = $target['title'] . ' · ' . $target['course'] . ' · ' . $target['deadline'] . ' → ' . PAI_PROGRESS_LABELS[$status];
        }
    }

    return $reply("Periksa perubahan ini.\n\n" . implode("\n", $lines)
        . "\n\nBalas “konfirmasi status” untuk menyimpan atau “batal status” untuk membatalkan. Konfirmasi berlaku 5 menit.",
        ['taskIds' => array_map('intval', array_column($changes, 'id')),
            'pendingProgress' => ['changes' => array_values($changes), 'expires' => $now->getTimestamp() + 300]]);
}
