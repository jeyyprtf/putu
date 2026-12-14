<?php
/** Telegram: koneksi akun, preferensi, dan pemilihan notifikasi dari data PUTU. */

require_once __DIR__ . '/notification-storage.php';
require_once __DIR__ . '/pai.php';

function telegram_saved_bot(bool $reload = false): array
{
    static $saved = null;
    if ($saved === null || $reload) {
        $file = notification_state_dir() . '/telegram-bot.json';
        $raw = @file_get_contents($file);
        $data = $raw === false ? null : json_decode($raw, true);
        $saved = is_array($data)
            && is_string($data['TELEGRAM_BOT_TOKEN'] ?? null)
            && is_string($data['TELEGRAM_BOT_USERNAME'] ?? null) ? $data : [];
    }
    return $saved;
}

function telegram_config(string $key): string
{
    if ($key === 'TELEGRAM_BOT_TOKEN' || $key === 'TELEGRAM_BOT_USERNAME') {
        $stored = telegram_saved_bot()[$key] ?? null;
        if (is_string($stored) && $stored !== '') {
            return $stored;
        }
    }
    static $local = null;
    if ($local === null) {
        $file = __DIR__ . '/config/telegram.local.php';
        $local = is_file($file) ? require $file : [];
    }
    return env($key) ?? (string) ($local[$key] ?? '');
}

function telegram_configured(): bool
{
    return preg_match('/^\d+:[A-Za-z0-9_-]+$/D', telegram_config('TELEGRAM_BOT_TOKEN')) === 1
        && preg_match('/^[A-Za-z0-9_]{5,32}$/D', telegram_config('TELEGRAM_BOT_USERNAME')) === 1;
}

function telegram_account(int $idUser): array
{
    return db_one('SELECT * FROM putu_bot.accounts WHERE id_user = :id', ['id' => $idUser])
        ?? ['chat_id' => null, 'reminder_hours' => 24, 'reminders_enabled' => true, 'news_enabled' => true];
}

function telegram_preferences(int $idUser, string $hours, bool $reminders, bool $news): void
{
    if (!ctype_digit($hours) || strlen($hours) > 3 || (int) $hours < 1 || (int) $hours > 168) {
        throw new InvalidArgumentException('Waktu pengingat harus berupa angka bulat 1–168 jam.');
    }
    db_exec(
        'INSERT INTO putu_bot.accounts (id_user, reminder_hours, reminders_enabled, news_enabled)
         VALUES (:id, :hours, :reminders, :news)
         ON CONFLICT (id_user) DO UPDATE SET reminder_hours = EXCLUDED.reminder_hours,
             reminders_enabled = EXCLUDED.reminders_enabled, news_enabled = EXCLUDED.news_enabled',
        ['id' => $idUser, 'hours' => (int) $hours, 'reminders' => $reminders ? 'true' : 'false', 'news' => $news ? 'true' : 'false']
    );
}

