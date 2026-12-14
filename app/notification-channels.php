<?php

require_once __DIR__ . '/notification-storage.php';

final class NotificationGatewayException extends RuntimeException
{
    public function __construct(int $code, public readonly int $retryAfter = 0)
    {
        parent::__construct('Pengiriman notifikasi gagal.', $code);
    }
}

function notification_gateway(array $input): array
{
    $directory = notification_state_dir();
    $socket = @stream_socket_client('unix://' . $directory . '/gateway.sock', $errno, $error, 0.5);
    if ($socket === false) {
        return ['code' => 503];
    }
    try {
        stream_set_timeout($socket, 8);
        $request = json_encode($input, JSON_THROW_ON_ERROR) . "\n";
        while ($request !== '') {
            $written = @fwrite($socket, $request);
            if (!$written) {
                return ['code' => 503];
            }
            $request = substr($request, $written);
        }
        $result = json_decode((string) fgets($socket, 131072), true);
        return is_int($result['code'] ?? null) ? $result : ['code' => 503];
    } finally {
        fclose($socket);
    }
}

function notification_whatsapp_url(int $userId, string $sender): string
{
    if (!preg_match('/^\d{8,15}$/D', $sender)) {
        throw new InvalidArgumentException('WhatsApp PUTU belum siap.');
    }
    $token = bin2hex(random_bytes(24));
    $created = db_exec(
        "INSERT INTO putu_bot.accounts (id_user, wa_hash, wa_expires)
         SELECT u.id_user, :hash, CURRENT_TIMESTAMP + INTERVAL '10 minutes'
         FROM public.users u JOIN public.kelas k USING (id_kelas)
         WHERE u.id_user = :id AND k.closed_at IS NULL AND k.plus_until > CURRENT_TIMESTAMP
         ON CONFLICT (id_user) DO UPDATE SET wa_hash = EXCLUDED.wa_hash, wa_expires = EXCLUDED.wa_expires
         WHERE putu_bot.accounts.wa_chat IS NULL",
        ['id' => $userId, 'hash' => hash('sha256', $token)]
    );
    if (!$created) {
        throw new InvalidArgumentException('WhatsApp hanya dapat ditautkan pada paket putu. Plus aktif dan jika akun belum terhubung.');
    }
    return 'https://wa.me/' . $sender . '?text=' . rawurlencode('PUTU ' . $token);
}

function notification_whatsapp_intent(string $sender, string $link): string
{
    // Chrome Android honors app intents from a direct tap inside an installed PWA.
    return 'intent://send?phone=' . rawurlencode($sender) . '&' . parse_url($link, PHP_URL_QUERY)
        . '#Intent;scheme=whatsapp;S.browser_fallback_url=' . rawurlencode($link) . ';end';
}

function notification_whatsapp_command(string $sender, string $chat, string $command): string
{
    if (!preg_match('/^\d{8,15}$/D', $sender) || !preg_match('/^\d{5,30}@(c\.us|lid)$/D', $chat)) {
        throw new InvalidArgumentException('WhatsApp hanya dapat dihubungkan dari chat pribadi.');
    }
    if (strcasecmp($command, 'STOP') === 0) {
        $account = db_one('UPDATE putu_bot.accounts SET wa_chat = NULL, wa_sender = NULL, wa_connected_at = NULL,
                 wa_hash = NULL, wa_expires = NULL WHERE wa_chat = :chat AND wa_sender = :sender RETURNING id_user',
                ['chat' => $chat, 'sender' => $sender]);
        if ($account !== null) clear_whatsapp_pai((int) $account['id_user']);
        return 'Notifikasi WhatsApp PUTU dihentikan.';
    }
    if (!preg_match('/^PUTU ([a-f0-9]{48})$/iD', $command, $match)) {
        throw new InvalidArgumentException('Kode koneksi WhatsApp tidak valid.');
    }
    $linked = db_exec(
        'UPDATE putu_bot.accounts SET wa_chat = :chat, wa_sender = :sender, wa_connected_at = CURRENT_TIMESTAMP,
             wa_hash = NULL, wa_expires = NULL
         WHERE wa_hash = :hash AND wa_expires > CURRENT_TIMESTAMP AND wa_chat IS NULL
           AND EXISTS (SELECT 1 FROM public.users u JOIN public.kelas k USING (id_kelas)
                       WHERE u.id_user = accounts.id_user AND k.closed_at IS NULL AND k.plus_until > CURRENT_TIMESTAMP)
           AND NOT EXISTS (SELECT 1 FROM putu_bot.accounts WHERE wa_chat = :existing)',
        ['chat' => $chat, 'sender' => $sender, 'hash' => hash('sha256', strtolower($match[1])), 'existing' => $chat]
    );
    return $linked ? 'WhatsApp terhubung ke PUTU. Kirim /disconnect untuk putus tautan atau /stop untuk membatalkan aksi tertunda.' : 'Tautan tidak berlaku atau WhatsApp sudah terhubung.';
}

