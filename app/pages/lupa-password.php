<?php
$page = 'lupa-password';
$title = 'Lupa Password';
require_once __DIR__ . '/../bootstrap.php';

header('Cache-Control: no-store');
session_boot();

$email = '';
$error = '';
$requestedEmail = $_SESSION['password_reset_requested'] ?? null;
unset($_SESSION['password_reset_requested']);

$sent = !empty($requestedEmail);
$canResend = is_string($requestedEmail)
    && filter_var($requestedEmail, FILTER_VALIDATE_EMAIL) !== false;
$showGmail = $canResend && str_ends_with(strtolower($requestedEmail), '@gmail.com');

if (is_post()) {
    $email = strtolower(post_str('email'));

    if (!csrf_verify()) {
        $error = 'Sesi form kedaluwarsa. Muat ulang halaman lalu coba lagi.';
    } elseif (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Masukkan alamat email yang valid.';
    } else {
        try {
            $result = supabase_auth_send_password_reset($email);
            if ($result['status'] >= 500) {
                error_log('[password-reset][recover] HTTP ' . $result['status']);
            }
        } catch (Throwable $e) {
            error_log('[password-reset][recover] Permintaan ke Supabase gagal.');
        }

        // Respons seragam untuk menjaga privasi status akun.
        $_SESSION['password_reset_requested'] = $email;
        header('Location: ' . url('lupa-password'), true, 303);
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="<?= app_lang() ?>">
<head>
    <?php require __DIR__ . '/../components/head.php'; ?>
</head>
<body class="min-h-dvh bg-[#F5F5F4] font-sans text-[#1C1917] antialiased [color-scheme:light] dark:bg-stone-950 dark:text-stone-100 dark:[color-scheme:dark]">
    <main class="mx-auto flex min-h-dvh w-full max-w-lg items-center px-4 py-6 sm:px-8">
        <section class="w-full rounded-2xl border border-[#D6D3D1] bg-white p-5 sm:p-8 dark:border-stone-800 dark:bg-stone-950">
            <div class="flex items-center justify-between gap-3">
                <a href="<?= e(url('login')) ?>" class="inline-flex min-h-11 items-center gap-2 text-sm text-[#57534E] hover:text-[#365314] dark:text-stone-400 dark:hover:text-lime-200">
                    <?= icon('back', 'size-4') ?> <?= e(tr('Kembali ke login')) ?>
                </a>
                <?php require __DIR__ . '/../components/theme-toggle.php'; ?>
            </div>

            <h1 class="mt-5 text-3xl font-semibold tracking-tight sm:text-4xl">
                <?= e(tr('Lupa password?')) ?>
            </h1>

            <?php if ($sent): ?>
                <div role="status" class="mt-4 flex items-center gap-4 rounded-2xl border border-[#D6D3D1] p-4 dark:border-stone-800">
                    <span class="grid size-12 shrink-0 place-items-center rounded-2xl bg-[#ECFCCB] text-[#365314] sm:size-14 dark:bg-lime-400/15 dark:text-stone-300">
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="3" y="5" width="18" height="14" rx="2"/>
                            <path d="m3 7 9 6 9-6"/>
                        </svg>
                    </span>
                    <div>
                        <p class="text-xs font-bold uppercase tracking-widest text-[#365314] dark:text-lime-400">
                            <?= e(tr('Permintaan diterima')) ?>
                        </p>
                        <p class="mt-1 text-sm text-[#57534E] dark:text-stone-400">
                            <?= $showGmail ? tr('Periksa kotak masuk Gmail kamu') : tr('Periksa kotak masuk email kamu') ?>
                        </p>
                    </div>
                </div>

                <div class="mt-6 grid gap-2 <?= $showGmail ? 'min-[420px]:grid-cols-2' : '' ?>">
                    <?php if ($showGmail): ?>
                        <a href="https://mail.google.com/" target="_blank" rel="noopener noreferrer"
                           class="flex min-h-11 items-center justify-center gap-2 rounded-full bg-[#7CCF00] px-4 text-sm font-semibold text-[#1E240E] hover:bg-[#BBF451] dark:bg-lime-400 dark:text-stone-950 dark:hover:bg-lime-300">
                            <?= e(tr('Buka Gmail')) ?> <?= icon('arrow', 'size-4') ?>
                        </a>
                    <?php endif; ?>

                    <?php if ($canResend): ?>
                        <form action="<?= e(url('lupa-password')) ?>" method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="email" value="<?= e($requestedEmail) ?>">
                            <button type="submit" class="min-h-11 w-full rounded-full border border-[#D6D3D1] bg-[#ECFCCB] px-4 text-sm font-semibold text-[#365314] hover:bg-[#D9F99D] dark:border-stone-800 dark:bg-lime-400/10 dark:text-stone-100 dark:hover:bg-lime-400/20">
                                <?= e(tr('Kirim ulang')) ?>
                            </button>
                        </form>
                    <?php else: ?>
                        <a href="<?= e(url('lupa-password')) ?>" class="flex min-h-11 items-center justify-center rounded-full border border-[#D6D3D1] bg-[#ECFCCB] px-4 text-sm font-semibold text-[#365314] hover:bg-[#D9F99D] dark:border-stone-800 dark:bg-lime-400/10 dark:text-stone-100 dark:hover:bg-lime-400/20">
                            <?= e(tr('Minta tautan baru')) ?>
                        </a>
                    <?php endif; ?>
                </div>

                <p class="mt-4 flex items-start gap-3 text-sm leading-6 text-[#57534E] dark:text-stone-400">
                    <?= icon('info', 'mt-0.5 size-5 shrink-0 text-[#57534E] dark:text-stone-300') ?>
                    <span><?= e(tr('Belum menemukan emailnya? Periksa folder')) ?> <strong class="font-semibold text-[#1C1917] dark:text-stone-300">Spam</strong>.</span>
                </p>
            <?php else: ?>
                <p class="mt-3 text-sm leading-6 text-[#57534E] dark:text-stone-400">
                    <?= e(tr('Masukkan email yang kamu gunakan untuk masuk ke PUTU.')) ?>
                </p>

                <form action="<?= e(url('lupa-password')) ?>" method="post" class="mt-5 space-y-4">
                    <?= csrf_field() ?>
                    <div>
                        <label for="email" class="mb-2 block text-xs font-semibold">Email</label>
                        <input id="email" name="email" type="email" autocomplete="email"
                               value="<?= e($email) ?>" maxlength="254" required
                               class="min-h-12 w-full rounded-2xl border border-[#D6D3D1] bg-white px-4 py-3 text-sm focus:border-[#4F8A00] focus:ring-2 focus:ring-[#4F8A00]/25 dark:border-stone-700 dark:bg-stone-900 dark:focus:border-lime-300 dark:focus:ring-lime-300/25">
                    </div>

                    <?php if ($error !== ''): ?>
                        <p role="alert" class="text-sm text-[#B91C1C] dark:text-red-300"><?= e(tr($error)) ?></p>
                    <?php endif; ?>

                    <button type="submit" class="min-h-11 w-full rounded-full bg-[#7CCF00] px-4 text-sm font-semibold text-[#1E240E] hover:bg-[#BBF451] dark:bg-lime-400 dark:text-stone-950 dark:hover:bg-lime-300">
                        <?= e(tr('Kirim tautan reset')) ?>
                    </button>
                </form>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>