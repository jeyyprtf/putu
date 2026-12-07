<?php
$page = 'pengaturan';
$title = 'Profil & pengaturan';
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../telegram-api.php';
require_once __DIR__ . '/../notification-channels.php';
require_once __DIR__ . '/../notifications.php';
require_once __DIR__ . '/../components/keluarKelas.php';
require_once __DIR__ . '/../profil.php';

$user = require_login(allowExpiredWrites: true);
$kelasError = keluar_kelas_proses($user);
$isOwner = (int) $user['owner_id'] === (int) $user['id_user'] && $user['role'] === 'admin';
$demoBilling = env('PUTU_DEMO_BILLING', '0') === '1';
$packageError = '';
if (is_post() && in_array(post_str('aksi'), ['plus_demo', 'plus_contact', 'pai_topup'], true)) {
    try {
        if (!csrf_verify() || !$isOwner) {
            throw new DomainException('Formulir tidak berlaku atau kamu bukan pemilik kelas.');
        }
        if (post_str('aksi') === 'plus_demo') {
            if (!$demoBilling) {
                throw new DomainException('Pembelian demo sedang tidak aktif.');
            }
            paket_demo_upgrade((int) $user['id_kelas'], (int) $user['id_user'], (filter_var(post_str('months'), FILTER_VALIDATE_INT) ?: 0), post_str('nonce'));
        } elseif (post_str('aksi') === 'pai_topup') {
            if (!$demoBilling) throw new DomainException('Top-up demo sedang tidak aktif.');
            pai_topup_demo((int) $user['id_kelas'], (int) $user['id_user'], (filter_var(post_str('credits'), FILTER_VALIDATE_INT) ?: 0), post_str('nonce'));
            redirect(url('pengaturan', ['paket' => 'topup']) . '#paket');
        } else {
            db_exec('UPDATE kelas SET owner_contact_public = CAST(:visible AS boolean)
                WHERE id_kelas = :kelas AND owner_id = :owner AND closed_at IS NULL',
                ['visible' => post_str('visible') === '1' ? 'true' : 'false', 'kelas' => $user['id_kelas'], 'owner' => $user['id_user']]);
        }
        redirect(url('pengaturan', ['paket' => post_str('aksi') === 'plus_demo' ? 'aktif' : 'kontak']) . '#paket');
    } catch (DomainException $e) {
        $packageError = $e->getMessage();
    } catch (Throwable $e) {
        error_log('[paket] ' . $e->getMessage());
        $packageError = 'Perubahan paket belum bisa disimpan.';
    }
}
$paiError = '';
if (is_post() && post_str('aksi') === 'pai_prefs') {
    try {
        if (!csrf_verify()) throw new DomainException('Formulir sudah kedaluwarsa. Muat ulang dan coba lagi.');
        pai_preferences_save((int) $user['id_user'], (int) $user['id_kelas'], post_str('preset'), post_str('nickname'),
            post_str('answer_length'), post_str('emoji_enabled') === '1', post_str('reminder_style') === '1');
        redirect(url('pengaturan', ['pai' => 'disimpan']) . '#gaya-pai');
    } catch (DomainException $e) {
        $paiError = $e->getMessage();
    } catch (Throwable) {
        error_log('[pai] Preferensi belum bisa disimpan.');
        $paiError = 'Pengaturan PAI belum bisa disimpan. Coba lagi nanti.';
    }
}
$paiPreferences = $user['plus_active'] ? pai_preferences((int) $user['id_user']) : null;

$paiWallet = $user['plus_active'] ? pai_wallet((int) $user['id_kelas'], pai_period()) : null;
$paymentHistory = $isOwner ? db_all("SELECT months, amount, payment_method,
        TO_CHAR(confirmed_at AT TIME ZONE 'Asia/Jakarta', 'DD/MM/YYYY HH24:MI') AS confirmed
    FROM putu_bot.class_payments WHERE id_kelas = :class ORDER BY confirmed_at DESC, reference DESC LIMIT 5",
    ['class' => $user['id_kelas']]) : [];
