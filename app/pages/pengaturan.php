<?php
$page = 'pengaturan';
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../telegram-api.php';
require_once __DIR__ . '/../notification-channels.php';
require_once __DIR__ . '/../notifications.php';
require_once __DIR__ . '/../components/keluarKelas.php';
require_once __DIR__ . '/../profil.php';

require_once __DIR__ . '/../payment-orders.php';
require_once __DIR__ . '/../components/settings-menu.php';

$user = require_login(allowExpiredWrites: true);
header('Cache-Control: private, no-store');
$panels = ['index'=>'Pengaturan','akun'=>'Akun Saya','usage'=>'Penggunaan AI','umum'=>'Umum',
    'notifikasi'=>'Notifikasi','pai'=>'Personalisasi Putu AI','paket'=>'Paket kelas'];
$panel = $_GET['panel'] ?? 'index';
if (!is_string($panel) || !isset($panels[$panel])) $panel = 'index';
if (isset($_GET['telegram'])) $panel = 'notifikasi';
if (isset($_GET['paket'])) $panel = $_GET['paket'] === 'topup' ? 'usage' : 'paket';
if (isset($_GET['pai'])) $panel = 'pai';
if (isset($_GET['profil'])) $panel = 'akun';
if (is_post()) {
    $panel = match (post_str('aksi')) {
        'kode_baru' => post_str('asal') === 'paket' ? 'paket' : 'akun',
        'profil_simpan', 'keluar_kelas' => 'akun',
        'plus_demo', 'plus_contact' => 'paket',
        'pai_topup' => 'usage', 'pai_prefs' => 'pai', 'bahasa' => 'umum',
        default => 'notifikasi',
    };
}
$title = $panels[$panel];
$languageError = '';
if (is_post() && post_str('aksi') === 'bahasa') {
    if (csrf_verify() && in_array(post_str('language'), ['en','id'], true)) {
        setcookie('putu-lang', post_str('language'), ['expires'=>time()+31536000,'path'=>base_url() . '/',
            'httponly'=>true,'samesite'=>'Lax','secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
        redirect(settings_url('umum'));
    }
    $languageError = 'Formulir tidak berlaku.';
}
$isOwner = (int) $user['owner_id'] === (int) $user['id_user'] && $user['role'] === 'admin';
$demoBilling = env('PUTU_DEMO_BILLING', '0') === '1';
$sandboxCheckout = $isOwner && midtrans_ready();
$renewalAvailable = paket_renewal_available($user['plus_until']);
$canBuyPlus = $renewalAvailable && ($sandboxCheckout || ($isOwner && $demoBilling && !midtrans_enabled()));
$plusAction = $user['plus_until'] !== null ? 'Perpanjang putu. Plus' : 'Dapatkan putu. Plus';
if (is_post() && in_array(post_str('aksi'), ['midtrans_start', 'midtrans_status', 'midtrans_cancel'], true)) {
    require __DIR__ . '/../actions/midtrans-checkout.php';
    return;
}
$kelasError = keluar_kelas_proses($user);
$packageError = '';
$kodeBerhasil = ($_SESSION['kode_diperbarui'] ?? null) === (int) $user['id_kelas'];
unset($_SESSION['kode_diperbarui']);
if (is_post() && post_str('aksi') === 'kode_baru') {
    if (!csrf_verify() || $user['role'] !== 'admin' || !$user['class_active']) {
        http_response_code(403);
        exit('Formulir tidak berlaku atau akses ditolak.');
    }
    try {
        if (kelas_regenerasi_kode((int) $user['id_user'], (int) $user['id_kelas'], post_str('kode_lama'))) {
            $_SESSION['kode_diperbarui'] = (int) $user['id_kelas'];
            redirect(settings_url($panel) . '#paket');
        }
        $packageError = 'Kode atau akses kelas sudah berubah. Muat ulang halaman.';
    } catch (Throwable $e) {
        error_log('[kode gabung] Gagal memperbarui kode.');
        $packageError = 'Kode belum bisa diperbarui. Silakan coba lagi.';
    }
}
if (is_post() && in_array(post_str('aksi'), ['plus_demo', 'plus_contact', 'pai_topup'], true)) {
    try {
        if (!csrf_verify() || !$isOwner) {
            throw new DomainException('Formulir tidak berlaku atau kamu bukan pemilik kelas.');
        }
        if (post_str('aksi') === 'plus_demo') {
            if (!$demoBilling || midtrans_enabled()) {
                throw new DomainException('Pembelian demo sedang tidak aktif.');
            }
            paket_demo_upgrade((int) $user['id_kelas'], (int) $user['id_user'], (filter_var(post_str('months'), FILTER_VALIDATE_INT) ?: 0), post_str('nonce'));
        } elseif (post_str('aksi') === 'pai_topup') {
            if (!$demoBilling) throw new DomainException('Top-up demo sedang tidak aktif.');
            pai_topup_demo((int) $user['id_kelas'], (int) $user['id_user'], (filter_var(post_str('credits'), FILTER_VALIDATE_INT) ?: 0), post_str('nonce'));
            redirect(settings_url('usage', ['paket' => 'topup']));
        } else {
            db_exec('UPDATE kelas SET owner_contact_public = CAST(:visible AS boolean)
                WHERE id_kelas = :kelas AND owner_id = :owner AND closed_at IS NULL',
                ['visible' => post_str('visible') === '1' ? 'true' : 'false', 'kelas' => $user['id_kelas'], 'owner' => $user['id_user']]);
        }
        redirect(url('pengaturan', ['paket' => post_str('aksi') === 'plus_demo' ? 'aktif' : 'kontak']) . (post_str('aksi') === 'plus_demo' ? '#paket' : '#detail-paket'));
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
            post_str('answer_length'), post_str('emoji_enabled') === '1', post_str('reminder_style') === '1', post_str('user_gender'));
        redirect(url('pengaturan', ['pai' => 'disimpan']) . '#gaya-pai');
    } catch (DomainException $e) {
        $paiError = $e->getMessage();
    } catch (Throwable) {
        error_log('[pai] Preferensi belum bisa disimpan.');
        $paiError = 'Pengaturan PAI belum bisa disimpan. Coba lagi nanti.';
    }
}
$paiPreferences = $panel === 'pai' && $user['plus_active'] ? pai_preferences((int) $user['id_user']) : null;

$paiWallet = in_array($panel, ['akun','usage','paket'], true) && $user['plus_active'] ? pai_wallet((int) $user['id_kelas'], pai_period()) : null;
$paymentHistory = $panel === 'paket' && $isOwner ? db_all("SELECT months, amount, payment_method,
        TO_CHAR(confirmed_at AT TIME ZONE 'Asia/Jakarta', 'DD/MM/YYYY HH24:MI') AS confirmed
    FROM putu_bot.class_payments WHERE id_kelas = :class ORDER BY confirmed_at DESC, reference DESC LIMIT 5",
    ['class' => $user['id_kelas']]) : [];
$paymentOrders = $panel === 'paket' && $sandboxCheckout ? db_all("SELECT order_id, months, amount, status, provider_method, provider_id, expires_at, payment_expires_at,
        TO_CHAR(created_at AT TIME ZONE 'Asia/Jakarta', 'DD/MM/YYYY HH24:MI') AS created
    FROM putu_bot.payment_orders WHERE id_kelas = :class
    ORDER BY (status IN ('creating', 'pending')) DESC, created_at DESC LIMIT 10", ['class' => $user['id_kelas']]) : [];
$packageUntil = (new DateTimeImmutable($user['package_until']))->setTimezone(new DateTimeZone('Asia/Jakarta'));


$profilError = '';
$profilOk = ($_GET['profil'] ?? '') === 'disimpan'
    ? 'Informasi pribadi berhasil diperbarui.'
    : '';

$formProfil = [
    'nama' => $user['nama'],
    'no_hp' => '',
    'user_gender' => 'neutral',
];

if ($panel === 'akun') {
    try {
        $dataProfil = profil_ambil((int) $user['id_user']);

        if ($dataProfil === null) {
            throw new RuntimeException('Pengguna tidak ditemukan.');
        }

        $formProfil['no_hp'] = $dataProfil['no_hp'] ?? '';
        $formProfil['user_gender'] = $dataProfil['user_gender'];

        if (is_post() && post_str('aksi') === 'profil_simpan') {
            $formProfil['nama'] = trim(post_str('nama'));
            $formProfil['no_hp'] = trim(post_str('no_hp'));
            if (isset($_POST['user_gender'])) $formProfil['user_gender'] = post_str('user_gender');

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
                    $formProfil['no_hp'] !== '' ? $formProfil['no_hp'] : null,
                    $formProfil['user_gender']
                );

                if (!$berhasil) {
                    throw new RuntimeException('Profil pengguna tidak ditemukan.');
                }

                redirect(url('pengaturan', ['profil' => 'disimpan']));
                exit;
            }
        }
    } catch (DomainException $e) {
        $profilError = $e->getMessage();
    } catch (Throwable $e) {
        error_log('[pengaturan/profil] ' . $e->getMessage());
        $profilError = 'Informasi pribadi belum bisa diproses. Coba lagi nanti.';
    }
}

