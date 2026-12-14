<?php

require_once __DIR__ . '/jadwal.php';
require_once __DIR__ . '/locale.php';
require_once __DIR__ . '/pai-preferences.php';
require_once __DIR__ . '/pai-actions.php';
require_once __DIR__ . '/pai-drafts.php';
require_once __DIR__ . '/pai-session.php';

const PAI_MAX_IMAGE_BYTES = 4 * 1024 * 1024;

function pai_image_url(string $bytes): ?string
{
    if ($bytes === '' || strlen($bytes) > PAI_MAX_IMAGE_BYTES) return null;
    $info = @getimagesizefromstring($bytes);
    if (!$info || !in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)
        || min($info[0], $info[1]) < 1 || max($info[0], $info[1]) > 8192 || $info[0] * $info[1] > 16000000) {
        return null;
    }
    return 'data:' . $info['mime'] . ';base64,' . base64_encode($bytes);
}

const PAI_RESERVATION = 1200;
const PAI_TOPUP_AMOUNTS = [500, 1000, 2000];

function pai_period(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-01');
}

function pai_monthly_limit(): int
{
    $value = (int) env('PAI_MONTHLY_TOKENS', '2000000');
    return $value >= PAI_RESERVATION && $value <= 100000000 ? $value : 2000000;
}

function pai_credits(int $tokens): string
{
    $decimal = app_lang() === 'en' ? '.' : ',';
    $group = $decimal === '.' ? ',' : '.';
    return rtrim(rtrim(number_format($tokens / 1000, 3, $decimal, $group), '0'), $decimal);
}

function pai_wallet(int $class, string $period, string $except = ''): array
{
    $usage = db_one(
        'SELECT COALESCE(SUM(monthly_tokens) FILTER (WHERE period = :period), 0) AS monthly,
                COALESCE(SUM(topup_tokens), 0) AS topup,
                COALESCE(SUM(billed_tokens) FILTER (WHERE period = :billed_period), 0) AS billed
         FROM putu_bot.pai_usage WHERE id_kelas = :class AND request_id <> :except',
        ['class' => $class, 'period' => $period, 'billed_period' => $period, 'except' => $except]
    );
    $topups = (int) db_one('SELECT COALESCE(SUM(tokens), 0) AS tokens FROM putu_bot.pai_topups WHERE id_kelas = :class',
        ['class' => $class])['tokens'];

    return [
        'monthly' => max(0, pai_monthly_limit() - (int) $usage['monthly']),
        'topup' => $topups - (int) $usage['topup'],
        'used' => (int) $usage['billed'],
    ];
}