$packageUntil = (new DateTimeImmutable($user['package_until']))->setTimezone(new DateTimeZone('Asia/Jakarta'));

// ---------------------------------------------------------------- l

$profilError = '';
$profilOk = ($_GET['profil'] ?? '') === 'disimpan'
    ? 'Informasi pribadi berhasil diperbarui.'
    : '';

$formProfil = [
    'nama' => $user['nama'],
    'no_hp' => '',
];

try {
    $dataProfil = profil_ambil((int) $user['id_user']);

    if ($dataProfil === null) {
        throw new RuntimeException('Pengguna tidak ditemukan.');
    }

    $formProfil['no_hp'] = $dataProfil['no_hp'] ?? '';

    if (is_post() && post_str('aksi') === 'profil_simpan') {
        $formProfil['nama'] = trim(post_str('nama'));
        $formProfil['no_hp'] = trim(post_str('no_hp'));

        $panjangNama = text_length($formProfil['nama']);

        if (!csrf_verify()) {
            $profilError = 'Sesi form kedaluwarsa. Muat ulang halaman lalu coba lagi.';
        } elseif ($panjangNama === null || $panjangNama < 1 || $panjangNama > 80) {
            $profilError = 'Nama lengkap harus diisi dan maksimal 80 karakter.';
        } elseif (
            $formProfil['no_hp'] !== ''
            && !preg_match('/^\+?[0-9]{6,19}$/D', $formProfil['no_hp'])
        ) {
            $profilError = 'Nomor telepon harus berisi 6–19 angka dan boleh diawali tanda +.';
        } else {
            $berhasil = profil_ubah(
                (int) $user['id_user'],
                $formProfil['nama'],
                $formProfil['no_hp'] !== '' ? $formProfil['no_hp'] : null
            );

            if (!$berhasil) {
                throw new RuntimeException('Profil pengguna tidak ditemukan.');
            }

            redirect(url('pengaturan', ['profil' => 'disimpan']));
            exit;
        }
    }
} catch (Throwable $e) {
    error_log('[pengaturan/profil] ' . $e->getMessage());
    $profilError = 'Informasi pribadi belum bisa diproses. Coba lagi nanti.';
}

$gateway = notification_gateway(['action' => 'status']);
$telegram = null;
$telegramError = '';
$telegramOk = '';
$telegramReady = telegram_configured();

