<?php
/**
 * Halaman instruksi dan kirim ulang verifikasi email.
 *
 * - Tidak membutuhkan login.
 * - Menggunakan Supabase Auth.
 * - Cooldown 60 detik per email dalam session PHP.
 * - Tidak mengubah database PUTU.
 */

$page = 'cek-email';
$title = 'Periksa Email';

require_once __DIR__ . '/../bootstrap.php';

if ($currentUser !== null) {
    redirect(home_url_for($currentUser));
}

session_boot();

$error = '';
$success = '';
$emailPendaftaran = $_SESSION['email_verifikasi_pendaftaran'] ?? '';
$email = $emailPendaftaran;
$cooldown = 60;

// Simpan waktu permintaan terakhir per email.
$_SESSION['email_resend_at'] ??= [];

if (!is_array($_SESSION['email_resend_at'])) {
    $_SESSION['email_resend_at'] = [];
}

// --------------------------------------------------
// Proses kirim ulang email verifikasi.
// --------------------------------------------------
if (is_post()) {
    $email = strtolower(post_str('email'));

    if (!csrf_verify()) {
        $error = 'Sesi keamanan tidak valid. '
            . 'Muat ulang halaman lalu coba lagi.';

    } elseif (
        strlen($email) > 254 ||
        !filter_var($email, FILTER_VALIDATE_EMAIL)
    ) {
        $error = 'Masukkan alamat email yang valid.';

    } else {
        $key = hash('sha256', $email);
        $now = time();

        $lastSent = (int) (
            $_SESSION['email_resend_at'][$key] ?? 0
        );

        $remaining = max(
            0,
            $cooldown - ($now - $lastSent)
        );

        if ($remaining > 0) {
            $error = sprintf(tr('Tunggu %d detik sebelum mengirim ulang.'), $remaining);

        } else {
            try {
                $endpoint = 'resend?redirect_to='
                    . rawurlencode(supabase_auth_email_verification_url());

                // Menggunakan helper yang sudah tersedia.
                $result = supabase_auth_request(
                    $endpoint,
                    [
                        'type' => 'signup',
                        'email' => $email,
                    ]
                );

                $status = (int) (
                    $result['status'] ?? 0
                );

                if ($status >= 200 && $status < 300) {

                    $_SESSION['email_resend_at'][$key] = time();

                    $success = 'Permintaan berhasil diproses. '
                        . 'Jika email terdaftar dan belum '
                        . 'diverifikasi, pesan konfirmasi '
                        . 'akan dikirim. Periksa Inbox dan Spam.';

                } elseif ($status === 429) {

                    $error = 'Terlalu banyak permintaan. '
                        . 'Tunggu beberapa saat sebelum '
                        . 'mencoba kembali.';

                } else {

                    error_log(
                        '[cek-email][resend] HTTP ' . $status
                    );

                    $error = 'Permintaan belum berhasil diproses. '
                        . 'Periksa alamat email atau coba lagi nanti.';
                }

            } catch (Throwable $e) {

                error_log(
                    '[cek-email][resend] '
                    . $e->getMessage()
                );

                $error = 'Layanan verifikasi sedang '
                    . 'mengalami gangguan. Coba lagi nanti.';
            }
        }
    }
}

// Waktu cooldown yang tersisa untuk email di form.
$remaining = 0;

$emailValid = strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
$tampilkanGmail = $emailValid && str_ends_with(strtolower($email), '@gmail.com');

if ($emailValid) {
    $key = hash('sha256', $email);

    $lastSent = (int) (
        $_SESSION['email_resend_at'][$key] ?? 0
    );

    $remaining = max(
        0,
        $cooldown - (time() - $lastSent)
    );
}

?>
<!DOCTYPE html>
<html lang="<?= app_lang() ?>">
<head>
    <?php require __DIR__ . '/../components/head.php'; ?>