if ($panel === 'notifikasi') {
    $gateway = notification_gateway(['action' => 'status']);
    $telegram = null;
    $telegramError = '';
    $telegramOk = '';
    $telegramReady = telegram_configured();
    $whatsappConnectUrl = null;
    if (!is_post() && ($_GET['whatsapp'] ?? '') === 'ready') {
        $handoff = $_SESSION['whatsapp_handoff'] ?? null;
        unset($_SESSION['whatsapp_handoff']);
        if ($user['plus_active'] && ($handoff['class'] ?? null) === (int) $user['id_kelas']
            && ($handoff['sender'] ?? null) === ($gateway['sender'] ?? '') && $handoff['expires'] > time()) {
            $whatsappConnectUrl = $handoff['url'];
            header('Referrer-Policy: no-referrer');
        }
    }

    try {
        $telegram = telegram_account((int) $user['id_user']);

        if (is_post()) {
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
                $sender = $gateway['sender'] ?? '';
                $_SESSION['whatsapp_handoff'] = [
                    'url' => notification_whatsapp_url((int) $user['id_user'], $sender),
                    'class' => (int) $user['id_kelas'],
                    'sender' => $sender,
                    'expires' => time() + 600,
                ];
                redirect(settings_url('notifikasi', ['whatsapp' => 'ready']) . '#whatsapp');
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
}
?>
<!DOCTYPE html>
<html lang="<?= app_lang() ?>">
<head>
    <?php require __DIR__ . '/../components/head.php'; ?>
</head>
<body class="bg-[#F5F5F4] font-sans text-[#1C1917] antialiased [color-scheme:light] dark:bg-stone-950 dark:text-stone-100 dark:[color-scheme:dark]">
    <?php
    $settingPanel = 'settings-surface min-w-0 rounded-3xl border border-[#D6D3D1] bg-white dark:border-stone-800 dark:bg-stone-900';
    $settingField = 'settings-field min-h-12 w-full rounded-3xl border border-[#D6D3D1] bg-white px-4 py-3 text-sm text-[#1C1917] placeholder:text-[#78716C]'
        . ' focus:border-[#4F8A00] focus:outline-2 focus:outline-offset-2 focus:outline-[#4F8A00]'
        . ' dark:border-stone-700 dark:bg-stone-900 dark:text-stone-100 dark:placeholder:text-stone-400 dark:focus:border-lime-300 dark:focus:outline-lime-300';
    $settingButton = 'settings-button inline-flex min-h-11 items-center justify-center gap-2 rounded-2xl bg-[#7CCF00] px-5 py-3 text-sm font-bold text-[#1E240E] transition hover:bg-[#BBF451]'
        . ' dark:bg-lime-500 dark:text-lime-950 dark:hover:bg-lime-300';
    $settingSecondary = 'settings-button inline-flex min-h-11 items-center justify-center gap-2 rounded-2xl bg-[#EEECE9] px-5 py-3 text-sm font-bold text-[#1C1917] transition hover:bg-[#D6D3D1]'
        . ' dark:bg-stone-800 dark:text-stone-200 dark:hover:bg-stone-700';
    ?>

    <div class="settings-layout">
        <header class="settings-header" data-settings-scroll-header>
            <a href="<?= e($panel === 'index' ? url('dashboard') : url('pengaturan')) ?>" <?= $panel === 'index' ? 'data-settings-close' : '' ?> class="settings-back glass-control" aria-label="<?= e(tr('Kembali')) ?>"><?= icon($panel === 'index' ? 'close' : 'back') ?></a>
            <h1><?= e(tr($title)) ?></h1>
            <button type="button" class="settings-back glass-control mobile-help-trigger" aria-controls="mobile-help" aria-expanded="false" aria-label="<?= e(tr('Bantuan')) ?>"><?= icon('info') ?></button>
            <nav id="mobile-help" inert aria-label="<?= e(tr('Bantuan')) ?>">
                <?php settings_help_links(); ?>
            </nav>
        </header>
        <div class="settings-columns">
        <nav class="settings-nav <?= $panel === 'index' ? 'is-index' : '' ?>" aria-label="<?= e(tr('Pengaturan')) ?>">
            <a class="settings-desktop-back settings-row" href="<?= e(url('dashboard')) ?>"><?= icon('back') ?> <?= e(tr('Kembali')) ?></a>
            <a class="settings-row identity" href="<?= e(settings_url('akun')) ?>"><b class="settings-avatar"><?= e($profile['initial']) ?></b><strong><?= e($profile['name']) ?></strong><?= icon('chevron','size-4') ?></a>
            <div class="settings-group"><?php settings_row(settings_plan_link($user)); ?></div>
            <?php foreach (settings_groups($user) as $group => $items): ?>
                <p class="menu-caption"><?= e(tr($group)) ?></p>
                <div class="settings-group"><?php foreach ($items as $item) settings_row($item, settings_url($panel)); ?></div>
            <?php endforeach; ?>
            <div class="settings-group settings-support"><?php settings_help(); ?></div>
        </nav>
        <main id="konten" class="settings-content <?= $panel === 'index' ? 'is-index' : '' ?>">
        <?php if ($panel === 'akun'): ?>
            <div class="grid items-start gap-4 lg:gap-5 xl:grid-cols-[minmax(0,2fr)_minmax(310px,1fr)]">
                <section aria-labelledby="profile-title" class="<?= e($settingPanel) ?> overflow-hidden">
                    <div class="account-heading <?= $user['plus_active'] ? 'is-plus' : '' ?> flex items-center gap-4 border-b border-[#D6D3D1] bg-[#F5F5F4] p-5 sm:p-6 dark:border-stone-800 dark:bg-stone-950/30">
                        <span class="flex size-16 shrink-0 items-center justify-center rounded-3xl bg-[#ECFCCB] text-2xl font-semibold text-[#365314] dark:bg-lime-300/15 dark:text-lime-200">
                            <?= e($profile['initial']) ?>
                        </span>
                        <div class="min-w-0">
                            <p class="truncate text-lg font-semibold"><?= e($profile['name']) ?></p>
                            <p class="mt-1 text-xs text-[#57534E] dark:text-stone-400">
                                <?= e(tr($profile['role'])) ?> · <?= e($profile['kelas']) ?>
                            </p>
                        </div>
                    </div>

                    <div class="p-5 sm:p-6">
                        <h2 id="profile-title" class="text-base font-semibold"><?= e(tr('Informasi pribadi')) ?></h2>
                        <form id="profile-form" action="<?= e(url('pengaturan')) ?>" method="POST" class="mt-6 space-y-5">
                            <?= csrf_field() ?>
                            <input type="hidden" name="aksi" value="profil_simpan">

                            <div>
                                <label for="profile-name" class="mb-2 block text-xs font-semibold"><?= e(tr('Nama lengkap')) ?></label>
                                <input id="profile-name" name="nama" type="text"
                                       value="<?= e($formProfil['nama']) ?>"
                                       required maxlength="80" autocomplete="name"
                                       class="<?= e($settingField) ?>">
                            </div>

                            <div>
                                <label for="profile-phone" class="mb-2 block text-xs font-semibold"><?= e(tr('Nomor telepon')) ?></label>
                                <input id="profile-phone" name="no_hp" type="tel"
                                       value="<?= e($formProfil['no_hp']) ?>"
                                       maxlength="20" autocomplete="tel" placeholder="<?= e(tr('Contoh: 081234567890')) ?>"
                                       class="<?= e($settingField) ?>">
                            </div>

                            <div>
                                <label for="profile-gender" class="mb-2 block text-xs font-semibold"><?= e(tr('Gender kamu (opsional)')) ?></label>
                                <select id="profile-gender" name="user_gender" class="<?= e($settingField) ?>" aria-describedby="profile-gender-help">
                                    <?php foreach (PAI_GENDERS as $value => $label): ?>
                                        <option value="<?= e($value) ?>" <?= $formProfil['user_gender'] === $value ? 'selected' : '' ?>><?= e(tr($label)) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <p id="profile-gender-help" class="mt-2 text-xs leading-5 text-stone-600 dark:text-stone-400">
                                    <?= e(tr('Pilihan ini juga digunakan oleh putuAI untuk menyesuaikan gaya Bestie dan Sweet.')) ?>
                                </p>
                            </div>

                            <?php if ($profilOk !== ''): ?>
                                <p role="status" class="text-sm text-[#166534] dark:text-lime-200"><?= e(tr($profilOk)) ?></p>
                            <?php endif; ?>

                            <?php if ($profilError !== ''): ?>
                                <p role="alert" class="text-sm text-[#B91C1C] dark:text-red-300"><?= e(tr($profilError)) ?></p>
                            <?php endif; ?>

                            <div class="flex flex-wrap justify-end gap-3 border-t border-[#D6D3D1] pt-5 dark:border-stone-800">
                                <button id="profile-save" type="submit" class="<?= e($settingButton) ?> w-full rounded-3xl">
                                    <?= icon('check', 'size-4') ?> <?= e(tr('Simpan perubahan')) ?>
                                </button>
                            </div>
                        </form>
                    </div>
                </section>

                <?php require __DIR__ . '/../components/class-plan.php'; ?>
            </div>

            <?php elseif ($panel === 'notifikasi'): ?>
            <section aria-labelledby="telegram-title" class="<?= e($settingPanel) ?> mt-5 p-5 sm:p-6">
                <h2 id="telegram-title" class="text-base font-semibold"><?= e(tr('Notifikasi')) ?></h2>
                <p class="mt-2 text-sm leading-6 text-[#57534E] dark:text-stone-400">
                    <?= e(tr('Pengingat pribadi untuk tugas yang belum selesai dan kabar dari kelasmu.')) ?>
                </p>

                <?php if ($telegramOk !== ''): ?>
                    <p role="status" class="mt-4 text-sm text-[#166534] dark:text-lime-200"><?= e(tr($telegramOk)) ?></p>
                <?php endif; ?>

                <?php if ($telegramError !== ''): ?>
                    <p role="alert" class="mt-4 text-sm text-[#B91C1C] dark:text-red-300"><?= e(tr($telegramError)) ?></p>
                <?php endif; ?>

                <?php if (!$user['plus_active']): ?>
                    <p class="mt-4 text-sm"><?= e(tr('Telegram tersedia dengan')) ?> <a class="underline" href="<?= e(settings_url('paket')) ?>">putu. Plus</a>.</p>
                <?php elseif (!$telegramReady): ?>
                    <p class="mt-4 text-sm text-[#57534E] dark:text-stone-400">
                        <?= e(tr('Bot Telegram belum diaktifkan oleh pengelola PUTU.')) ?>
                    </p>
                <?php endif; ?>

                <?php if ($telegram !== null): ?>
                    <p class="mt-4 text-sm font-semibold">
                        <?= $telegram['chat_id'] !== null ? tr('Telegram terhubung') : tr('Telegram belum terhubung') ?>
                    </p>

                    <?php if ($telegram['chat_id'] === null && $telegramReady && $user['plus_active']): ?>
                        <p id="telegram-connect-hint" class="mt-2 text-xs leading-6 text-[#57534E] dark:text-stone-400">
                            <?= e(tr('Buka bot, tekan Start, lalu kembali dan muat ulang halaman ini untuk melihat status koneksi. Tautan berlaku 10 menit.')) ?>
                        </p>
                        <form action="<?= e(url('pengaturan')) ?>" method="POST" target="_blank" rel="noopener noreferrer" class="mt-3">
                            <?= csrf_field() ?>
                            <button name="aksi" value="telegram_connect" class="<?= e($settingButton) ?>" aria-describedby="telegram-connect-hint">
                                <?= e(tr('Hubungkan Telegram')) ?> <?= icon('arrow', 'size-4') ?>
                            </button>
                        </form>
                    <?php endif; ?>

                    <form action="<?= e(url('pengaturan')) ?>" method="POST" class="mt-5 max-w-xl space-y-4">
                        <?= csrf_field() ?>
                        <input type="hidden" name="aksi" value="telegram_save">

                        <div>
                            <label for="reminder-hours" class="mb-2 block text-xs font-semibold">
                                <?= e(tr('Ingatkan berapa jam sebelum deadline?')) ?>
                            </label>
                            <input id="reminder-hours" name="reminder_hours" type="number"
                                   min="1" max="168" step="1" required
                                   value="<?= e((int) $telegram['reminder_hours']) ?>"
                                   aria-describedby="reminder-hours-hint" class="<?= e($settingField) ?>">
                            <p id="reminder-hours-hint" class="mt-2 text-xs leading-6 text-[#57534E] dark:text-stone-400">
                                <?= e(tr('1–168 jam, berlaku untuk semua tugasmu. Contoh: 24 untuk sehari sebelumnya. Pengingat sebelum deadline dikirim sekali per tugas dan bisa dijadwalkan ulang saat deadline berubah.')) ?>
                            </p>
                        </div>

                        <label class="flex min-h-11 items-center gap-3 text-sm">
                            <input name="reminders_enabled" type="checkbox" class="ios-switch" value="1"
                                   <?= $telegram['reminders_enabled'] ? 'checked' : '' ?>>
                            <?= e(tr('Ingatkan sebelum deadline serta H+1 dan H+3 jika tugas belum selesai')) ?>
                        </label>
                        <label class="flex min-h-11 items-center gap-3 text-sm">
                            <input name="news_enabled" type="checkbox" class="ios-switch" value="1"
                                   <?= $telegram['news_enabled'] ? 'checked' : '' ?>>
                            <?= e(tr('Kirim pengumuman kelas dan tugas baru ke kanal yang terhubung')) ?>
                        </label>
                        <button type="submit" class="<?= e($settingButton) ?> disabled:opacity-50" <?= !$user['class_active'] ? 'disabled' : '' ?>><?= e(tr('Simpan notifikasi')) ?></button>
                    </form>

                    <?php if ($telegram['chat_id'] !== null): ?>
                        <form action="<?= e(url('pengaturan')) ?>" method="POST" class="mt-5 border-t border-[#D6D3D1] pt-5 dark:border-stone-800">
                            <?= csrf_field() ?>
                            <button name="aksi" value="telegram_test"
                                    class="<?= e($settingSecondary) ?> disabled:cursor-not-allowed disabled:opacity-50"
                                    aria-describedby="telegram-test-hint" <?= !$telegramReady || !$user['plus_active'] ? 'disabled' : '' ?>>
                                <?= icon('bell', 'size-4') ?><?= e(tr('Tes notifikasi')) ?>
                            </button>
                            <p id="telegram-test-hint" class="mt-2 text-xs leading-6 text-[#57534E] dark:text-stone-400">
                                <?= e(tr('Kirim satu pesan percobaan ke Telegram kamu. Jeda 30 detik antartes.')) ?>
                            </p>
                        </form>
                        <form action="<?= e(url('pengaturan')) ?>" method="POST" class="mt-4">
                            <?= csrf_field() ?>
                            <button name="aksi" value="telegram_disconnect" class="<?= e($settingSecondary) ?>">
                                <?= e(tr('Putuskan koneksi Telegram')) ?>
                            </button>
                        </form>
                    <?php endif; ?>

                    <?php require __DIR__ . '/../components/notification-channels.php'; ?>
                <?php endif; ?>
            </section>

        <?php elseif ($panel === 'umum' || $panel === 'index'): ?>
            <?php if ($panel === 'index'): ?><h2 class="mb-4 text-xl font-semibold"><?= e(tr('Umum')) ?></h2><?php endif; ?>
            <div class="settings-group preferences">
                <form method="post" class="settings-row">
                    <?= csrf_field() ?><input type="hidden" name="aksi" value="bahasa">
                    <label for="app-lang"><?= e(tr('Bahasa aplikasi')) ?></label>
                    <select id="app-lang" name="language"><option value="id" <?= app_lang()==='id'?'selected':'' ?>>Indonesia</option><option value="en" <?= app_lang()==='en'?'selected':'' ?>>English</option></select>
                    <button class="settings-save"><?= e(tr('Simpan')) ?></button>
                </form>
                <?php if ($languageError): ?><p role="alert"><?= e(tr($languageError)) ?></p><?php endif; ?>
                <label class="settings-row"><?= e(tr('Tampilan')) ?>
                    <select data-theme-choice><?php foreach (['system'=>'Ikuti sistem','dark'=>'Gelap','light'=>'Terang'] as $value=>$label): ?>
                        <option value="<?= $value ?>"><?= e(tr($label)) ?></option><?php endforeach; ?></select>
                </label>
            </div>
        <?php elseif ($panel === 'usage'): ?>
            <section class="<?= e($settingPanel) ?> p-5">
                <h2 class="font-semibold"><?= e(tr('Kredit AI kelas')) ?></h2>
                <p><?= e(tr('Kredit dipakai bersama seluruh anggota kelas.')) ?></p>
                <?php require __DIR__ . '/../components/ai-usage.php'; ?>
                <?php if ($packageError): ?><p role="alert"><?= e(tr($packageError)) ?></p><?php endif; ?>
            </section>
        <?php elseif ($panel === 'pai' && $paiPreferences !== null): ?>
            <?php require __DIR__ . '/../components/pai-preferences.php'; ?>
        <?php elseif ($panel === 'paket'): ?>
            <?php require __DIR__ . '/../components/class-plan.php'; ?>
            <?php require __DIR__ . '/../components/putu-plus.php'; ?>
        <?php else: ?>
            <p><?= e(tr('Personalisasi tersedia dengan putu. Plus.')) ?></p>
            <?php settings_row(settings_plan_link($user)); ?>
        <?php endif; ?>
        </main>
        </div>
    </div>
    <?php if (in_array($panel, ['akun','paket'], true)) keluar_kelas_dialog($user, $profile['kelas']); ?>
    <?php require_once __DIR__ . '/../components/logout-confirm.php'; require_once __DIR__ . '/../components/bug-report.php'; ?>
</body>
</html>
