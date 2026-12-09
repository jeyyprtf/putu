<?php
$page = 'login';
$title = 'Masuk';
require_once __DIR__ . '/../bootstrap.php';

require_guest();

$error = '';
$oldEmail = '';


if (is_post()) {
    $oldEmail = strtolower(post_str('email'));

    $password = is_string($_POST['password'] ?? null)
        ? $_POST['password']
        : '';

    if (!csrf_verify()) {
        $error = 'Sesi form kedaluwarsa. Muat ulang halaman.';

    } elseif (
        $oldEmail === '' ||
        !filter_var($oldEmail, FILTER_VALIDATE_EMAIL) ||
        strlen($oldEmail) > 254 ||
        $password === '' ||
        strlen($password) > 72
    ) {
        $error = 'Email atau password salah.';

    } else {
        try {
            // 1. Prioritas: Login dengan Supabase Auth.
            $result = supabase_auth_login(
                $oldEmail,
                $password
            );

            if ($result['success']) {
                // 2. Buat atau temukan profil lokal.
                $idUser = supabase_auth_sync_profile(
                    $result['user']
                );

                // 3. Buat session PHP PUTU.
                login_user($idUser);

                // 4. Masuk ke gabung kelas/dashboard.
                redirect(
                    home_url_for(current_user())
                );
            }

            $code = $result['error_code'];

            if ($code === 'email_not_confirmed') {
                $error = 'Email belum diverifikasi. '
                    . 'Silakan buka email konfirmasi terlebih dahulu.';

            } elseif ($result['status'] === 429) {
                $error = 'Terlalu banyak percobaan login. '
                    . 'Coba lagi nanti.';

            } elseif (
                $code === 'invalid_credentials'
                || $code === 'invalid_grant'
            ) {
                /*
                 * Kompatibilitas sementara:
                 * akun lama yang belum terhubung
                 * ke Supabase masih dapat login.
                 */
                $legacy = db_one(
                    'SELECT id_user, password_hash
                     FROM public.users
                     WHERE LOWER(email) = :email
                       AND auth_user_id IS NULL',
                    ['email' => $oldEmail]
                );

                $hash = $legacy['password_hash']
                    ?? '$2y$12$Gcju7U4ksTCdsqiYvEbEs./XcyNGxtZ.9bv8mdamFfCdp1F9VMnsO';

                if (
                    $legacy !== null
                    && password_verify($password, $hash)
                ) {
                    login_user((int) $legacy['id_user']);

                    redirect(
                        home_url_for(current_user())
                    );
                }

                $error = 'Email atau password salah.';

            } else {
                $error = 'Login belum berhasil. '
                    . 'Silakan coba lagi.';
            }

        } catch (Throwable $e) {
            if ($e->getMessage() === 'EMAIL_ALREADY_IN_USE') {
                $error = 'Email ini sudah memiliki profil PUTU '
                    . 'yang belum terhubung ke Supabase. '
                    . 'Silakan hubungi admin untuk migrasi akun.';

            } else {
                error_log('[login][supabase] ' . $e->getMessage());

                $error = 'Terjadi kesalahan di server. '
                    . 'Coba lagi nanti.';
            }
        }
    }
}

?>
<!DOCTYPE html>
<html lang="<?= app_lang() ?>">
<head>
    <?php require __DIR__ . '/../components/head.php'; ?>
