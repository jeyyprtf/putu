<?php
$page = 'register';
$title = 'Daftar';
require_once __DIR__ . '/../bootstrap.php';

require_guest();

$error = '';
$old = ['nama' => '', 'email' => ''];
$agreed = true;

if (is_post()) {
    $agreed = post_str('persetujuan') === '1';
    $old['nama'] = post_str('nama');
    $old['email'] = strtolower(post_str('email'));
    // Password sengaja tidak di-trim: spasi di tepi boleh jadi bagian password.
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

    $namaLen = text_length($old['nama']);

    if (!csrf_verify()) {
        $error = 'Sesi form kedaluwarsa. Muat ulang halaman lalu coba lagi.';
    } elseif (!$agreed) {
        $error = 'Setujui Ketentuan Layanan dan Kebijakan Privasi untuk membuat akun.';
    } elseif ($namaLen === null || $namaLen < 2 || $namaLen > 100) {
        $error = 'Nama lengkap harus 2–100 karakter.';
    } elseif (strlen($old['email']) > 254 || !filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $error = 'Format email tidak valid.';
    } elseif (strlen($password) < 8) {
        $error = 'Password minimal 8 karakter.';
    } elseif (strlen($password) > 72) {
        // Batas bcrypt: lebih dari 72 byte akan terpotong diam-diam.
        $error = 'Password maksimal 72 karakter.';
    } else {
        try {
            $result = supabase_auth_register(
                $old['nama'],
                $old['email'],
                $password
            );

            if ($result['success']) {
                $_SESSION['email_verifikasi_pendaftaran'] = $old['email'];
                redirect(url('cek-email'));
            } elseif ($result['duplicate']) {
                $error = 'Email sudah terdaftar. Silakan login untuk masuk ke halaman user.';
            } elseif ($result['status'] === 429) {
                $error = 'Terlalu banyak permintaan. Coba lagi nanti.';
            } else {
                $error = 'Pendaftaran belum berhasil. Periksa email dan coba lagi.';
            }
        } catch (Throwable $e) {
            error_log('[register] ' . $e->getMessage());
            $error = 'Terjadi kesalahan di server. Coba lagi nanti.';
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
    $registerField = 'w-full min-h-12 rounded-2xl border border-[#D6D3D1] bg-white px-4 py-3 text-sm placeholder:text-[#57534E]'
        . ' focus:border-[#4F8A00] focus:ring-2 focus:ring-[#4F8A00]/25'
        . ' dark:border-stone-700 dark:bg-stone-900 dark:placeholder:text-stone-400 dark:focus:border-lime-300 dark:focus:ring-lime-300/25';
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
                    <?= e(tr('Mulai perjalananmu.')) ?>
                </h1>
                <p class="mt-3 text-sm leading-7 text-[#57534E] dark:text-stone-400">
                    <?= e(tr('Satu ruang untuk hari kuliah yang lebih teratur. Mulai dari sini.')) ?>
                </p>
                <form action="<?= e(url('register')) ?>" method="POST" class="mt-8 space-y-5">
                    <?= csrf_field() ?>
                    <div>
                        <label for="nama" class="mb-2 block text-xs font-semibold"><?= e(tr('Nama lengkap')) ?></label>
                        <input id="nama" name="nama" type="text" autocomplete="name" required maxlength="100"
                            placeholder="<?= e(tr('Siapa nama kamu?')) ?>" value="<?= e($old['nama']) ?>" class="<?= e($registerField) ?>">
                    </div>
                    <div>
                        <label for="email" class="mb-2 block text-xs font-semibold">Email</label>
                        <input id="email" name="email" type="email" autocomplete="email" required maxlength="254"
                            placeholder="nama@email.com" value="<?= e($old['email']) ?>" class="<?= e($registerField) ?>">
                    </div>
                    <div>
                        <label for="password" class="mb-2 block text-xs font-semibold">Password</label>
                        <div class="relative">
                            <input id="password" name="password" type="password" autocomplete="new-password"
                                minlength="8" maxlength="72" aria-describedby="password-help" required
                                placeholder="<?= e(tr('Minimal 8 karakter')) ?>" class="<?= e($registerField) ?> pr-14!">
                            <button type="button" data-password-toggle aria-label="<?= e(tr('Tampilkan password')) ?>" aria-controls="password"
                                aria-pressed="false" class="absolute top-0 right-1 flex size-12 items-center justify-center rounded-xl text-[#57534E] hover:text-[#365314] dark:text-stone-400 dark:hover:text-lime-200">
                                <?= icon('eye', 'size-4') ?>
                            </button>
                        </div>
                        <p id="password-help" class="mt-2 text-xs text-[#57534E] dark:text-stone-400">
                            <?= e(tr('Gunakan minimal 8 karakter.')) ?>
                        </p>
                    </div>
                    <div class="flex items-start gap-2.5 text-xs leading-5 text-[#57534E] dark:text-stone-400">
                        <input id="persetujuan" name="persetujuan" type="checkbox" value="1" required <?= $agreed ? 'checked' : '' ?>
                            aria-labelledby="persetujuan-label" class="mt-0.5 size-4 shrink-0 cursor-pointer accent-lime-600 dark:accent-lime-400">
                        <span id="persetujuan-label" class="text-balance">
                            <label for="persetujuan" class="cursor-pointer"><?= e(tr('Saya menyetujui')) ?></label>
                            <a href="<?= e(url('', ['page' => 'bantuan', 'topik' => 'ketentuan'])) ?>" target="_blank" rel="noopener"
                                class="font-semibold text-[#365314] underline underline-offset-2 hover:text-[#1E240E] dark:text-lime-300 dark:hover:text-lime-200"><?= e(tr('Ketentuan Layanan')) ?></a>
                            <?= e(tr('dan')) ?>
                            <a href="<?= e(url('', ['page' => 'bantuan', 'topik' => 'privasi'])) ?>" target="_blank" rel="noopener"
                                class="font-semibold text-[#365314] underline underline-offset-2 hover:text-[#1E240E] dark:text-lime-300 dark:hover:text-lime-200"><?= e(tr('Kebijakan Privasi')) ?></a>.
                        </span>
                    </div>
                    <button type="submit" class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-2xl bg-[#7CCF00] px-5 py-3 text-sm font-bold text-[#1E240E] transition-colors hover:bg-[#BBF451] dark:bg-lime-500 dark:text-lime-950 dark:hover:bg-lime-300">
                        <?= e(tr('Buat akun PUTU')) ?> <?= icon('arrow', 'size-4') ?>
                    </button>
                    <p id="auth-feedback" role="alert" aria-live="polite" class="text-xs leading-6 text-[#B91C1C] dark:text-red-300" <?= $error === '' ? 'hidden' : '' ?>>
                        <?= e(tr($error)) ?>
                    </p>
                </form>
                <p class="mt-6 text-center text-xs leading-6 text-[#57534E] dark:text-stone-400">
                    <?= e(tr('Sudah punya akun?')) ?>
                    <a href="<?= e(url('login')) ?>" class="font-semibold text-[#365314] hover:text-[#1E240E] dark:text-lime-300 dark:hover:text-lime-200">
                        <?= e(tr('Masuk sekarang')) ?>
                    </a>
                </p>
            </main>
            <footer class="text-center text-[10px] leading-5 text-[#57534E] dark:text-stone-500">
                © <?= date('Y') ?> PUTU. Make room for what matters.
            </footer>
        </div>
    </div>
</body>
</html>