</head>
<body class="flex min-h-dvh flex-col bg-[#F5F5F4] font-sans text-[#1C1917] antialiased [color-scheme:light] dark:bg-stone-950 dark:text-stone-100 dark:[color-scheme:dark]">
    <main class="flex flex-1 items-center justify-center px-5 py-6 sm:px-6">
        <div class="w-full max-w-md">
            <div class="mb-6 flex items-center justify-between gap-3">
                <a href="<?= e(url('login')) ?>" class="inline-flex min-h-11 items-center gap-2 text-sm text-[#57534E] transition hover:text-[#365314] dark:text-stone-400 dark:hover:text-stone-100">
                    <?= icon('back', 'size-5') ?><?= e(tr('Kembali ke masuk')) ?>
                </a>
                <?php require __DIR__ . '/../components/theme-toggle.php'; ?>
            </div>
            <p class="text-xs font-bold uppercase tracking-[.18em] text-[#365314] dark:text-lime-400">
                PUTU / Academic Workspace
            </p>
            <h1 class="mt-3 text-3xl font-semibold tracking-tight sm:text-4xl">
                <?= e(tr('Cek email kamu.')) ?>
            </h1>

            <?php if ($emailValid): ?>
                <p class="mt-4 text-sm leading-6 text-[#57534E] sm:text-base dark:text-stone-400">
                    <?= e(tr('Periksa kotak masuk email berikut untuk menemukan tautan verifikasi akun PUTU:')) ?>
                </p>
                <p class="mt-3 break-all text-base font-semibold"><?= e($email) ?></p>
            <?php else: ?>
                <p class="mt-4 text-sm leading-6 text-[#57534E] sm:text-base dark:text-stone-400">
                    <?= e(tr('Alamat email belum tersedia. Kembali ke halaman masuk untuk meminta ulang email verifikasi.')) ?>
                </p>
            <?php endif; ?>

            <form method="POST" action="<?= e(url('cek-email')) ?>" id="resend-form" class="mt-6">
                <?= csrf_field() ?>
                <input type="hidden" id="email" name="email" value="<?= e($email) ?>">

                <div class="grid gap-3">
                    <div id="gmail-shortcut"<?= $tampilkanGmail ? '' : ' hidden' ?>>
                        <a href="https://mail.google.com/" target="_blank" rel="noopener noreferrer"
                            class="flex min-h-12 items-center justify-center gap-3 rounded-full bg-[#7CCF00] px-5 text-sm font-semibold text-[#1E240E] transition hover:bg-[#BBF451] sm:min-h-14 sm:text-base dark:bg-[#84CC00] dark:text-stone-950 dark:hover:bg-lime-400">
                            <?= icon('gmail', 'size-5 shrink-0') ?><?= e(tr('Buka Gmail')) ?>
                        </a>
                    </div>
                    <button type="submit" id="resend-button"
                        data-remaining="<?= (int) $remaining ?>"
                        data-email-valid="<?= $emailValid ? '1' : '0' ?>"
                        class="min-h-12 rounded-full border border-[#D6D3D1] bg-white px-5 text-sm font-semibold transition enabled:hover:border-[#4F8A00] enabled:hover:bg-[#ECFCCB] disabled:cursor-not-allowed disabled:opacity-50 sm:min-h-14 sm:text-base dark:border-stone-800 dark:bg-transparent dark:enabled:hover:border-stone-600 dark:enabled:hover:bg-stone-900"
                        <?= !$emailValid ? 'disabled' : '' ?>>
                        <?= e(tr('Kirim ulang email verifikasi')) ?>
                    </button>
                </div>

                <p id="cooldown-message" class="sr-only" aria-live="polite">
                    <?= e(tr('Kamu dapat meminta email ulang dengan jeda minimal 60 detik.')) ?>
                </p>
                <?php if ($success !== ''): ?>
                    <p role="status" class="mt-4 rounded-xl border border-[#4F8A00]/30 bg-[#ECFCCB] px-4 py-3 text-sm leading-6 text-[#166534] dark:border-lime-500/30 dark:bg-lime-500/10 dark:text-lime-300">
                        <?= e(tr($success)) ?>
                    </p>
                <?php endif; ?>
                <?php if ($error !== ''): ?>
                    <p role="alert" class="mt-4 rounded-xl border border-[#B91C1C]/25 bg-white px-4 py-3 text-sm leading-6 text-[#B91C1C] dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300">
                        <?= e(tr($error)) ?>
                    </p>
                <?php endif; ?>
            </form>

            <p class="mt-6 flex items-start gap-3 text-sm leading-6 text-[#57534E] dark:text-stone-400">
                <?= icon('info', 'mt-0.5 size-5 shrink-0 text-[#57534E] dark:text-stone-300') ?>
                <span>
                    <?= e(tr('Belum menemukan emailnya? Periksa juga folder')) ?> <strong class="font-semibold text-[#1C1917] dark:text-stone-300">Spam</strong> <?= e(tr('di kotak masukmu.')) ?>
                </span>
            </p>
        </div>
    </main>
    <footer class="px-5 pb-3 text-center text-xs leading-5 text-[#57534E] [@media(min-height:900px)]:pb-7 dark:text-stone-400">
        © <?= date('Y') ?> PUTU. Make room for what matters.
    </footer>

    <script>
    (() => {
        const form = document.getElementById('resend-form');
        const button = document.getElementById('resend-button');
        const message = document.getElementById('cooldown-message');
        const emailValid = button.dataset.emailValid === '1';

        let remaining = Number(button.dataset.remaining || 0);

        function updateButton() {
            if (!emailValid) {
                button.disabled = true;
                button.textContent = putuText('Kirim ulang email verifikasi', "Resend verification email");
                return;
            }

            if (remaining > 0) {
                button.disabled = true;
                button.textContent = putuText(`Kirim ulang dalam ${remaining} detik`, `Resend in ${remaining} seconds`);
                message.textContent = putuText('Silakan tunggu sebelum meminta email ulang.', "Please wait before requesting another email.");
            } else {
                button.disabled = false;
                button.textContent = putuText('Kirim ulang email verifikasi', "Resend verification email");
                message.textContent = putuText('Kamu dapat meminta email ulang dengan jeda minimal 60 detik.', "Wait at least 60 seconds before requesting another email.");
            }
        }

        updateButton();

        if (remaining > 0) {
            const timer = setInterval(() => {
                remaining = Math.max(0, remaining - 1);
                updateButton();

                if (remaining === 0) {
                    clearInterval(timer);
                }
            }, 1000);
        }

        form.addEventListener('submit', (event) => {
            if (!emailValid || remaining > 0) {
                event.preventDefault();
                return;
            }

            button.disabled = true;
            button.textContent = putuText('Memproses permintaan...', "Processing request...");
        });
    })();
    </script>

</body>
</html>