</head>
<body class="min-h-dvh bg-[#F5F5F4] font-sans text-[#1C1917] antialiased [color-scheme:light] dark:bg-stone-950 dark:text-stone-100 dark:[color-scheme:dark]">
    <?php
    $loginField = 'w-full min-h-12 rounded-2xl border border-[#D6D3D1] bg-white px-4 py-3 text-sm placeholder:text-[#57534E]'
        . ' focus:border-[#4F8A00] focus:ring-2 focus:ring-[#4F8A00]/25'
        . ' dark:border-stone-700 dark:bg-stone-900 dark:placeholder:text-stone-400 dark:focus:border-lime-300 dark:focus:ring-lime-300/25';
    $loginLink = 'text-[#365314] hover:text-[#1E240E] dark:text-lime-300 dark:hover:text-lime-200';
    ?>
    <div class="grid min-h-dvh lg:grid-cols-2">
        <div class="contents text-stone-100 [color-scheme:dark]">
            <?php require __DIR__ . '/../components/auth-visual.php'; ?>
        </div>
        <div class="relative flex min-h-dvh flex-col px-6 py-6 sm:px-10 lg:px-12">
            <div class="flex items-center justify-between gap-3">
                <a href="<?= e(url()) ?>" class="flex min-h-11 items-center gap-2 text-xs text-[#57534E] hover:text-[#365314] dark:text-stone-400 dark:hover:text-lime-200">
                    <?= icon('back', 'size-4') ?><?= e(tr('Kembali ke beranda')) ?>
                </a>
                <div class="flex items-center gap-2">
                    <a href="<?= e(url()) ?>" class="text-2xl font-extrabold tracking-tighter lg:hidden" aria-label="<?= e(tr('PUTU beranda')) ?>">
                        putu<span class="text-[#7CCF00] dark:text-lime-500">.</span>
                    </a>
                    <?php require __DIR__ . '/../components/theme-toggle.php'; ?>
                </div>
            </div>
            <main class="mx-auto flex w-full max-w-sm flex-1 flex-col justify-center py-10 sm:py-14">
                <p class="text-[0.65rem] font-bold uppercase tracking-[0.2em] text-[#365314] dark:text-lime-300">
                    Putu / Academic workspace
                </p>
                <h1 class="mt-4 text-3xl font-semibold tracking-tighter sm:text-4xl">
                    <?= e(tr('Senang kamu kembali.')) ?>
                </h1>
                <p class="mt-3 text-sm leading-7 text-[#57534E] dark:text-stone-400">
                    <?= e(tr('Masuk dan lihat apa yang perlu kamu fokuskan hari ini.')) ?>
                </p>
                <form action="<?= e(url('login')) ?>" method="POST" class="mt-8 space-y-5">
                    <?= csrf_field() ?>
                    <div>
                        <label for="email" class="mb-2 block text-xs font-semibold">Email</label>
                        <input id="email" name="email" type="email" autocomplete="email" required maxlength="254"
                            placeholder="nama@email.com" value="<?= e($oldEmail) ?>" class="<?= e($loginField) ?>">
                    </div>
                    <div>
                        <label for="password" class="mb-2 block text-xs font-semibold">Password</label>
                        <div class="relative">
                            <input id="password" name="password" type="password" autocomplete="current-password" required maxlength="72"
                                placeholder="<?= e(tr('Masukkan password kamu')) ?>" class="<?= e($loginField) ?> pr-14!">
                            <button type="button" data-password-toggle aria-label="<?= e(tr('Tampilkan password')) ?>" aria-controls="password"
                                aria-pressed="false" class="absolute top-0 right-1 flex size-12 items-center justify-center rounded-xl text-[#57534E] hover:text-[#365314] dark:text-stone-400 dark:hover:text-lime-200">
                                <?= icon('eye', 'size-4') ?>
                            </button>
                        </div>
                    </div>
                    <div class="text-right">
                        <a href="<?= e(url('lupa-password')) ?>" class="inline-flex min-h-11 items-center text-xs <?= e($loginLink) ?>">
                            <?= e(tr('Lupa password?')) ?>
                        </a>
                    </div>
                    <button type="submit" class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-2xl bg-[#7CCF00] px-5 py-3 text-sm font-bold text-[#1E240E] transition-colors hover:bg-[#BBF451] dark:bg-lime-500 dark:text-lime-950 dark:hover:bg-lime-300">
                        <?= e(tr('Masuk ke PUTU')) ?> <?= icon('arrow', 'size-4') ?>
                    </button>
                    <p id="auth-feedback" role="alert" aria-live="polite" class="text-xs leading-6 text-[#B91C1C] dark:text-red-300" <?= $error === '' ? 'hidden' : '' ?>>
                        <?= e(tr($error)) ?>
                    </p>
                </form>
                <p class="mt-6 text-center text-xs leading-6 text-[#57534E] dark:text-stone-400">
                    <?= e(tr('Belum punya akun?')) ?>
                    <a href="<?= e(url('register')) ?>" class="font-semibold <?= e($loginLink) ?>"><?= e(tr('Daftar sekarang')) ?></a>
                </p>
            </main>
            <footer class="text-center text-[10px] leading-5 text-[#57534E] dark:text-stone-500">
                © <?= date('Y') ?> PUTU. Make room for what matters.
            </footer>
        </div>
    </div>
</body>
</html>
