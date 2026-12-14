<?php
/** Integration test: hanya database khusus tes; tidak menghubungi Telegram. */
require __DIR__ . '/../app/config/database.php';
require __DIR__ . '/../app/telegram.php';
require __DIR__ . '/../app/telegram-api.php';
require __DIR__ . '/../app/notification-channels.php';
require __DIR__ . '/../app/notifications.php';
require __DIR__ . '/../app/paket.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

check(str_ends_with(env('DB_NAME', ''), '_test'), 'DB_NAME harus berakhiran _test.');
check((int) db_one('SELECT COUNT(*) AS n FROM public.users')['n'] === 0, 'Gunakan DB tes kosong.');
putenv('TELEGRAM_BOT_TOKEN=123:test');
putenv('TELEGRAM_BOT_USERNAME=putu_pbl_bot');
putenv('APP_URL=https://putu.example.test');
db()->beginTransaction();
try {
    $classA = (int) db_one("INSERT INTO kelas (nama_kelas, kode_gabung) VALUES ('A', 'TEST-A') RETURNING id_kelas")['id_kelas'];
    $classB = (int) db_one("INSERT INTO kelas (nama_kelas, kode_gabung) VALUES ('B', 'TEST-B') RETURNING id_kelas")['id_kelas'];
    $users = [];
    foreach (['Alice' => $classA, 'Bob' => $classA, 'Carol' => $classB] as $name => $class) {
        $users[$name] = (int) db_one(
            "INSERT INTO users (nama, email, password_hash, id_kelas) VALUES (:name, :email, 'unused', :class) RETURNING id_user",
            ['name' => $name, 'email' => strtolower($name) . '@example.test', 'class' => $class]
        )['id_user'];
    }
    $alice = $users['Alice'];
    $bob = $users['Bob'];
    $carol = $users['Carol'];
    $testMessages = [];
    $testSend = function (int $chat, string $text) use (&$testMessages): void { $testMessages[] = [$chat, $text]; };
    try {
        telegram_test_notification($alice, $testSend);
        throw new LogicException('Tes notifikasi harus menolak user yang belum terhubung.');
    } catch (InvalidArgumentException $expected) {
        check($testMessages === [], 'Tidak boleh mengirim tes sebelum akun terhubung.');
    }
    check(telegram_account($alice)['reminder_hours'] === 24, 'Default reminder harus 24 jam.');
    telegram_preferences($alice, '24', true, true);
    telegram_preferences($bob, '1', true, false);
    telegram_preferences($carol, '24', true, true);
    foreach (['0', '169', '-1', '1.5', '1e2', '', '99999999999'] as $bad) {
        try {
            telegram_preferences($alice, $bad, true, true);
            throw new LogicException('Preferensi tidak valid diterima: ' . $bad);
        } catch (InvalidArgumentException $expected) {
        }
    }
    check((int) telegram_account($alice)['reminder_hours'] === 24, 'Validasi gagal mengubah preferensi.');
    $messages = [];
    $send = function (int $chat, string $text) use (&$messages): void { $messages[] = [$chat, $text]; };
    $deliverTelegram = fn (callable $send): int => notification_deliver(['telegram'],
        fn (array $item, array $message) => $send((int) $item['target'], notification_telegram_text($message)));
    $update = function (int $chat, string $text): array {
        return ['message' => ['chat' => ['type' => 'private', 'id' => $chat], 'from' => ['id' => $chat], 'text' => $text]];
    };
    $tokenFromUrl = function (string $url): string {
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        return $query['start'];
    };
    try {
        telegram_connect_url($alice);
        throw new LogicException('Trial boleh membuat tautan Telegram.');
    } catch (InvalidArgumentException $expected) {
        check(telegram_account($alice)['connect_hash'] === null, 'Trial tidak boleh mendapatkan token Telegram.');
    }
    db_exec("UPDATE kelas SET plus_until = CURRENT_TIMESTAMP + INTERVAL '10 days'");
    $oldToken = $tokenFromUrl(telegram_connect_url($alice));
    $token = $tokenFromUrl(telegram_connect_url($alice));
    check(strlen($token) === 48 && $token !== $oldToken, 'Token harus acak dan sesuai batas deep link.');
    check(telegram_account($alice)['connect_hash'] === hash('sha256', $token), 'Hanya hash token yang disimpan.');
    telegram_handle_update($update(101, '/start ' . $oldToken), $send);
    check(telegram_account($alice)['chat_id'] === null, 'Tautan lama harus dibatalkan saat membuat tautan baru.');
    $group = $update(101, '/start ' . $token);
    $group['message']['chat']['type'] = 'group';
    telegram_handle_update($group, $send);
    $forged = $update(101, '/start ' . $token);
    $forged['message']['from']['id'] = 999;
    telegram_handle_update($forged, $send);
    check(telegram_account($alice)['chat_id'] === null, 'Group/pengirim yang berbeda tidak boleh menghubungkan akun.');
    telegram_handle_update($update(101, '/start ' . $token), $send);
    check((int) telegram_account($alice)['chat_id'] === 101, 'Token sah harus menghubungkan akun.');
    telegram_handle_update($update(999, '/start ' . $token), $send);
    check((int) telegram_account($alice)['chat_id'] === 101, 'Token sekali pakai tidak boleh diambil alih.');
    check(telegram_account($alice)['connect_hash'] === null, 'Token harus habis setelah berhasil.');
    telegram_test_notification($alice, $testSend);
    check(count($testMessages) === 1 && $testMessages[0][0] === 101, 'Pesan tes harus dikirim sekali ke Telegram milik user.');
    check(str_contains($testMessages[0][1], '<b>Tes notifikasi PUTU</b>') && str_contains($testMessages[0][1], 'WIB')
        && str_contains($testMessages[0][1], 'https://putu.example.test/app/pages/pengaturan.php'),
        'Pesan tes harus memiliki judul tebal, waktu WIB, dan tautan pengaturan.');

    $bobToken = $tokenFromUrl(telegram_connect_url($bob));
    telegram_handle_update($update(101, '/start ' . $bobToken), $send);
    check(telegram_account($bob)['chat_id'] === null, 'Satu Telegram tidak boleh terhubung ke dua akun.');
    db_exec("UPDATE putu_bot.accounts SET connect_expires = CURRENT_TIMESTAMP - INTERVAL '1 minute' WHERE id_user = :id", ['id' => $bob]);
    telegram_handle_update($update(102, '/start ' . $bobToken), $send);
    check(telegram_account($bob)['chat_id'] === null, 'Token kedaluwarsa harus ditolak.');
    $bobToken = $tokenFromUrl(telegram_connect_url($bob));
    $linkUntil = db_one('SELECT plus_until FROM kelas WHERE id_kelas = :kelas', ['kelas' => $classA])['plus_until'];
    db_exec('UPDATE kelas SET plus_until = CURRENT_TIMESTAMP WHERE id_kelas = :kelas', ['kelas' => $classA]);
    telegram_handle_update($update(102, '/start ' . $bobToken), $send);
    check(telegram_account($bob)['chat_id'] === null, 'Tautan Telegram tidak berlaku saat paket kelas habis.');
    db_exec('UPDATE kelas SET plus_until = :until WHERE id_kelas = :kelas', ['until' => $linkUntil, 'kelas' => $classA]);
    telegram_handle_update($update(102, '/start ' . $tokenFromUrl(telegram_connect_url($bob))), $send);
    telegram_handle_update($update(103, '/start ' . $tokenFromUrl(telegram_connect_url($carol))), $send);

    $courseA = (int) db_one("INSERT INTO mata_kuliah (id_kelas, nama_matkul, sks, semester) VALUES (:class, 'Basis Data', 3, 3) RETURNING id_matkul", ['class' => $classA])['id_matkul'];
    $courseB = (int) db_one("INSERT INTO mata_kuliah (id_kelas, nama_matkul, sks, semester) VALUES (:class, 'Jaringan', 3, 3) RETURNING id_matkul", ['class' => $classB])['id_matkul'];
    $task = function (int $course, string $title, string $interval) use ($alice): int {
        return (int) db_one(
            "INSERT INTO tugas (id_matkul, dibuat_oleh, judul_tugas, deskripsi, deadline, created_at)
             VALUES (:course, :user, :title, 'test', CURRENT_TIMESTAMP + CAST(:interval AS interval), NULL) RETURNING id_tugas",
            ['course' => $course, 'user' => $alice, 'title' => $title, 'interval' => $interval]
        )['id_tugas'];
    };
    $due = $task($courseA, 'Tugas dekat', '2 hours');
    $done = $task($courseA, 'Sudah selesai', '2 hours');
    $expired = $task($courseA, 'Sudah lewat', '-1 minute');
    $future = $task($courseA, 'Masih jauh', '48 hours');
    $inactive = $task($courseA, 'Tugas nonaktif', '2 hours');
    db_exec('UPDATE tugas SET aktif = FALSE WHERE id_tugas = :id', ['id' => $inactive]);
    $otherClass = $task($courseB, 'Tugas kelas B', '2 hours');
    db_exec("INSERT INTO progres_tugas (id_user, id_tugas, status, selesai_at) VALUES (:user, :task, 'done', CURRENT_TIMESTAMP)", ['user' => $alice, 'task' => $done]);
    $pending = notification_pending(['telegram']);
    check(count($pending) === 2, 'Harus ada dua reminder: Alice dan Carol; Bob memakai 1 jam.');
    check((int) $pending[0]['id_user'] === $alice && (int) $pending[0]['source_id'] === $due, 'Reminder Alice harus hanya tugas aktif kelas A.');
    check((int) $pending[1]['id_user'] === $carol && (int) $pending[1]['source_id'] === $otherClass, 'Carol hanya boleh mendapat tugas kelas B.');
    $message = notification_message($pending[0]);
    $preview = notification_telegram_text($message);
    check(str_starts_with($preview, '<b>⏰ PUTU · Pengingat tugas</b>') && str_contains($preview, '>Buka tugas di PUTU</a>'),
        'Pengingat Telegram harus memakai judul tebal dan tautan berlabel.');
    $expectedDeadline = (new DateTimeImmutable($pending[0]['deadline']))->setTimezone(new DateTimeZone('Asia/Jakarta'))->format('d-m-Y H:i') . ' WIB';
    foreach ([$pending[0]['title'], $pending[0]['course'], $expectedDeadline, 'https://putu.example.test/app/pages/tugas.php'] as $detail) {
        check(str_contains($preview, $detail), 'Reminder harus memuat judul, mata kuliah, deadline lengkap, dan tautan PUTU.');
    }
    putenv('APP_URL=invalid');
    check(notification_url($message['path']) === 'https://putu.juan.web.id/app/pages/tugas.php', 'Konfigurasi invalid harus memakai domain PUTU.');
    putenv('APP_URL=http://localhost:8000/');
    check(str_ends_with(notification_telegram_text($message), "\nhttp://localhost:8000/app/pages/tugas.php"),
        'Tes localhost memakai alamat lokal sebagai teks.');
    putenv('APP_URL=https://putu.example.test');
    check($deliverTelegram($send) === 2, 'Kirim dua reminder yang memenuhi syarat.');
    check($deliverTelegram($send) === 0, 'Pemeriksaan berikutnya tidak boleh mengirim duplikat.');

    db_exec('UPDATE kelas SET plus_until = NULL');
    $sender = '6281234567890';
    $trialA = db_one("SELECT trial_until, trial_until = CURRENT_TIMESTAMP + INTERVAL '720 hours' AS starts_now
                      FROM kelas WHERE id_kelas = :kelas", ['kelas' => $classA]);
    check($trialA['starts_now'] === true, 'Kelas baru harus mulai dengan 30 hari gratis.');
    try {
        notification_whatsapp_url($alice, $sender);
        throw new LogicException('Kelas trial tidak boleh menautkan WhatsApp.');
    } catch (InvalidArgumentException $expected) {
        check(telegram_account($alice)['wa_hash'] === null, 'Trial tidak boleh mendapatkan token WhatsApp.');
    }
    try {
        paket_konfirmasi($classA, 1, 1, 'fixture-wrong-amount');
        throw new LogicException('Nominal transfer yang salah diterima.');
    } catch (InvalidArgumentException $expected) {
        check(db_one('SELECT plus_until FROM kelas WHERE id_kelas = :kelas', ['kelas' => $classA])['plus_until'] === null,
            'Pembayaran yang ditolak tidak boleh mengubah paket.');
    }
    $plusA = paket_konfirmasi($classA, 1, 39000, 'fixture-monthly-1');
    $expected = db_one("SELECT ((CAST(:until AS timestamptz) AT TIME ZONE 'Asia/Jakarta') + INTERVAL '1 month')
                               AT TIME ZONE 'Asia/Jakarta' AS expiry", ['until' => $trialA['trial_until']]);
    check($plusA === $expected['expiry'], 'Pembayaran saat trial mempertahankan sisa masa gratis.');
    check(paket_konfirmasi($classB, 1, 39000, 'FIXTURE-MONTHLY-1') === null, 'Transfer tidak boleh dipakai di kelas lain.');
    $renewal = paket_konfirmasi($classA, 6, 204000, 'fixture-semester-1');
    $expected = db_one("SELECT ((CAST(:until AS timestamptz) AT TIME ZONE 'Asia/Jakarta') + INTERVAL '6 months')
                               AT TIME ZONE 'Asia/Jakarta' AS expiry", ['until' => $plusA]);
    check($renewal === $expected['expiry'], 'Perpanjangan menambah masa Plus yang masih aktif.');
    check(db_one('SELECT plus_until FROM kelas WHERE id_kelas = :kelas', ['kelas' => $classB])['plus_until'] === null,
        'Aktivasi Plus hanya berlaku di kelas yang membayar.');
    db_exec("UPDATE kelas SET trial_until = CURRENT_TIMESTAMP - INTERVAL '2 days' WHERE id_kelas = :kelas", ['kelas' => $classB]);
    $restarted = paket_konfirmasi($classB, 1, 39000, 'fixture-after-expiry');
    $expected = db_one("SELECT ((CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Jakarta') + INTERVAL '1 month')
                               AT TIME ZONE 'Asia/Jakarta' AS expiry");
    check($restarted === $expected['expiry'], 'Masa Plus untuk paket yang sudah habis dihitung dari waktu konfirmasi.');
    db_exec("UPDATE kelas SET trial_until = CURRENT_TIMESTAMP + INTERVAL '720 hours', plus_until = NULL
             WHERE id_kelas = :kelas", ['kelas' => $classB]);
    $waUrl = notification_whatsapp_url($alice, $sender);
    $waIntent = notification_whatsapp_intent($sender, $waUrl);
    check(str_starts_with($waIntent, "intent://send?phone=$sender&text=PUTU%20")
        && str_contains($waIntent, '#Intent;scheme=whatsapp;S.browser_fallback_url=' . rawurlencode($waUrl) . ';end'),
        'Android harus mendapat intent WhatsApp langsung dengan fallback HTTPS dan token yang sama.');
    parse_str(parse_url($waUrl, PHP_URL_QUERY), $waQuery);
    db_exec('UPDATE users SET id_kelas = :kelas WHERE id_user = :user', ['kelas' => $classB, 'user' => $alice]);
    check(str_contains(notification_whatsapp_command($sender, '123456@lid', $waQuery['text']), 'tidak berlaku'),
        'Token lama harus ditolak jika pengguna pindah ke kelas trial.');
    db_exec('UPDATE users SET id_kelas = :kelas WHERE id_user = :user', ['kelas' => $classA, 'user' => $alice]);
    db_exec('UPDATE kelas SET plus_until = :until WHERE id_kelas = :kelas', ['until' => $restarted, 'kelas' => $classB]);
    check(str_contains(notification_whatsapp_command($sender, '123456@lid', $waQuery['text']), 'terhubung ke PUTU'), 'WhatsApp harus ditautkan dari chat pengirim.');
    check(str_contains(notification_whatsapp_command($sender, '987654@lid', $waQuery['text']), 'tidak berlaku'), 'Token WhatsApp tidak boleh dipakai ulang.');
    $webSession = str_repeat('a', 64);
    $subscription = json_encode(['endpoint' => 'https://fcm.googleapis.com/fcm/send/test',
        'keys' => ['p256dh' => str_repeat('a', 87), 'auth' => str_repeat('b', 22)]]);
    $validGateway = static fn (array $input): array => ['code' => $input['action'] === 'web_validate' ? 200 : 400];
    try {
        notification_web_save($alice, $webSession, $subscription, static fn (): array => ['code' => 400]);
        throw new LogicException('Subscription yang ditolak gateway tidak boleh disimpan.');
    } catch (InvalidArgumentException) {
        check(telegram_account($alice)['web_subscription'] === null, 'Browser harus tetap belum terhubung.');
    }
    notification_web_save($alice, $webSession, $subscription, $validGateway);
    try {
        db()->exec('SAVEPOINT duplicate_subscription');
        notification_web_save($bob, str_repeat('b', 64), $subscription, $validGateway);
        throw new LogicException('Subscription browser tidak boleh dimiliki dua akun.');
    } catch (InvalidArgumentException) {
        db()->exec('ROLLBACK TO SAVEPOINT duplicate_subscription');
    }
    notification_disconnect($alice, 'web', str_repeat('z', 64));
    $pending = notification_pending(['telegram', 'whatsapp', 'web']);
    check(array_column($pending, 'channel') === ['web', 'whatsapp'], 'Riwayat Telegram tidak boleh menghalangi kanal baru.');
    db_exec('UPDATE kelas SET trial_until = CURRENT_TIMESTAMP, plus_until = CURRENT_TIMESTAMP WHERE id_kelas = :kelas',
        ['kelas' => $classA]);
    check(array_column(notification_pending(['telegram', 'whatsapp', 'web']), 'channel') === ['web'],
        'Telegram dan WhatsApp berhenti setelah Plus habis. Browser tetap aktif selama tenggat.');
    db_exec('UPDATE kelas SET trial_until = :trial, plus_until = NULL WHERE id_kelas = :kelas',
        ['trial' => $trialA['trial_until'], 'kelas' => $classA]);
    check(array_column(notification_pending(['telegram', 'whatsapp', 'web']), 'channel') === ['web'],
        'Kanal WhatsApp yang sudah pernah tersambung tetap dipagari jika Plus tidak aktif.');
    db_exec('UPDATE kelas SET plus_until = :paid WHERE id_kelas = :kelas', ['paid' => $renewal, 'kelas' => $classA]);
    check(count(array_filter($pending, fn ($item) => (int) $item['source_id'] === $due && (int) $item['id_user'] === $alice)) === 2,
        'Kedua kanal baru hanya boleh menerima tugas aktif kelasnya.');
    $capture = function (array $item, array $message): void {
        check($message['path'] === 'app/pages/tugas.php', 'Kedua kanal harus membuka halaman tugas.');
        if ($item['channel'] === 'web') {
            check($message['title'] === 'PUTU · Tugas dekat' && str_starts_with($message['body'], 'Deadline ')
                && !str_contains($message['body'], 'http'), 'Browser memakai judul tugas dan isi singkat tanpa URL.');
        } else {
            check(str_contains($message['body'], "\n\nTugas dekat\nDeadline "), 'Isi WhatsApp menjaga judul dan deadline setelah pengantar.');
        }
    };
    check(notification_deliver(['telegram', 'web', 'whatsapp'], $capture) === 2, 'Satu kiriman per kanal yang dipilih.');
    check(notification_pending(['telegram', 'whatsapp', 'web']) === [], 'Semua riwayat kanal harus mencegah kiriman ulang.');
    notification_whatsapp_command($sender, '123456@lid', 'STOP');
    notification_disconnect($alice, 'web', $webSession);
    $account = telegram_account($alice);
    check($account['wa_chat'] === null && $account['web_subscription'] === null && (int) $account['chat_id'] === 101,
        'STOP dan logout browser tidak mengubah kanal Telegram.');

    telegram_preferences($alice, '168', true, true);
    $pending = notification_pending(['telegram']);
    check(count($pending) === 1 && (int) $pending[0]['source_id'] === $future, 'Perubahan preferensi hanya menambahkan tugas yang belum pernah diingatkan.');
    telegram_preferences($alice, '24', false, true);
    db_exec("UPDATE tugas SET deadline = deadline + INTERVAL '1 minute' WHERE id_tugas = :id", ['id' => $due]);
    check(notification_pending(['telegram']) === [], 'Reminder nonaktif harus dilewati meskipun deadline berubah.');
    telegram_preferences($alice, '24', true, true);
    check(count(notification_pending(['telegram'])) === 1, 'Deadline berubah harus menghasilkan satu reminder baru.');
    $failedSend = function (): void { throw new RuntimeException('Simulated network failure'); };
    check($deliverTelegram($failedSend) === 0 && count(notification_pending(['telegram'])) === 1, 'Pesan gagal harus tetap dapat dicoba ulang.');
    check($deliverTelegram($send) === 1, 'Retry pesan gagal harus berhasil.');

    // Pengumuman lama tidak dikirim, termasuk yang baru dibuat sebelum user menghubungkan akun.
    db_exec("UPDATE putu_bot.accounts SET connected_at = CURRENT_TIMESTAMP - INTERVAL '1 minute'");
    $news = function (int $class, string $age) use ($alice): int {
        return (int) db_one(
            "INSERT INTO pengumuman (id_kelas, dibuat_oleh, judul, isi_pengumuman, created_at)
             VALUES (:class, :user, 'Kabar <b>kelas</b>', :body, CURRENT_TIMESTAMP + CAST(:age AS interval)) RETURNING id_pengumuman",
            ['class' => $class, 'user' => $alice, 'body' => str_repeat('🔥', 5000), 'age' => $age]
        )['id_pengumuman'];
    };
    $news($classA, '-1 day');
    $newA = $news($classA, '0 seconds');
    $newB = $news($classB, '0 seconds');
    $pending = notification_pending(['telegram']);
    check(count($pending) === 2, 'Hanya pengumuman baru sekelas; Bob mematikan pengumuman.');
    check((int) $pending[0]['source_id'] === $newA && (int) $pending[1]['source_id'] === $newB, 'Pengumuman harus terisolasi per kelas.');
    $text = notification_telegram_text(notification_message($pending[0]));
    check(preg_match_all('/./su', $text) < 4096 && preg_match('//u', $text) === 1 && str_contains($text, '…'), 'Pesan panjang/emoji harus tetap UTF-8 dan di bawah batas Telegram.');
    check(str_contains($text, 'Kabar &lt;b&gt;kelas&lt;/b&gt;'), 'Judul dari database harus diperlakukan sebagai teks di Telegram.');
    $webNews = notification_message(array_replace($pending[0], ['channel' => 'web']));
    check($webNews['body'] === str_repeat('🔥', 100) . '…' && $webNews['path'] === 'app/pages/pengumuman.php',
        'Browser harus menerima cuplikan pengumuman yang pendek dan utuh.');
    check($deliverTelegram($send) === 2 && $deliverTelegram($send) === 0, 'Pengumuman tidak boleh terkirim ulang.');

    $task($courseA, 'Akan dibatalkan setelah fetch', '30 minutes');
    $cancelled = false;
    $cancelSend = function (int $chat, string $text) use (&$cancelled, $alice, $bob): void {
        // Setelah kiriman pertama, batalkan penerima berikutnya sebelum gilirannya.
        telegram_disconnect($bob);
        $cancelled = true;
    };
    check($deliverTelegram($cancelSend) === 1 && $cancelled, 'Disconnect setelah fetch harus membatalkan kiriman penerima berikutnya.');
    telegram_handle_update($update(101, '/disconnect'), $send);
    check(telegram_account($alice)['chat_id'] === null, '/disconnect harus memutus akun.');
    telegram_handle_update($update(101, '/disconnect'), $send);
    $carolNewTask = $task($courseB, 'Bot diblokir', '30 minutes');
    $blocked = function (): void { throw new RuntimeException('Blocked', 403); };
    check($deliverTelegram($blocked) === 0 && telegram_account($carol)['chat_id'] === null, '403 harus memutus bot yang diblokir.');
    $pendingToken = $tokenFromUrl(telegram_connect_url($alice));
    telegram_disconnect($alice);
    telegram_handle_update($update(101, '/start ' . $pendingToken), $send);
    check(telegram_account($alice)['chat_id'] === null, 'Disconnect harus membatalkan tautan yang belum digunakan.');

    check((int) db_one("SELECT COUNT(*) AS n FROM pg_tables
                      WHERE schemaname = 'putu_bot' AND NOT rowsecurity")['n'] === 0,
        'Semua tabel privat harus mengaktifkan RLS.');
    $offset = db_one('SELECT update_offset FROM putu_bot.state WHERE singleton');
    check((int) $offset['update_offset'] === 0, 'Offset polling harus tersimpan di DB.');
    $cooldown = new TelegramApiException(429, 123);
    check($cooldown->retryAfter === 123 && $cooldown->getCode() === 429, 'Retry-after tidak boleh dipotong.');

    telegram_handle_update($update(101, '/start ' . $tokenFromUrl(telegram_connect_url($alice))), $send);
    parse_str(parse_url(notification_whatsapp_url($alice, $sender), PHP_URL_QUERY), $waQuery);
    notification_whatsapp_command($sender, '123456@lid', $waQuery['text']);
    notification_web_save($alice, $webSession, $subscription, $validGateway);
    $staleBrowser = telegram_account($alice);
    db_exec("UPDATE putu_bot.accounts SET wa_connected_at = CURRENT_TIMESTAMP - INTERVAL '2 minutes',
             web_connected_at = CURRENT_TIMESTAMP - INTERVAL '1 microsecond' WHERE id_user = :id", ['id' => $alice]);
    notification_web_expire($alice, $staleBrowser['web_subscription'], $staleBrowser['web_connected_at']);
    check(telegram_account($alice)['web_subscription'] !== null, 'Respons lama tidak boleh memutus browser yang baru ditautkan.');
    db_exec("INSERT INTO pengumuman (id_kelas, dibuat_oleh, judul, isi_pengumuman, created_at)
             SELECT :class, :user, 'Backlog WhatsApp', 'test', CURRENT_TIMESTAMP - INTERVAL '1 minute'
             FROM generate_series(1, 100)", ['class' => $classA, 'user' => $alice]);
    $near = $task($courseA, 'Deadline 10 menit', '10 minutes');
    $news($classA, '0 seconds');
    $retryAt = [];
    $sentTtl = [];
    $attempts = [];
    $captureSend = function (array $item, array $message, int $ttl) use (&$sentTtl, &$attempts, $near): void {
        $channel = $item['channel'];
        $attempts[$channel] = ($attempts[$channel] ?? 0) + 1;
        if ($channel === 'whatsapp') {
            throw new NotificationGatewayException(429, 123);
        }
        if ($channel === 'web' && ((int) $item['source_id'] === $near || $item['kind'] === 'pengumuman')) {
            $sentTtl[$item['kind']] = $ttl;
        }
    };
    $before = time();
    notification_deliver(['whatsapp', 'telegram', 'web'], $captureSend, $retryAt);
    check($attempts['whatsapp'] === 1 && !empty($attempts['telegram']) && !empty($attempts['web']),
        'Batch WhatsApp gagal tidak boleh menghalangi Telegram dan Web Push.');
    check($retryAt['whatsapp'] >= $before + 123, 'Worker harus mengikuti Retry-After gateway.');
    check($sentTtl['deadline'] >= 590 && $sentTtl['deadline'] <= 600 && $sentTtl['pengumuman'] === 3600,
        'TTL pengingat dibatasi deadline. TTL pengumuman satu jam.');
    notification_deliver(['whatsapp'], $captureSend, $retryAt);
    check($attempts['whatsapp'] === 1 && count(notification_pending(['whatsapp'])) === 100,
        'Cooldown mencegah percobaan ulang dan pengiriman gagal tetap tertunda.');

    $task($courseA, 'Subscription kedaluwarsa', '30 minutes');
    $failWeb = static function (int $code) use (&$retryAt): int {
        return notification_deliver(['web'], static function () use ($code): void {
            throw new NotificationGatewayException($code);
        }, $retryAt);
    };
    check($failWeb(503) === 0 && telegram_account($alice)['web_subscription'] !== null, '503 harus mempertahankan koneksi browser.');
    unset($retryAt['web']);
    check($failWeb(410) === 0 && telegram_account($alice)['web_subscription'] === null, '410 harus melepas subscription kedaluwarsa.');

    // Pisahkan skenario notifikasi baru dari fixture pengingat lama.
    db_exec("UPDATE tugas SET aktif = FALSE");
    db_exec("UPDATE putu_bot.accounts SET connected_at = CURRENT_TIMESTAMP - INTERVAL '7 days'
             WHERE chat_id IS NOT NULL");
    db_exec("DELETE FROM putu_bot.deliveries WHERE kind = 'pengumuman'");
    db_exec("DELETE FROM pengumuman");
    telegram_preferences($alice, '24', true, true);
    telegram_preferences($bob, '24', true, false);
    telegram_handle_update($update(102, '/start ' . $tokenFromUrl(telegram_connect_url($bob))), $send);
    telegram_handle_update($update(103, '/start ' . $tokenFromUrl(telegram_connect_url($carol))), $send);
    db_exec("UPDATE putu_bot.accounts SET connected_at = CURRENT_TIMESTAMP - INTERVAL '7 days'
             WHERE chat_id IS NOT NULL");
    notification_web_save($alice, $webSession, $subscription, $validGateway);
    $created = db_all(
        "INSERT INTO tugas (id_matkul, dibuat_oleh, judul_tugas, deskripsi, jenis_tugas, deadline)
         SELECT :course, :user, jenis, 'test', jenis, NOW() + INTERVAL '3 days'
         FROM (VALUES ('tugas'), ('praktikum'), ('proyek')) AS types(jenis)
         RETURNING id_tugas, created_at",
        ['course' => $courseA, 'user' => $alice]
    );
    $legacy = $task($courseA, 'Tugas lama', '3 days');
    $classBTask = $task($courseB, 'Tugas baru kelas B', '3 days');
    db_exec('UPDATE tugas SET created_at = NOW() WHERE id_tugas = :id', ['id' => $classBTask]);
    $afterH1 = $task($courseA, 'Tenggat 25 jam lalu', '-25 hours');
    $afterH2 = $task($courseA, 'Tenggat 49 jam lalu', '-49 hours');
    $afterH3 = $task($courseA, 'Tenggat 73 jam lalu', '-73 hours');
    $afterH4 = $task($courseA, 'Tenggat 97 jam lalu', '-97 hours');
    db_exec("INSERT INTO progres_tugas (id_user, id_tugas, status, selesai_at)
             VALUES (:user, :task, 'done', NOW())", ['user' => $alice, 'task' => $afterH3]);

    $pending = notification_pending(['telegram', 'web', 'whatsapp']);
    $new = array_values(array_filter($pending, fn ($item) => $item['kind'] === 'tugas_baru'));
    check(count($new) === 10, 'Semua jenis tugas baru harus dikirim ke kanal aktif yang memilih berita.');
    foreach ($created as $row) {
        $copies = array_filter($new, fn ($item) => $item['source_id'] === $row['id_tugas']);
        check($row['created_at'] !== null && count($copies) === 3
            && array_unique(array_column($copies, 'id_user')) === [$alice],
            'Tugas, praktikum, dan proyek harus dikirim di tiga kanal Alice.');
    }
    check(!in_array($legacy, array_column($new, 'source_id'), true), 'Tugas lama tidak boleh jadi tugas baru.');
    $classBNotice = array_values(array_filter($new, fn ($item) => (int) $item['source_id'] === $classBTask));
    check(count($classBNotice) === 1 && (int) $classBNotice[0]['id_user'] === $carol, 'Tugas baru harus tetap sekelas.');
    $late = array_values(array_filter($pending, fn ($item) => $item['kind'] === 'terlambat'));
    $lateIds = array_values(array_unique(array_column($late, 'source_id')));
    sort($lateIds);
    check($lateIds === [$afterH1, $afterH3], 'Pengingat terlambat hanya jatuh pada H+1 dan H+3.');
    foreach ($late as $item) {
        check((int) $item['id_user'] !== $carol && !((int) $item['id_user'] === $alice && (int) $item['source_id'] === $afterH3),
            'Tugas terlambat hanya boleh dikirim ke anggota sekelas yang belum selesai.');
        $message = notification_message($item);
        check(str_contains($message['title'], 'Tugas belum selesai') && str_contains($message['body'], ' WIB')
            && $message['path'] === 'app/pages/tugas.php', 'Pesan terlambat harus memuat tenggat dan membuka tugas.');
    }
    // Riwayat H+1 dengan tenggat yang sama tidak boleh menghalangi H+3.
    $h3 = array_values(array_filter($late, fn ($item) => (int) $item['source_id'] === $afterH3))[0];
    db_exec("INSERT INTO putu_bot.deliveries (id_user, kind, source_id, version, channel)
             VALUES (:user, 'terlambat', :task, :version, :channel)",
        ['user' => $h3['id_user'], 'task' => $afterH3, 'version' => substr($h3['version'], 0, -1) . '1', 'channel' => $h3['channel']]);
    $sendTask = static function (array $item, array $message, int $ttl): void {
        check($ttl > 0 && $message['path'] === 'app/pages/tugas.php', 'Notifikasi tugas harus layak dikirim dan membuka halaman tugas.');
    };
    check(notification_deliver(['telegram', 'web', 'whatsapp'], $sendTask) === count($pending)
        && notification_deliver(['telegram', 'web', 'whatsapp'], $sendTask) === 0, 'Notifikasi tugas harus dideduplikasi per kanal.');

    $muted = $task($courseA, 'Pengingat setelah ubah preferensi', '-25 hours');
    telegram_preferences($alice, '24', false, true);
    $next = notification_pending(['telegram']);
    check(count($next) === 1 && (int) $next[0]['source_id'] === $muted && (int) $next[0]['id_user'] === $bob,
        'Opt-out pengingat harus dihormati.');

    echo "PASS: koneksi aman, token, preferensi, isolasi kelas, progres, deadline, tugas baru, H+1/H+3, pengumuman, retry, deduplikasi, pembatalan, /disconnect, dan RLS.\n";
} finally {
    db()->rollBack();
}
