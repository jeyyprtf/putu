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
<html lang="id">
<head>
    <?php require __DIR__ . '/../components/head.php'; ?>
</head>
<body class="min-h-dvh bg-stone-950 font-sans text-stone-100 antialiased">
    <main class="mx-auto flex min-h-dvh w-full max-w-lg items-center px-4 py-6 sm:px-8">
        <section class="w-full rounded-2xl border border-stone-800 p-5 sm:p-8">
            <a href="<?= e(url('login')) ?>"
               class="inline-flex min-h-11 items-center gap-2 text-sm text-stone-400 hover:text-lime-200">
                <?= icon('back', 'size-4') ?> Kembali ke login
            </a>

            <h1 class="mt-5 text-3xl font-semibold tracking-tight sm:text-4xl">
                Lupa password?
            </h1>

            <?php if ($sent): ?>
                <div class="mt-4 flex items-center gap-4 rounded-2xl border border-stone-800 p-4" role="status">
                    <span class="grid size-12 shrink-0 place-items-center rounded-2xl bg-lime-400/15 text-stone-300 sm:size-14">
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                             stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="3" y="5" width="18" height="14" rx="2"/>
                            <path d="m3 7 9 6 9-6"/>
                        </svg>
                    </span>
                    <div>
                        <p class="text-xs font-bold uppercase tracking-widest text-lime-400">Permintaan diterima</p>
                        <p class="mt-1 text-sm text-stone-400">
                            <?= $showGmail ? 'Periksa kotak masuk Gmail kamu' : 'Periksa kotak masuk email kamu' ?>
                        </p>
                    </div>
                </div>

                <div class="mt-6 grid gap-2 <?= $showGmail ? 'min-[420px]:grid-cols-2' : '' ?>">
                    <?php if ($showGmail): ?>
                        <a href="https://mail.google.com/" target="_blank" rel="noopener noreferrer"
                           class="flex min-h-11 items-center justify-center gap-2 rounded-full bg-lime-400 px-4 text-sm font-semibold text-stone-950 hover:bg-lime-300">
                            Buka Gmail <?= icon('arrow', 'size-4') ?>
                        </a>
                    <?php endif; ?>

                    <?php if ($canResend): ?>
                        <form action="<?= e(url('lupa-password')) ?>" method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="email" value="<?= e($requestedEmail) ?>">
                            <button type="submit"
                                    class="min-h-11 w-full rounded-full border border-stone-800 bg-lime-400/10 px-4 text-sm font-semibold hover:bg-lime-400/20">
                                Kirim ulang
                            </button>
                        </form>
                    <?php else: ?>
                        <a href="<?= e(url('lupa-password')) ?>"
                           class="flex min-h-11 items-center justify-center rounded-full border border-stone-800 bg-lime-400/10 px-4 text-sm font-semibold hover:bg-lime-400/20">
                            Minta tautan baru
                        </a>
                    <?php endif; ?>
                </div>

                <p class="mt-4 flex items-start gap-3 text-sm leading-6 text-stone-400">
                    <?= icon('info', 'mt-0.5 size-5 shrink-0 text-stone-300') ?>
                    <span>Belum menemukan emailnya? Periksa folder <strong class="font-semibold text-stone-300">Spam</strong>.</span>
                </p>
            <?php else: ?>
                <p class="mt-3 text-sm leading-6 text-stone-400">
                    Masukkan email yang kamu gunakan untuk masuk ke PUTU.
                </p>

                <form action="<?= e(url('lupa-password')) ?>" method="post" class="mt-5 space-y-4">
                    <?= csrf_field() ?>
                    <div>
                        <label for="email" class="mb-2 block text-xs font-semibold">Email</label>
                        <input id="email" name="email" type="email" autocomplete="email"
                               value="<?= e($email) ?>" maxlength="254" required class="field">
                    </div>

                    <?php if ($error !== ''): ?>
                        <p role="alert" class="text-sm text-red-300"><?= e($error) ?></p>
                    <?php endif; ?>

                    <button type="submit"
                            class="min-h-11 w-full rounded-full bg-lime-400 px-4 text-sm font-semibold text-stone-950 hover:bg-lime-300">
                        Kirim tautan reset
                    </button>
                </form>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>