function notification_web_save(int $userId, string $session, string $input, ?callable $gateway = null): void
{
    $value = strlen($input) < 4096 ? json_decode($input, true) : null;
    $endpoint = $value['endpoint'] ?? null;
    $keys = $value['keys'] ?? [];
    $p256dh = $keys['p256dh'] ?? null;
    $auth = $keys['auth'] ?? null;
    if (!is_string($endpoint) || !filter_var($endpoint, FILTER_VALIDATE_URL)
        || !str_starts_with($endpoint, 'https://') || strlen($endpoint) > 2048
        || !is_string($p256dh) || !preg_match('/^[A-Za-z0-9_-]{87}$/D', $p256dh)
        || !is_string($auth) || !preg_match('/^[A-Za-z0-9_-]{22}$/D', $auth)) {
        throw new InvalidArgumentException('Langganan notifikasi browser tidak valid.');
    }
    $subscription = ['endpoint' => $endpoint, 'keys' => ['p256dh' => $p256dh, 'auth' => $auth]];
    $result = ($gateway ?? 'notification_gateway')(['action' => 'web_validate', 'subscription' => $subscription]);
    if ($result['code'] === 400) {
        throw new InvalidArgumentException('Alamat atau kunci langganan browser tidak didukung.');
    }
    if ($result['code'] !== 200) {
        throw new InvalidArgumentException('Layanan Web Push belum siap. Coba lagi nanti.');
    }
    try {
        db_exec(
            'INSERT INTO putu_bot.accounts (id_user, web_subscription, web_session, web_connected_at)
             VALUES (:id, :subscription, :session, CURRENT_TIMESTAMP)
             ON CONFLICT (id_user) DO UPDATE SET web_subscription = EXCLUDED.web_subscription,
                web_session = EXCLUDED.web_session, web_connected_at = EXCLUDED.web_connected_at',
            ['id' => $userId, 'subscription' => json_encode($subscription, JSON_THROW_ON_ERROR), 'session' => $session]
        );
    } catch (PDOException $error) {
        if ($error->getCode() !== '23505') {
            throw $error;
        }
        throw new InvalidArgumentException('Browser ini masih terhubung ke akun PUTU lain.');
    }
}

function notification_disconnect(int $userId, string $channel, ?string $session = null): void
{
    if ($channel === 'web') {
        db_exec('UPDATE putu_bot.accounts SET web_subscription = NULL, web_session = NULL, web_connected_at = NULL
                 WHERE id_user = :id AND (CAST(:session AS text) IS NULL OR web_session = :browser)',
                ['id' => $userId, 'session' => $session, 'browser' => $session]);
    } elseif ($channel === 'whatsapp') {
        db_exec('UPDATE putu_bot.accounts SET wa_chat = NULL, wa_sender = NULL, wa_connected_at = NULL,
                 wa_hash = NULL, wa_expires = NULL WHERE id_user = :id', ['id' => $userId]);
        clear_whatsapp_pai($userId);
    }
}

function clear_whatsapp_pai(int $userId): void
{
    db_exec("DELETE FROM putu_bot.pai_sessions WHERE id_user = :id AND channel = 'whatsapp'", ['id' => $userId]);
}

function notification_web_expire(int $userId, string $subscription, string $connected): void
{
    db_exec('UPDATE putu_bot.accounts SET web_subscription = NULL, web_session = NULL, web_connected_at = NULL
             WHERE id_user = :id AND web_subscription = :subscription AND web_connected_at = :connected',
            ['id' => $userId, 'subscription' => $subscription, 'connected' => $connected]);
}

function notification_send_gateway(string $channel, string $target, array $message, string $sender = '', int $ttl = 120): void
{
    if ($channel === 'whatsapp') {
        $text = "*{$message['title']}*\n{$message['body']}\n\n{$message['action']}\n" . notification_url($message['path']);
        $result = notification_gateway(['action' => $channel, 'target' => $target, 'sender' => $sender, 'text' => $text]);
    } else {
        $payload = ['title' => $message['title'], 'body' => $message['body'], 'path' => $message['path']];
        $result = notification_gateway(['action' => $channel, 'subscription' => json_decode($target, true),
            'payload' => $payload, 'ttl' => $ttl]);
    }
    if ($result['code'] !== 200) {
        throw new NotificationGatewayException($result['code'], (int) ($result['retryAfter'] ?? 0));
    }
}
