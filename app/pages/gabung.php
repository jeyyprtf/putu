<?php
/**
 * Halaman Gabung / Buat Kelas.
 *
 * 1. Guard: wajib login, belum memiliki kelas
 * 2. Pilih mode: join / create
 * 3. Proses POST
 * 4. Render halaman
 *
 * Semua fungsi database tetap menggunakan app/kelas.php.
 */

$page = 'gabung';
$title = 'Gabung kelas';

require_once __DIR__ . '/../bootstrap.php';

// ------------------------------------------------ Guard

$user = require_login(false);

if ($user['id_kelas'] !== null) {
    redirect(url('dashboard'));
}

$idUser = (int) $user['id_user'];
$userName = $user['nama'] ?? 'Mahasiswa';

// ------------------------------------------------ Mode

// Default: Gabung kelas
$modeRaw = $_GET['mode'] ?? 'join';
$mode = is_string($modeRaw) && $modeRaw === 'create'
    ? 'create'
    : 'join';

// ------------------------------------------------ Form state

$notice = '';
$noticeIsError = false;

$className = '';
$classCode = '';

// ------------------------------------------------ Aksi POST

if (is_post()) {
    try {
        if (!csrf_verify()) {
            $notice = 'Sesi form kedaluwarsa. Muat ulang halaman lalu coba lagi.';
            $noticeIsError = true;

        } elseif ($mode === 'create') {

            $className = post_str('name');
            $len = text_length($className);

            if ($len === null || $len < 3 || $len > 100) {
                $notice = 'Nama kelas harus 3–100 karakter.';
                $noticeIsError = true;

            } elseif (kelas_buat($idUser, $className) === null) {
                $notice = 'Kamu sudah tergabung di sebuah kelas.';
                $noticeIsError = true;

            } else {
                redirect(url('dashboard'));
            }

        } else {

            $classCode = strtoupper(
                preg_replace('/[\s-]+/', '', post_str('code'))
            );

            $sekarang = time();
            $gagal = array_filter($_SESSION['gabung_gagal'][$idUser] ?? [],
                static fn(int $waktu): bool => $waktu > $sekarang - 300);

            if (count($gagal) >= 5) {
                $notice = 'Terlalu banyak percobaan. Coba lagi dalam 5 menit.';
                $noticeIsError = true;

            } elseif ($classCode === '' || strlen($classCode) > 16) {
                $notice = 'Kode kelas wajib diisi.';
                $noticeIsError = true;

            } elseif (!kelas_gabung($idUser, $classCode)) {
                $gagal[] = $sekarang;
                $_SESSION['gabung_gagal'][$idUser] = array_values($gagal);
                $notice = 'Kelas tidak ditemukan, sudah penuh, atau sedang hanya-baca.';
                $noticeIsError = true;

            } else {
                unset($_SESSION['gabung_gagal'][$idUser]);
                redirect(url('dashboard'));
            }
        }

    } catch (Throwable $e) {
        error_log('[gabung] ' . $e->getMessage());

        $notice = 'Terjadi kesalahan di server. Coba lagi nanti.';
        $noticeIsError = true;
    }
}
?>
<!DOCTYPE html>
<html lang="<?= app_lang() ?>">

<head>
    <?php require __DIR__ . '/../components/head.php'; ?>
</head>

