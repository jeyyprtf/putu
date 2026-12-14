<?php

const PAI_SESSION_COMMANDS = ['/clear','/new','/compact','/stop'];

// Session controls work locally, without a model call or token charge.
function pai_session_control(array $scope, string $command): string
{
    $where = 'id_kelas = :class AND id_user = :user AND channel = :channel';
    if (in_array($command, ['/clear','/new'], true)) {
        db_exec('DELETE FROM putu_bot.pai_sessions WHERE ' . $where, $scope);
        return 'Konteks percakapan sudah dibersihkan. Kita mulai dari awal, ya.';
    }
    if ($command === '/stop' && $scope['channel'] === 'telegram') {
        db_exec("DELETE FROM putu_bot.pai_drafts WHERE result_id IS NULL AND $where", $scope);
    }
    $row = db_one("SELECT history, summary FROM putu_bot.pai_sessions WHERE $where AND expires_at > CURRENT_TIMESTAMP FOR UPDATE", $scope);
    $history = json_decode($row['history'] ?? '[]', true);
    $summary = $row['summary'] ?? '';
    if ($command === '/compact') {
        if (count($history) <= 1) return 'Konteks sudah ringkas. Percakapan bisa langsung dilanjutkan.';
        // Preserve the last route, numbered references and any pending confirmation verbatim.
        $last = array_pop($history);
        foreach ($history as $turn) {
            $summary .= "\n" . mb_substr($turn['q'], 0, 90);
            if (!isset($turn['route']) && !isset($turn['taskIds'])) $summary .= ' → ' . mb_substr($turn['a'], 0, 65);
        }
        $summary = mb_substr(trim($summary), -500);
        $history = [$last];
        $reply = 'Konteks diringkas. Pesan terakhir dan aksi tertunda tetap tersedia.';
    } else {
        foreach ($history as $i => $turn) unset($history[$i]['pendingProgress']);
        $reply = 'Draf dan aksi tertunda dibatalkan. Akun tetap terhubung. Pakai /disconnect untuk memutus tautan.';
    }
    if ($row) db_exec("UPDATE putu_bot.pai_sessions SET history=CAST(:history AS jsonb), summary=:summary WHERE $where",
        $scope + ['history' => json_encode($history, JSON_THROW_ON_ERROR), 'summary' => $summary]);
    return $reply;
}