function telegram_connect_url(int $idUser): string
{
    if (!telegram_configured()) {
        throw new RuntimeException('Konfigurasi bot Telegram belum lengkap.');
    }
    $eligible = db_one("SELECT 1 FROM users u JOIN kelas k USING (id_kelas)
        WHERE u.id_user = :id AND k.closed_at IS NULL AND k.plus_until > CURRENT_TIMESTAMP", ['id' => $idUser]);
    if ($eligible === null) {
        throw new InvalidArgumentException('Telegram tersedia dengan putu. Plus aktif.');
    }
    $token = bin2hex(random_bytes(24));
    db_exec(
        "INSERT INTO putu_bot.accounts (id_user, connect_hash, connect_expires)
         VALUES (:id, :hash, CURRENT_TIMESTAMP + INTERVAL '10 minutes')
         ON CONFLICT (id_user) DO UPDATE SET connect_hash = EXCLUDED.connect_hash,
             connect_expires = EXCLUDED.connect_expires",
        ['id' => $idUser, 'hash' => hash('sha256', $token)]
    );
    return 'https://t.me/' . telegram_config('TELEGRAM_BOT_USERNAME') . '?start=' . $token;
}

function telegram_disconnect(int $idUser): void
{
    db_exec(
        'UPDATE putu_bot.accounts SET chat_id = NULL, connected_at = NULL,
             connect_hash = NULL, connect_expires = NULL WHERE id_user = :id',
        ['id' => $idUser]
    );
    db_exec("DELETE FROM putu_bot.pai_sessions WHERE id_user = :id AND channel = 'telegram'", ['id' => $idUser]);
}

/** Pesan tes selalu menuju akun yang terhubung ke user login, bukan chat_id dari form. */
function telegram_test_notification(int $idUser, callable $send): void
{
    if (!telegram_configured()) {
        throw new InvalidArgumentException('Bot Telegram belum diaktifkan oleh pengelola PUTU.');
    }
    $account = telegram_account($idUser);
    if ($account['chat_id'] === null) {
        throw new InvalidArgumentException('Hubungkan akun Telegram terlebih dahulu sebelum mengirim pesan tes.');
    }
    $send((int) $account['chat_id'], notification_telegram_text(notification_message(['kind' => 'test', 'channel' => 'telegram'])));
}

/** Hanya private chat yang boleh menghubungkan akun atau menerima data pribadi. */
function pai_telegram_html(string $reply): string
{
    $safe = htmlspecialchars($reply, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safe = preg_replace('/^([^\n]+)(?=\n  - Pukul:)|^(\d+\. [^\n]+)$/mu', '<b>$0</b>', $safe);
    return preg_replace('/^  - (Pukul: |Tenggat: )?/mu', '   • $1', $safe);
}

function telegram_handle_update(array $update, callable $send, ?callable $download = null): void
{
    $message = $update['message'] ?? [];
    $chat = $message['chat'] ?? [];
    $chatId = $chat['id'] ?? null;
    if (($chat['type'] ?? '') !== 'private' || !is_int($chatId) || $chatId < 1
        || ($message['from']['id'] ?? null) !== $chatId) {
        return;
    }
    $loadImage = null;
    if (is_array($message['photo'] ?? null) && $message['photo']) {
        $best = null;
        foreach ($message['photo'] as $size) {
            if (!is_string($size['file_id'] ?? null) || ($size['file_size'] ?? 0) > PAI_MAX_IMAGE_BYTES) continue;
            $pixels = ($size['width'] ?? 0) * ($size['height'] ?? 0);
            if ($pixels > ($best['pixels'] ?? 0) && $pixels <= 16000000) {
                $best = ['pixels' => $pixels, 'id' => $size['file_id']];
            }
        }
        $loadImage = static fn() => $best ? ($download ?? 'telegram_photo')($best['id']) : '';
        $text = trim($message['caption'] ?? '');
    } elseif (is_string($message['text'] ?? null)) {
        $text = trim($message['text']);
    } else {
        return;
    }
    if (!$loadImage && (isset($message['forward_origin']) || isset($message['forward_date']) || isset($message['via_bot']))) {
        $send($chatId, 'Pesan terusan tidak dijalankan sebagai perintah. Ketik sendiri permintaan atau konfirmasi di chat ini.');
        return;
    }
    if (!$loadImage && preg_match('/^\/start ([a-f0-9]{48})$/D', $text, $match)) {
        // Satu UPDATE mengonsumsi token; akun Telegram lain tidak dapat menimpa koneksi yang ada.
        $account = db_one(
            'UPDATE putu_bot.accounts SET chat_id = :chat, connected_at = CURRENT_TIMESTAMP,
                 connect_hash = NULL, connect_expires = NULL
             WHERE connect_hash = :hash AND connect_expires > CURRENT_TIMESTAMP
               AND EXISTS (SELECT 1 FROM public.users u JOIN public.kelas k USING (id_kelas)
                           WHERE u.id_user = accounts.id_user
                             AND k.closed_at IS NULL AND k.plus_until > CURRENT_TIMESTAMP)
               AND NOT EXISTS (SELECT 1 FROM putu_bot.accounts WHERE chat_id = :existing)
             RETURNING id_user',
            ['chat' => $chatId, 'hash' => hash('sha256', $match[1]), 'existing' => $chatId]
        );
        $send($chatId, $account === null
            ? 'Tautan tidak berlaku atau Telegram ini sudah terhubung. Cek Pengaturan PUTU; putuskan koneksi lama sebelum menghubungkan ulang.'
            : 'Telegram berhasil terhubung ke PUTU! Atur waktu pengingat di Pengaturan PUTU. Ketik /disconnect untuk memutus koneksi.');
    } elseif (!$loadImage && strtolower($text) === '/disconnect') {
        $account = db_one('SELECT id_user FROM putu_bot.accounts WHERE chat_id = :chat', ['chat' => $chatId]);
        if ($account !== null) {
            telegram_disconnect((int) $account['id_user']);
        }
        $send($chatId, 'Koneksi PUTU diputus. Kamu tidak akan menerima notifikasi lagi. Hubungkan kembali lewat Pengaturan PUTU.');
    } else {
        $control = !$loadImage && in_array(strtolower($text), PAI_SESSION_COMMANDS, true);
        $chatInput = $loadImage || !str_starts_with($text, '/') || preg_match('~^/(?:tugas|pengumuman|revisi|draf)\b~i', $text);
        if (is_int($message['message_id'] ?? null) && ($control || ($chatInput && env('PAI_ENABLED', '0') === '1'))) {
            try {
                $reply = pai_chat('telegram', (string) $chatId, '', (string) $message['message_id'], $text, $loadImage);
            } catch (Throwable) {
                error_log('[pai/telegram] Percakapan gagal diproses.');
                $reply = 'PAI belum bisa menjawab saat ini. Coba lagi sebentar, ya.';
            }
            if ($reply !== null) $send($chatId, pai_telegram_html($reply), 'HTML');
            if (pai_identity('telegram', (string) $chatId, '') !== null) return;
        }
        $send($chatId, "Halo! Aku bot pengingat PUTU.\n\nHubungkan akun lewat Pengaturan PUTU → Hubungkan Telegram, lalu tekan Start.\nAtur pengingat deadline dan notifikasi pengumuman di web.\n/stop — batalkan draf dan aksi tertunda\n/compact — ringkas konteks\n/new atau /clear — mulai dari awal\n/disconnect — putuskan koneksi\n\nAdmin kelas bisa mengetik /draf untuk panduan tugas dan pengumuman.\n\nDengan putu. Plus, kamu bisa ngobrol, cek tugas, atau kirim foto dengan pertanyaan. Foto diproses JuanRouter. Hindari data sensitif.");
    }
}