<body class="min-h-dvh bg-[#F5F5F4] font-sans text-[#1C1917] antialiased [color-scheme:light] dark:bg-stone-950 dark:text-stone-100 dark:[color-scheme:dark]">

    <!-- LAYOUT UTAMA -->
    <div class="grid min-h-dvh lg:grid-cols-2">

        <!-- VISUAL KIRI -->
        <div class="contents text-stone-100 [color-scheme:dark]">
            <?php require __DIR__ . '/../components/auth-visual.php'; ?>
        </div>

        <!-- KONTEN KANAN -->
        <div class="relative flex min-h-dvh flex-col px-6 py-6 sm:px-10 lg:px-12">

            <!-- TOP NAVIGATION -->
            <div class="flex items-center justify-between gap-3">

                <a
                    href="<?= e(url()) ?>"
                    class="flex min-h-11 items-center gap-2 text-xs text-stone-600 transition hover:text-lime-800 dark:text-stone-400 dark:hover:text-lime-200"
                >
                    <?= icon('back', 'size-4') ?>
                    <?= e(tr('Kembali ke beranda')) ?>
                </a>

                <div class="flex items-center gap-2">
                    <form
                        action="<?= e(url('logout')) ?>"
                        method="POST"
                        data-logout-confirm
                    >
                        <?= csrf_field() ?>

                        <button
                            type="submit"
                            class="inline-flex min-h-11 items-center gap-2 px-2 text-xs font-medium text-red-700 transition hover:text-red-800 dark:text-red-400 dark:hover:text-red-300"
                        >
                            <?= icon('logout', 'size-4') ?>
                            <?= e(tr('Keluar')) ?>
                        </button>
                    </form>

                    <a
                        href="<?= e(url()) ?>"
                        class="text-2xl font-extrabold tracking-tighter lg:hidden"
                        aria-label="<?= e(tr('PUTU - Beranda')) ?>"
                    >
                        putu<span class="text-[#7CCF00] dark:text-lime-500">.</span>
                    </a>

                    <?php require __DIR__ . '/../components/theme-toggle.php'; ?>
                </div>

            </div>

            <!-- MAIN CONTENT -->
            <main class="mx-auto flex w-full max-w-md flex-1 flex-col justify-center py-10 sm:py-14">

                <!-- HEADER -->
                <section class="mb-7">

                    <p class="text-[0.65rem] font-bold uppercase tracking-[0.2em] text-lime-700 dark:text-lime-300">
                        <?= e(tr('Selamat datang,')) ?> <?= e($userName) ?>
                    </p>

                    <h1 class="mt-3 text-3xl font-semibold tracking-tight sm:text-4xl">
                        <?= e(tr('Mulai dari kelasmu')) ?><span class="text-lime-600 dark:text-lime-300">.</span>
                    </h1>

                    <p class="mt-3 text-sm leading-7 text-stone-600 dark:text-stone-400">
                        <?= e(tr('Gabung bersama temanmu atau buat ruang kelas baru. Tugas, jadwal, dan pengumuman akan muncul setelah kamu memiliki kelas.')) ?>
                    </p>

                </section>

                <!-- TAB PILIHAN -->
                <nav
                    aria-label="<?= e(tr('Pilih cara memulai kelas')) ?>"
                    class="mb-5 flex flex-wrap items-center gap-2"
                >

                    <!-- TAB GABUNG -->
                    <a
                        href="<?= e(url('gabung', ['mode' => 'join'])) ?>"
                        <?= $mode === 'join' ? 'aria-current="page"' : '' ?>
                        class="inline-flex min-h-10 items-center justify-center rounded-xl border px-4 py-2 text-xs font-medium transition
                            <?= $mode === 'join'
                                ? 'border-lime-500/50 bg-lime-100 text-lime-900 dark:border-lime-300/50 dark:bg-lime-300/10 dark:text-lime-100'
                                : 'border-stone-300 bg-white text-stone-600 hover:border-lime-600 hover:text-lime-800 dark:border-stone-800 dark:bg-stone-900 dark:text-stone-400 dark:hover:border-stone-600 dark:hover:text-stone-100' ?>"
                    >
                        <?= e(tr('Gabung kelas')) ?>
                    </a>

                    <!-- TAB BUAT -->
                    <a
                        href="<?= e(url('gabung', ['mode' => 'create'])) ?>"
                        <?= $mode === 'create' ? 'aria-current="page"' : '' ?>
                        class="inline-flex min-h-10 items-center justify-center rounded-xl border px-4 py-2 text-xs font-medium transition
                            <?= $mode === 'create'
                                ? 'border-lime-500/50 bg-lime-100 text-lime-900 dark:border-lime-300/50 dark:bg-lime-300/10 dark:text-lime-100'
                                : 'border-stone-300 bg-white text-stone-600 hover:border-lime-600 hover:text-lime-800 dark:border-stone-800 dark:bg-stone-900 dark:text-stone-400 dark:hover:border-stone-600 dark:hover:text-stone-100' ?>"
                    >
                        <?= e(tr('Buat kelas')) ?>
                    </a>

                </nav>

                <!-- NOTIFIKASI -->
                <?php if ($notice !== ''): ?>
                    <div
                        role="<?= $noticeIsError ? 'alert' : 'status' ?>"
                        class="mb-5 rounded-2xl border px-4 py-3 text-sm leading-6
                            <?= $noticeIsError
                                ? 'border-red-200 bg-red-50 text-red-700 dark:border-red-300/30 dark:bg-red-300/10 dark:text-red-300'
                                : 'border-lime-300 bg-lime-50 text-lime-900 dark:border-lime-300/30 dark:bg-lime-300/10 dark:text-lime-200' ?>"
                    >
                        <?= e(tr($notice)) ?>
                    </div>
                <?php endif; ?>

                <!-- FORM BERDASARKAN MODE -->
                <?php if ($mode === 'join'): ?>

                    <!-- GABUNG KELAS -->
                    <section
                        aria-labelledby="join-title"
                        class="rounded-3xl border border-stone-300 bg-white p-5 sm:p-7 dark:border-stone-800 dark:bg-stone-900"
                    >

                        <div class="mb-6">

                            <h2
                                id="join-title"
                                class="text-xl font-semibold tracking-tight"
                            >
                                <?= e(tr('Gabung dengan kode undangan')) ?>
                            </h2>

                            <div
                                class="mt-3 flex size-5 items-center justify-center text-lime-700 dark:text-lime-400"
                                aria-hidden="true"
                            >
                                <?= icon('key', 'size-5') ?>
                            </div>

                        </div>

                        <p class="mb-5 text-sm leading-6 text-stone-600 dark:text-stone-400">
                            <?= e(tr('Minta kode kelas dari admin atau teman sekelasmu.')) ?>
                        </p>

                        <form
                            action="<?= e(url('gabung', ['mode' => 'join'])) ?>"
                            method="POST"
                            class="space-y-5"
                        >

                            <?= csrf_field() ?>

                            <div>

                                <label
                                    for="class-code"
                                    class="mb-2 block text-xs font-semibold"
                                >
                                    <?= e(tr('Kode undangan kelas')) ?>
                                </label>

                                <input
                                    id="class-code"
                                    name="code"
                                    type="text"
                                    required
                                    maxlength="16"
                                    placeholder="<?= e(tr('Masukkan kode dari admin')) ?>"
                                    autocomplete="off"
                                    autocapitalize="characters"
                                    spellcheck="false"
                                    value="<?= e($classCode) ?>"
                                    class="min-h-12 w-full rounded-2xl border border-stone-300 bg-white px-4 py-3 text-sm uppercase tracking-[0.12em] text-stone-900 placeholder:text-stone-400 focus:border-lime-600 focus:outline-2 focus:outline-lime-600 dark:border-stone-700 dark:bg-stone-900 dark:text-stone-100 dark:placeholder:text-stone-400 dark:focus:border-lime-300 dark:focus:outline-lime-300"
                                >

                            </div>

                            <button
                                type="submit"
                                class="button w-full justify-center"
                            >
                                <?= e(tr('Gabung kelas')) ?>
                            </button>

                        </form>

                    </section>

                    <!-- INFORMASI BAWAH -->
                    <aside class="mt-5 rounded-2xl bg-stone-100 px-4 py-4 dark:bg-stone-900">

                        <p class="text-xs leading-6 text-stone-600 dark:text-stone-400">
                            <?= e(tr('Sudah bergabung? Kelasmu akan menampilkan tugas, jadwal, dan pengumuman yang tersedia.')) ?>
                        </p>

                    </aside>

                <?php else: ?>

                    <!-- BUAT KELAS -->
                    <section
                        aria-labelledby="create-title"
                        class="rounded-3xl border border-stone-300 bg-white p-5 sm:p-7 dark:border-stone-800 dark:bg-stone-900"
                    >

                        <div class="mb-6">

                            <h2
                                id="create-title"
                                class="text-xl font-semibold tracking-tight"
                            >
                                <?= e(tr('Ruang baru untuk kelasmu')) ?>
                            </h2>

                            <div
                                class="mt-5 flex size-6 items-center justify-center text-lime-700 dark:text-lime-400"
                                aria-hidden="true"
                            >
                                <?= icon('users', 'size-5') ?>
                            </div>

                        </div>

                        <form
                            action="<?= e(url('gabung', ['mode' => 'create'])) ?>"
                            method="POST"
                            class="space-y-6"
                        >

                            <?= csrf_field() ?>

                            <!-- NAMA KELAS -->
                            <div>

                                <label
                                    for="class-name"
                                    class="mb-2 block text-xs font-semibold"
                                >
                                    <?= e(tr('Nama kelas')) ?>
                                </label>

                                <input
                                    id="class-name"
                                    name="name"
                                    type="text"
                                    required
                                    minlength="3"
                                    maxlength="100"
                                    placeholder="<?= e(tr('Contoh: SIB · 2B')) ?>"
                                    autocomplete="off"
                                    value="<?= e($className) ?>"
                                    class="min-h-12 w-full rounded-2xl border border-stone-300 bg-white px-4 py-3 text-sm text-stone-900 placeholder:text-stone-400 focus:border-lime-600 focus:outline-2 focus:outline-lime-600 dark:border-stone-700 dark:bg-stone-900 dark:text-stone-100 dark:placeholder:text-stone-400 dark:focus:border-lime-300 dark:focus:outline-lime-300"
                                >

                            </div>

                            <!-- PENJELASAN -->
                            <p class="text-xs leading-6 text-stone-600 dark:text-stone-400">
                                <?= e(tr('Kamu akan menjadi admin kelas dan dapat membagikan kode undangan setelah kelas berhasil dibuat.')) ?>
                            </p>

                            <!-- SUBMIT -->
                            <button
                                type="submit"
                                class="button w-full justify-center"
                            >
                                <?= e(tr('Buat kelas')) ?>
                            </button>

                        </form>

                    </section>

                <?php endif; ?>

            </main>

            <!-- FOOTER -->
            <footer class="text-center text-[10px] leading-5 text-stone-500">
                © <?= date('Y') ?> PUTU. Make room for what matters.
            </footer>

        </div>

    </div>

    <?php require __DIR__ . '/../components/logout-confirm.php'; ?>
</body>
</html>