function pai_topup_demo(int $class, int $owner, int $credits, string $nonce): bool
{
    if (!in_array($credits, PAI_TOPUP_AMOUNTS, true) || !preg_match('/^[a-f0-9]{32}$/D', $nonce)) {
        throw new DomainException('Pilihan kredit tidak valid.');
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $eligible = db_one("SELECT k.id_kelas FROM kelas k JOIN users u
            ON u.id_user = k.owner_id AND u.id_kelas = k.id_kelas AND u.role = 'admin'
            WHERE k.id_kelas = :class AND k.owner_id = :owner AND k.closed_at IS NULL
                AND k.plus_until > CURRENT_TIMESTAMP FOR UPDATE OF k", ['class' => $class, 'owner' => $owner]);
        if ($eligible === null) {
            throw new DomainException('Top-up hanya tersedia untuk pemilik kelas dengan Plus aktif.');
        }
        $inserted = db_exec('INSERT INTO putu_bot.pai_topups (id_kelas, reference, purchased_by, tokens)
            VALUES (:class, :nonce, :owner, :tokens) ON CONFLICT DO NOTHING',
            ['class' => $class, 'nonce' => $nonce, 'owner' => $owner, 'tokens' => $credits * 1000]);
        $pdo->commit();
        return $inserted === 1;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function pai_identity(string $channel, string $chat, string $sender, bool $lock = false): ?array
{
    if ($channel === 'telegram' && preg_match('/^[1-9][0-9]{0,17}$/D', $chat)) {
        $predicate = 'a.chat_id = :chat';
        $params = ['chat' => $chat];
    } elseif ($channel === 'whatsapp' && preg_match('/^[0-9]{5,30}@(c[.]us|lid)$/D', $chat)
        && preg_match('/^[0-9]{8,15}$/D', $sender)) {
        $predicate = 'a.wa_chat = :chat AND a.wa_sender = :sender';
        $params = ['chat' => $chat, 'sender' => $sender];
    } else {
        return null;
    }

    return db_one("SELECT u.id_user, u.id_kelas, u.role,
                CASE WHEN :channel = 'telegram' THEN a.connected_at ELSE a.wa_connected_at END AS linked_at,
                COALESCE(k.closed_at IS NULL AND k.plus_until > CURRENT_TIMESTAMP, FALSE) AS active
            FROM putu_bot.accounts a JOIN users u USING (id_user) LEFT JOIN kelas k USING (id_kelas)
            WHERE $predicate" . ($lock ? " FOR UPDATE OF u, a" : ""), $params + ['channel' => $channel]);
}

function pai_data(int $class, int $user, DateTimeImmutable $now): array
{
    $schedule = [];
    $first = $now->modify('monday this week')->setTime(0, 0);
    for ($week = 0; $week < 2; $week++) {
        $start = $first->modify('+' . $week . ' week');
        foreach (jadwal_agenda($class, $start, $start->modify('+6 days')) as $item) {
            if (!empty($item['asal']) || $item['tanggal'] < $now->format('Y-m-d')) continue;
            $schedule[] = [
                'date' => $item['tanggal'], 'start' => $item['start'], 'end' => $item['end'],
                'course' => mb_substr($item['course'] ?? '', 0, 60), 'room' => mb_substr($item['room'] ?? '', 0, 55),
                'type' => $item['type'], 'status' => $item['status'],
                'lecturer' => mb_substr($item['lecturer'] ?? '', 0, 60),
            ];
        }
    }

    return pai_task_data($class, $user, $now) + [
        'schedule' => $schedule,
        'announcements' => db_all("SELECT LEFT(judul, 75) AS title, LEFT(isi_pengumuman, 200) AS body,
             TO_CHAR(created_at AT TIME ZONE 'Asia/Jakarta', 'YYYY-MM-DD') AS date
             FROM v_pengumuman_status_arsip WHERE id_kelas = :class AND arsip_at IS NULL ORDER BY created_at DESC LIMIT 10", ['class' => $class]),
    ];
}

function pai_run_node(array $input): array
{
    $node = env('PAI_NODE_BIN', 'node');
    $proc = proc_open([$node, __DIR__ . '/../pai/assistant.cjs'],
        [['pipe', 'r'], ['pipe', 'w'], ['file', '/dev/null', 'w']], $pipes);
    if (!is_resource($proc)) throw new RuntimeException('Runtime PAI tidak tersedia.');
    try {
        $json = json_encode($input, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES);
        for ($offset = 0; $offset < strlen($json); $offset += $written) {
            $written = fwrite($pipes[0], substr($json, $offset, 65536));
            if (!$written) throw new RuntimeException('Input PAI terputus.');
        }
        fclose($pipes[0]);
        // Allow one classification retry before the WhatsApp adapter time limit.
        stream_set_timeout($pipes[1], 21);
        $output = stream_get_contents($pipes[1], 120000);
        $timeout = stream_get_meta_data($pipes[1])['timed_out'];
        fclose($pipes[1]);
        if ($timeout) proc_terminate($proc, 9);
        $result = json_decode($output ?: '', true);
        if (!is_array($result) || !is_int($result['tokens'] ?? null) || $result['tokens'] < 0) {
            throw new RuntimeException('Respons PAI tidak valid.');
        }
        return $result;
    } finally {
        foreach ($pipes as $pipe) if (is_resource($pipe)) fclose($pipe);
        proc_close($proc);
    }
}

function pai_chat(string $channel, string $chat, string $sender, string $messageId, string $question,
    ?callable $loadImage = null): ?string
{
    $question = trim($question);
    $vision = $loadImage !== null;
    $control = strtolower($question);
    $sessionControl = !$vision && in_array($control, PAI_SESSION_COMMANDS, true);
    if (!$sessionControl && env('PAI_ENABLED', '0') !== '1') return null;

    $identity = pai_identity($channel, $chat, $sender);
    if ($identity === null) return null;
    if ($sessionControl && $identity['id_kelas'] === null) return 'Tidak ada sesi PAI di kelas aktifmu.';
    if (!$sessionControl && !$identity['active']) return 'PAI tersedia untuk kelas dengan putu. Plus aktif. Cek paket kelasmu di Pengaturan.';
    if ($vision && env('PAI_VISION_ENABLED', '1') !== '1') return 'Fitur foto sedang nonaktif. Kirim pertanyaan dalam teks, ya.';
    if ($vision && $question === '') $question = 'Jelaskan isi gambar ini dan rangkum teks penting yang terlihat.';
    if ($question === '') return null;
    $structured = !$vision && $channel === 'telegram' && $identity['role'] === 'admin'
        && preg_match('~^/(?:tugas|pengumuman)\s~i', $question) && str_contains($question, '|');
    if (mb_strlen($question) > ($structured ? 2900 : 700)) return 'Pesannya panjang banget. Ringkas jadi satu pertanyaan, ya.';
    $isProgressCommand = !$vision && pai_progress_command($question);
    $config = ['base' => env('PAI_BASE_URL'), 'key' => env('PAI_API_KEY'),
        'model' => $vision ? env('PAI_VISION_MODEL', env('PAI_MODEL')) : env('PAI_MODEL'),
        'visionEnabled' => env('PAI_VISION_ENABLED', '1') === '1',
        'nativeTools' => env('PAI_NATIVE_TOOLS', '0') === '1'];
    $draft = null;

    $class = (int) $identity['id_kelas'];
    $user = (int) $identity['id_user'];
    $scope = ['class' => $class, 'user' => $user, 'channel' => $channel];
    $request = ($sessionControl ? 'clear:' : '') . hash('sha256', json_encode([$channel, $sender, $chat, $messageId], JSON_THROW_ON_ERROR));
    $period = pai_period();
    $pdo = db();
    $pdo->beginTransaction();
    try {
        db_one('SELECT id_kelas FROM kelas WHERE id_kelas = :class FOR UPDATE', ['class' => $class]);
        if (pai_identity($channel, $chat, $sender, true) !== $identity) {
            $pdo->rollBack();
            return null;
        }
        // Release interrupted reservations. No provider usage is available to bill to the class.
        db_exec("UPDATE putu_bot.pai_usage SET monthly_tokens = 0, topup_tokens = 0,
                billed_tokens = 0, usage_unknown = TRUE
            WHERE id_kelas = :class AND billed_tokens IS NULL AND created_at < CURRENT_TIMESTAMP - INTERVAL '1 minute'",
            ['class' => $class]);
        if (db_one('SELECT 1 FROM putu_bot.pai_usage WHERE request_id = :request', ['request' => $request])) {
            $pdo->commit();
            return null;
        }
        if (!$sessionControl && !$vision) {
            $current = $channel === 'telegram' && $identity['role'] === 'admin' ? pai_draft_read($scope) : null;
            $draft = pai_draft_command($question, $current);
            if ($draft && ($channel !== 'telegram' || $identity['role'] !== 'admin')) {
                $pdo->commit();
                return 'Penerbitan tugas dan pengumuman hanya tersedia untuk admin kelas lewat chat pribadi Telegram.';
            }
        }
        $localDraft = $draft && ($draft['op'] !== 'prepare' || isset($draft['patch']));
        if ($draft) $isProgressCommand = false;
        if (!$sessionControl && !$localDraft && !$isProgressCommand && in_array(null, $config, true)) {
            $pdo->commit();
            return 'PAI sedang belum tersedia. Coba lagi nanti, ya.';
        }
        $cooldown = ($sessionControl || $draft || $isProgressCommand) ? '' : " OR (request_id NOT LIKE 'clear:%'
            AND created_at > CURRENT_TIMESTAMP
                - CASE WHEN usage_unknown THEN INTERVAL '30 seconds' ELSE INTERVAL '3 seconds' END)";
        if (db_one("SELECT 1 FROM putu_bot.pai_usage WHERE id_kelas = :class AND id_user = :user
            AND channel = :channel AND (billed_tokens IS NULL $cooldown)", $scope)) {
            $pdo->commit();
            return $sessionControl ? "PAI masih memproses pesan sebelumnya. Coba $control lagi sebentar, ya."
                : 'Tunggu sebentar ya, baru kirim pertanyaan berikutnya.';
        }
        if ($sessionControl || $localDraft) {
            $reply = $sessionControl ? pai_session_control($scope, $control)
                : pai_draft_apply($scope, $draft, $draft['patch'] ?? null, $request, $identity['linked_at']);
            db_exec('INSERT INTO putu_bot.pai_usage
                (request_id, id_kelas, id_user, channel, period, monthly_tokens, topup_tokens, billed_tokens)
                VALUES (:request, :class, :user, :channel, :period, 0, 0, 0)',
                $scope + ['request' => $request, 'period' => $period]);
            $pdo->commit();
            return $reply;
        }
        $wallet = pai_wallet($class, $period);
        $reservation = $isProgressCommand ? 0 : PAI_RESERVATION;
        if ($wallet['monthly'] + $wallet['topup'] < $reservation) {
            $pdo->commit();
            return 'Kredit PAI kelas belum cukup. Pemilik kelas bisa cek saldo atau top-up di Pengaturan.';
        }
        $monthly = min($wallet['monthly'], $reservation);
        db_exec('INSERT INTO putu_bot.pai_usage (request_id, id_kelas, id_user, channel, period, monthly_tokens, topup_tokens)
            VALUES (:request, :class, :user, :channel, :period, :monthly, :topup)',
            $scope + ['request' => $request, 'period' => $period, 'monthly' => $monthly, 'topup' => $reservation - $monthly]);
        $session = db_one('SELECT history, summary FROM putu_bot.pai_sessions
            WHERE id_kelas = :class AND id_user = :user AND channel = :channel
            AND expires_at > CURRENT_TIMESTAMP', $scope);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    $history = json_decode($session['history'] ?? '[]', true) ?? [];
    $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
    $imageError = null;
    $result = ['answer' => null, 'tokens' => 0, 'usageUnknown' => false];
    try {
        if ($draft) {
            $base = $draft['base'] ?? [];
            unset($base['courseId'], $base['previewed']);
            $result['usageUnknown'] = true;
            $result = pai_run_node([
                'mode' => 'draft', 'kind' => $draft['kind'], 'config' => $config, 'question' => $question,
                'today' => $now->format('Y-m-d'), 'time' => $now->format('H:i'), 'draft' => $base,
            ]);
        } elseif (!$isProgressCommand) {
            foreach ($history as $index => $_) unset($history[$index]['pendingProgress']);
            // Download only after checking the private link, Plus, cooldown, deduplication and credit.
            $image = null;
            if ($vision) {
                $imageError = 'Fotonya belum bisa diunduh. Coba kirim ulang sebagai foto biasa hingga 4 MB, ya.';
                $bytes = $loadImage();
                if ($bytes !== '') {
                    $image = pai_image_url($bytes);
                    $imageError = $image === null ? 'Kirim foto JPG, PNG, atau WebP hingga 4 MB dan 16 megapiksel, ya.' : null;
                }
                unset($bytes);
            }
            $data = $vision ? ['tasks' => [], 'schedule' => []] : pai_data($class, $user, $now);
            if ($imageError === null && pai_identity($channel, $chat, $sender) === $identity) {
                $result['usageUnknown'] = true;
                $result = pai_run_node([
                    'canDraft' => $channel === 'telegram' && $identity['role'] === 'admin',
                    'config' => $config, 'question' => $question, 'image' => $image, 'data' => $data, 'preferences' => pai_preferences($user),
                    'time' => $now->format('H:i'), 'today' => $now->format('Y-m-d'), 'tomorrow' => $now->modify('+1 day')->format('Y-m-d'),
                    'endWeek' => $now->modify('sunday this week')->format('Y-m-d'),
                    'history' => $history,
                    'scheduleThrough' => $now->modify('sunday next week')->format('Y-m-d'),
                    'summary' => $session['summary'] ?? '',
                ]);
            }
        }
    } catch (Throwable $e) {
        // Do not log prompts, message bodies, provider replies, or credentials.
        error_log('[pai] Pemrosesan belum berhasil.');
    }

    if (preg_match('/^(route|answer)_(json|timeout|network|usage|invalid|http_[0-9]{3})$/D', $result['error'] ?? '')) {
        error_log('[pai] ' . $result['error']);
    }
    $usageUnknown = (bool) ($result['usageUnknown'] ?? false);
    $tokens = $result['tokens'];
    $reply = $result['answer'] ?? null;
    $failure = str_ends_with($result['error'] ?? '', '_http_429')
        ? 'PAI lagi ramai. Coba kirim lagi sebentar, ya.'
        : 'PAI lagi susah menjawab. Coba lagi sebentar, ya.';
    if ($vision) $failure = $imageError ?? 'Aku belum berhasil membaca foto ini. Coba kirim ulang nanti atau ketik bagian pentingnya, ya.';
    $pdo->beginTransaction();
    try {
        db_one('SELECT id_kelas FROM kelas WHERE id_kelas = :class FOR UPDATE', ['class' => $class]);
        // A reservation released as stale may no longer write an old session.
        if (!db_one('SELECT 1 FROM putu_bot.pai_usage WHERE request_id = :request AND billed_tokens IS NULL',
            ['request' => $request])) {
            $pdo->commit();
            return null;
        }
        $wallet = pai_wallet($class, $period, $request);
        $chargedMonthly = min($wallet['monthly'], $tokens);
        $chargedTopup = min(max(0, $wallet['topup']), $tokens - $chargedMonthly);
        db_exec('UPDATE putu_bot.pai_usage SET monthly_tokens = :monthly, topup_tokens = :topup,
            billed_tokens = :tokens, usage_unknown = CAST(:unknown AS boolean) WHERE request_id = :request',
            ['monthly' => $chargedMonthly, 'topup' => $chargedTopup, 'tokens' => $tokens,
                'unknown' => $usageUnknown ? 'true' : 'false', 'request' => $request]);

        $eligible = pai_identity($channel, $chat, $sender, true) === $identity;
        if ($eligible && $draft) {
            $reply = pai_draft_apply($scope, $draft, $result['patch'] ?? null, $request, $identity['linked_at']);
        }
        if ($eligible && $isProgressCommand) {
            $preferences = pai_preferences($user);
            $action = pai_progress_action($question, $history, $class, $user, $now, $preferences);
            $reply = $action['answer'];
            $result['history'] = $action['history'];
            $result['summary'] = $session['summary'] ?? '';
        }
        if ($eligible && !$draft && is_string($reply) && $reply !== '') {
            db_exec("INSERT INTO putu_bot.pai_sessions (id_kelas, id_user, channel, history, summary, expires_at)
                VALUES (:class, :user, :channel, CAST(:history AS jsonb), :summary, CURRENT_TIMESTAMP + INTERVAL '72 hours')
                ON CONFLICT (id_kelas, id_user, channel) DO UPDATE
                SET history = EXCLUDED.history, summary = EXCLUDED.summary, expires_at = EXCLUDED.expires_at",
                $scope + ['history' => json_encode($result['history'], JSON_THROW_ON_ERROR),
                    'summary' => $result['summary']]);
        }
        $pdo->commit();
        return $eligible ? ($reply ?? $failure) : null;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}