try {
    $telegram = telegram_account((int) $user['id_user']);

    if (is_post() && !in_array(post_str('aksi'), ['keluar_kelas', 'profil_simpan', 'plus_demo', 'plus_contact', 'pai_topup', 'pai_prefs'], true)) {
        if (!csrf_verify()) {
            $telegramError = 'Sesi form kedaluwarsa. Muat ulang halaman lalu coba lagi.';
        } elseif (in_array(post_str('aksi'), ['whatsapp_connect', 'whatsapp_test', 'telegram_connect', 'telegram_test'], true) && !$user['plus_active']) {
            throw new InvalidArgumentException('Telegram dan WhatsApp tersedia dengan putu. Plus aktif.');
        } elseif (in_array(post_str('aksi'), ['web_connect', 'web_test', 'telegram_save'], true) && !$user['class_active']) {
            throw new InvalidArgumentException('Aktifkan kembali paket kelas untuk menggunakan notifikasi.');
        } elseif (post_str('aksi') === 'telegram_connect') {
            header('Referrer-Policy: no-referrer');
            redirect(telegram_connect_url((int) $user['id_user']));
        } elseif (post_str('aksi') === 'telegram_disconnect') {
            telegram_disconnect((int) $user['id_user']);
            redirect(url('pengaturan', ['telegram' => 'disconnected']));
        } elseif (post_str('aksi') === 'telegram_save') {
            telegram_preferences(
                (int) $user['id_user'],
                post_str('reminder_hours'),
                post_str('reminders_enabled') === '1',
                post_str('news_enabled') === '1'
            );
            redirect(url('pengaturan', ['telegram' => 'saved']));
        } elseif (post_str('aksi') === 'whatsapp_connect') {
            header('Referrer-Policy: no-referrer');
            redirect(notification_whatsapp_url((int) $user['id_user'], $gateway['sender'] ?? ''));
        } elseif (in_array(post_str('aksi'), ['whatsapp_disconnect', 'web_disconnect'], true)) {
            $channel = post_str('aksi') === 'web_disconnect' ? 'web' : 'whatsapp';
            notification_disconnect((int) $user['id_user'], $channel);
            redirect(url('pengaturan', ['telegram' => 'disconnected']));
        } elseif (post_str('aksi') === 'web_connect') {
            if (empty($gateway['publicKey'])) {
                throw new InvalidArgumentException('Notifikasi browser belum siap.');
            }
            $_SESSION['notification_web'] ??= bin2hex(random_bytes(32));
            notification_web_save((int) $user['id_user'], $_SESSION['notification_web'], post_str('subscription'));
            redirect(url('pengaturan', ['telegram' => 'saved']));
        } elseif (in_array(post_str('aksi'), ['whatsapp_test', 'web_test'], true)) {
            if (time() - ($_SESSION['telegram_test_at'] ?? 0) < 30) {
                throw new InvalidArgumentException('Tunggu 30 detik sebelum mengirim pesan tes lagi.');
            }

            $channel = post_str('aksi') === 'web_test' ? 'web' : 'whatsapp';
            $target = $channel === 'web' ? ($telegram['web_subscription'] ?? null) : ($telegram['wa_chat'] ?? null);

            if ($target === null) {
                throw new InvalidArgumentException('Aktifkan kanal ini sebelum mengirim pesan tes.');
            }

            $_SESSION['telegram_test_at'] = time();

            try {
                $message = notification_message(['kind' => 'test', 'channel' => $channel]);
                notification_send_gateway($channel, $target, $message, $telegram['wa_sender'] ?? '');
            } catch (RuntimeException $error) {
                if ($channel === 'web' && in_array($error->getCode(), [400, 404, 410], true)) {
                    notification_web_expire(
                        (int) $user['id_user'],
                        $target,
                        $telegram['web_connected_at']
                    );
                    redirect(url('pengaturan', ['telegram' => 'expired']));
                }
                throw new InvalidArgumentException('Pesan tes gagal dikirim. Periksa koneksi kanal lalu coba lagi.');
            }

            redirect(url('pengaturan', ['telegram' => 'accepted']));
        } elseif (post_str('aksi') === 'telegram_test') {
            if (time() - ($_SESSION['telegram_test_at'] ?? 0) < 30) {
                throw new InvalidArgumentException('Tunggu 30 detik sebelum mengirim pesan tes lagi.');
            }

            telegram_test_notification((int) $user['id_user'], function (int $chatId, string $text): void {
                $_SESSION['telegram_test_at'] = time();
                telegram_api('sendMessage', ['chat_id' => $chatId, 'text' => $text, 'parse_mode' => 'HTML',
                    'link_preview_options' => ['is_disabled' => true]]);
            });
            redirect(url('pengaturan', ['telegram' => 'tested']));
        } else {
            $telegramError = 'Aksi tidak dikenal.';
        }
    }

    $status = $_GET['telegram'] ?? '';
    $telegramOk = match ($status) {
        'saved' => 'Pengaturan notifikasi disimpan.',
        'disconnected' => 'Koneksi notifikasi diputus.',
        'tested' => 'Pesan tes berhasil dikirim. Cek chat bot PUTU di Telegram.',
        'accepted' => 'Pesan tes diterima layanan pengiriman. Cek perangkatmu.',
        'expired' => 'Langganan browser kedaluwarsa. Aktifkan lagi pada perangkatmu.',
        default => '',
    };
} catch (InvalidArgumentException $e) {
    $telegramError = $e->getMessage();
} catch (TelegramApiException $e) {
    error_log('[telegram test] Pengiriman gagal (kode ' . $e->getCode() . ').');
    $telegramError = match ($e->getCode()) {
        403 => 'Bot tidak dapat mengirim pesan. Buka Telegram dan pastikan bot PUTU tidak diblokir.',
        429 => 'Telegram membatasi pengiriman. Coba lagi setelah ' . $e->retryAfter . ' detik.',
        default => 'Pesan tes belum bisa dikirim. Coba lagi nanti atau hubungi pengelola PUTU.',
    };
} catch (Throwable $e) {
    error_log('[telegram settings] ' . $e->getMessage());
    $telegramError = 'Pengaturan Telegram belum tersedia. Hubungi pengelola PUTU.';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <?php require __DIR__ . '/../components/head.php'; ?>
</head>
<body class="bg-[#F5F5F4] font-sans text-[#1C1917] antialiased [color-scheme:light] dark:bg-stone-950 dark:text-stone-100 dark:[color-scheme:dark]">
    <?php
    $settingPanel = 'min-w-0 rounded-3xl border border-[#D6D3D1] bg-white dark:border-stone-800 dark:bg-stone-900';
    $settingField = 'min-h-12 w-full rounded-3xl border border-[#D6D3D1] bg-white px-4 py-3 text-sm text-[#1C1917] placeholder:text-[#78716C]'
        . ' focus:border-[#4F8A00] focus:outline-2 focus:outline-offset-2 focus:outline-[#4F8A00]'
        . ' dark:border-stone-700 dark:bg-stone-900 dark:text-stone-100 dark:placeholder:text-stone-400 dark:focus:border-lime-300 dark:focus:outline-lime-300';
    $settingButton = 'inline-flex min-h-11 items-center justify-center gap-2 rounded-2xl bg-[#7CCF00] px-5 py-3 text-sm font-bold text-[#1E240E] transition hover:bg-[#BBF451]'
        . ' dark:bg-lime-500 dark:text-lime-950 dark:hover:bg-lime-300';
    $settingSecondary = 'inline-flex min-h-11 items-center justify-center gap-2 rounded-2xl bg-[#EEECE9] px-5 py-3 text-sm font-bold text-[#1C1917] transition hover:bg-[#D6D3D1]'
        . ' dark:bg-stone-800 dark:text-stone-200 dark:hover:bg-stone-700';
    ?>

    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <div class="lg:ml-68">
        <?php require __DIR__ . '/../components/navbar.php'; ?>
        <main id="konten" class="workspace-content mx-auto max-w-7xl px-5 py-8 sm:px-8 lg:px-10 lg:py-10">
            <div class="mb-7">
                <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">
                    Profil &amp; pengaturan<span class="text-[#4F8A00] dark:text-lime-300">.</span>
                </h1>
                <p class="mt-3 text-sm leading-6 text-[#57534E] dark:text-stone-400">
                    Ruang kecil untuk hal-hal tentang kamu.
                </p>
            </div>

            <div class="grid items-start gap-4 lg:grid-cols-2 lg:gap-5">
                <section aria-labelledby="profile-title" class="<?= e($settingPanel) ?> overflow-hidden">
                    <div class="flex items-center gap-4 border-b border-[#D6D3D1] bg-[#F5F5F4] p-5 sm:p-6 dark:border-stone-800 dark:bg-stone-950/30">
                        <span class="flex size-16 shrink-0 items-center justify-center rounded-3xl bg-[#ECFCCB] text-2xl font-semibold text-[#365314] dark:bg-lime-300/15 dark:text-lime-200">
                            <?= e($profile['initial']) ?>
                        </span>
                        <div class="min-w-0">
                            <p class="truncate text-lg font-semibold"><?= e($profile['name']) ?></p>
                            <p class="mt-1 text-xs text-[#57534E] dark:text-stone-400">
                                <?= e($profile['role']) ?> · <?= e($profile['kelas']) ?>
                            </p>
                        </div>
                    </div>

                    <div class="p-5 sm:p-6">
                        <h2 id="profile-title" class="text-base font-semibold">Informasi pribadi</h2>
                        <form id="profile-form" action="<?= e(url('pengaturan')) ?>" method="POST" class="mt-6 space-y-5">
                            <?= csrf_field() ?>
                            <input type="hidden" name="aksi" value="profil_simpan">

                            <div>
                                <label for="profile-name" class="mb-2 block text-xs font-semibold">Nama lengkap</label>
                                <input id="profile-name" name="nama" type="text"
                                       value="<?= e($formProfil['nama']) ?>"
                                       required maxlength="80" autocomplete="name"
                                       class="<?= e($settingField) ?>">
                            </div>

                            <div>
                                <label for="profile-phone" class="mb-2 block text-xs font-semibold">Nomor telepon</label>
                                <input id="profile-phone" name="no_hp" type="tel"
                                       value="<?= e($formProfil['no_hp']) ?>"
                                       maxlength="20" autocomplete="tel" placeholder="Contoh: 081234567890"
                                       aria-describedby="profile-phone-hint"
                                       class="<?= e($settingField) ?>">
                            </div>

                            <?php if ($profilOk !== ''): ?>
                                <p role="status" class="text-sm text-[#166534] dark:text-lime-200"><?= e($profilOk) ?></p>
                            <?php endif; ?>

                            <?php if ($profilError !== ''): ?>
                                <p role="alert" class="text-sm text-[#B91C1C] dark:text-red-300"><?= e($profilError) ?></p>
                            <?php endif; ?>

                            <div class="flex flex-wrap justify-end gap-3 border-t border-[#D6D3D1] pt-5 dark:border-stone-800">
                                <button id="profile-save" type="submit" class="<?= e($settingButton) ?> w-full rounded-3xl">
                                    <?= icon('check', 'size-4') ?> Simpan perubahan
                                </button>
                            </div>
                        </form>
                    </div>
                </section>

                <section aria-labelledby="class-title" class="<?= e($settingPanel) ?> p-5 sm:p-6">
                    <span class="inline-flex size-11 items-center justify-center rounded-3xl border border-[#D6D3D1] bg-white text-[#365314] dark:border-stone-800 dark:bg-stone-900 dark:text-lime-300">
                        <?= icon('book') ?>
                    </span>
                    <h2 id="class-title" class="mt-4 text-base font-semibold">Kelas kamu</h2>
                    <p class="mt-2 text-xs leading-6 text-[#57534E] dark:text-stone-400">
                        Tempat tugas, jadwal, dan kabar kelasmu berkumpul.
                    </p>

                    <dl class="mt-5 space-y-4 border-t border-[#D6D3D1] pt-5 text-sm dark:border-stone-800">
                        <div>
                            <dt class="text-xs text-[#57534E] dark:text-stone-400">Kelas</dt>
                            <dd class="mt-1.5 font-medium"><?= e($profile['kelas']) ?></dd>
                        </div>
                        <div>
                            <dt class="text-xs text-[#57534E] dark:text-stone-400">Peran</dt>
                            <dd class="mt-1.5 font-medium"><?= e($profile['role']) ?></dd>
                        </div>
                        <?php if ($currentUser['role'] === 'admin'): ?>
                            <div>
                                <dt class="text-xs text-[#57534E] dark:text-stone-400">
                                    Kode gabung (bagikan ke teman sekelas)
                                </dt>
                                <dd class="mt-1.5">
                                    <button type="button" id="copy-kode-gabung"
                                            data-kode="<?= e($currentUser['kode_gabung']) ?>"
                                            class="inline-flex min-h-11 items-center gap-2 rounded-xl text-left text-[#365314] transition hover:text-[#1E240E] focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-[#4F8A00] dark:text-lime-300 dark:hover:text-lime-200 dark:focus-visible:outline-lime-300"
                                            aria-label="Salin kode gabung <?= e($currentUser['kode_gabung']) ?>">
                                        <span class="font-mono text-base font-semibold tracking-[0.2em]">
                                            <?= e($currentUser['kode_gabung']) ?>
                                        </span>
                                        <?= icon('copy', 'size-4') ?>
                                    </button>
                                    <span id="copy-kode-status" role="status" class="ml-2 text-xs text-[#57534E] dark:text-stone-400"></span>
                                </dd>
                            </div>
                        <?php endif; ?>
                    </dl>

                    <a href="<?= e(url('jadwal')) ?>" class="mt-5 flex min-h-11 items-center justify-between gap-2 border-t border-[#D6D3D1] pt-4 text-xs font-semibold text-[#365314] dark:border-stone-800 dark:text-lime-300">
                        Lihat jadwal kelas <?= icon('arrow', 'size-4') ?>
                    </a>

                    <?php if ($kelasError !== ''): ?>
                        <p role="alert" class="mt-4 rounded-2xl bg-red-50 px-4 py-3 text-sm text-[#B91C1C] dark:bg-red-300/10 dark:text-red-300">
                            <?= e($kelasError) ?>
                        </p>
                    <?php endif; ?>

                    <button type="button" id="buka-keluar-kelas"
                            class="<?= e($settingSecondary) ?> mt-4 w-full text-[#B91C1C]! dark:text-red-300!">
                        Keluar kelas
                    </button>
                </section>
            </div>

            <?php require __DIR__ . '/../components/putu-plus.php'; ?>
            <?php if ($paiPreferences !== null || $paiError !== ''): ?>
                <?php require __DIR__ . '/../components/pai-preferences.php'; ?>
            <?php endif; ?>

            <section aria-labelledby="telegram-title" class="<?= e($settingPanel) ?> mt-5 p-5 sm:p-6">
                <h2 id="telegram-title" class="text-base font-semibold">Notifikasi</h2>
                <p class="mt-2 text-sm leading-6 text-[#57534E] dark:text-stone-400">
                    Pengingat pribadi untuk tugas yang belum selesai dan kabar dari kelasmu.
                </p>

                <?php if ($telegramOk !== ''): ?>
                    <p role="status" class="mt-4 text-sm text-[#166534] dark:text-lime-200"><?= e($telegramOk) ?></p>
                <?php endif; ?>

                <?php if ($telegramError !== ''): ?>
                    <p role="alert" class="mt-4 text-sm text-[#B91C1C] dark:text-red-300"><?= e($telegramError) ?></p>
                <?php endif; ?>

                <?php if (!$user['plus_active']): ?>
                    <p class="mt-4 text-sm">Telegram tersedia dengan <a class="underline" href="#paket">putu. Plus</a>.</p>
                <?php elseif (!$telegramReady): ?>
                    <p class="mt-4 text-sm text-[#57534E] dark:text-stone-400">
                        Bot Telegram belum diaktifkan oleh pengelola PUTU.
                    </p>
                <?php endif; ?>

                <?php if ($telegram !== null): ?>
                    <p class="mt-4 text-sm font-semibold">
                        <?= $telegram['chat_id'] !== null ? 'Telegram terhubung' : 'Telegram belum terhubung' ?>
                    </p>

                    <?php if ($telegram['chat_id'] === null && $telegramReady && $user['plus_active']): ?>
                        <p id="telegram-connect-hint" class="mt-2 text-xs leading-6 text-[#57534E] dark:text-stone-400">
                            Buka bot, tekan Start, lalu kembali dan muat ulang halaman ini untuk melihat status koneksi. Tautan berlaku 10 menit.
                        </p>
                        <form action="<?= e(url('pengaturan')) ?>" method="POST" target="_blank" rel="noopener noreferrer" class="mt-3">
                            <?= csrf_field() ?>
                            <button name="aksi" value="telegram_connect" class="<?= e($settingButton) ?>" aria-describedby="telegram-connect-hint">
                                Hubungkan Telegram <?= icon('arrow', 'size-4') ?>
                            </button>
                        </form>
                    <?php endif; ?>

                    <form action="<?= e(url('pengaturan')) ?>" method="POST" class="mt-5 max-w-xl space-y-4">
                        <?= csrf_field() ?>
                        <input type="hidden" name="aksi" value="telegram_save">

                        <div>
                            <label for="reminder-hours" class="mb-2 block text-xs font-semibold">
                                Ingatkan berapa jam sebelum deadline?
                            </label>
                            <input id="reminder-hours" name="reminder_hours" type="number"
                                   min="1" max="168" step="1" required
                                   value="<?= e((int) $telegram['reminder_hours']) ?>"
                                   aria-describedby="reminder-hours-hint" class="<?= e($settingField) ?>">
                            <p id="reminder-hours-hint" class="mt-2 text-xs leading-6 text-[#57534E] dark:text-stone-400">
                                1–168 jam, berlaku untuk semua tugasmu. Contoh: 24 untuk sehari sebelumnya. Satu pengingat per tugas; jika deadline berubah, pengingat dapat dikirim lagi.
                            </p>
                        </div>

                        <label class="flex min-h-11 items-center gap-3 text-sm">
                            <input name="reminders_enabled" type="checkbox" value="1"
                                   <?= $telegram['reminders_enabled'] ? 'checked' : '' ?> class="size-4 accent-lime-500">
                            Aktifkan pengingat deadline
                        </label>
                        <label class="flex min-h-11 items-center gap-3 text-sm">
                            <input name="news_enabled" type="checkbox" value="1"
                                   <?= $telegram['news_enabled'] ? 'checked' : '' ?> class="size-4 accent-lime-500">
                            Kirim pengumuman kelas ke kanal yang terhubung
                        </label>
                        <button type="submit" class="<?= e($settingButton) ?> disabled:opacity-50" <?= !$user['class_active'] ? 'disabled' : '' ?>>Simpan notifikasi</button>
                    </form>

                    <?php if ($telegram['chat_id'] !== null): ?>
                        <form action="<?= e(url('pengaturan')) ?>" method="POST" class="mt-5 border-t border-[#D6D3D1] pt-5 dark:border-stone-800">
                            <?= csrf_field() ?>
                            <button name="aksi" value="telegram_test"
                                    class="<?= e($settingSecondary) ?> disabled:cursor-not-allowed disabled:opacity-50"
                                    aria-describedby="telegram-test-hint" <?= !$telegramReady || !$user['plus_active'] ? 'disabled' : '' ?>>
                                <?= icon('bell', 'size-4') ?>Tes notifikasi
                            </button>
                            <p id="telegram-test-hint" class="mt-2 text-xs leading-6 text-[#57534E] dark:text-stone-400">
                                Kirim satu pesan percobaan ke Telegram kamu. Jeda 30 detik antartes.
                            </p>
                        </form>
                        <form action="<?= e(url('pengaturan')) ?>" method="POST" class="mt-4">
                            <?= csrf_field() ?>
                            <button name="aksi" value="telegram_disconnect" class="<?= e($settingSecondary) ?>">
                                Putuskan koneksi Telegram
                            </button>
                        </form>
                    <?php endif; ?>

                    <?php require __DIR__ . '/../components/notification-channels.php'; ?>
                <?php endif; ?>
            </section>

            <section class="mt-5">
                <form action="<?= e(url('logout')) ?>" method="POST" class="lg:hidden" data-logout-confirm>
                    <?= csrf_field() ?>
                    <button type="submit" class="<?= e($settingSecondary) ?> w-full rounded-3xl text-[#B91C1C]! dark:text-red-400!">
                        <?= icon('logout', 'size-4') ?> Keluar dari akun
                    </button>
                </form>
            </section>
        </main>
    </div>

    <?php keluar_kelas_dialog($user, $profile['kelas']); ?>
    <?php require __DIR__ . '/../components/dock.php'; ?>
</body>
</html>
