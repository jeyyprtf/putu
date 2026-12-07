<?php
/**
 * Halaman tugas mahasiswa.
 *
 * Urutan baca file ini:
 *   1. guard      : wajib login + wajib punya kelas
 *   2. aksi POST  : ubah status progres atau arsipkan tugas sendiri
 *   3. muat data  : daftar tugas kelas + hitungan ringkasan
 *   4. render HTML
 *
 * Semua SQL ada di app/tugas.php.
 */
$page = 'tugas';
$title = 'Tugas saya';
require_once __DIR__ . '/../bootstrap.php';

// AJAX menggunakan rute POST yang sama; GET dan form biasa tetap berupa HTML.
$ajaxStatus = is_post() && str_contains(strtolower($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
$balasStatus = static function (int $kode, array $data): never {
    http_response_code($kode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
};

if ($ajaxStatus) {
    try {
        $user = current_user();
    } catch (Throwable $e) {
        error_log('[tugas:auth] ' . $e->getMessage());
        $balasStatus(500, ['ok' => false, 'message' => 'Sesi tidak dapat diperiksa. Coba lagi nanti.']);
    }
    if ($user === null) {
        $balasStatus(401, ['ok' => false, 'message' => 'Sesi login berakhir. Masuk kembali lalu coba lagi.']);
    }
    if ($user['id_kelas'] === null) {
        $balasStatus(403, ['ok' => false, 'message' => 'Kamu belum bergabung dengan kelas.']);
    }
    if (!$user['class_active']) {
        $balasStatus(403, ['ok' => false, 'message' => 'Kelas hanya bisa dibaca hingga paket diperpanjang.']);
    }
} else {
    $user = require_login();
}
$idUser = (int) $user['id_user'];
$kelasId = (int) $user['id_kelas'];

// ---------------------------------------------------------------- Pesan status

$pesanOk = [
    'status' => 'Status tugas diperbarui.',
    'arsip' => 'Tugas dipindahkan ke Arsip.',
];
$okKey = $_GET['ok'] ?? '';
$ok = is_string($okKey) ? ($pesanOk[$okKey] ?? '') : '';

$error = '';

// ---------------------------------------------------------------- Aksi (POST)

if (is_post()) {
    $kodeError = 422;
    try {
        if (!csrf_verify()) {
            $kodeError = 403;
            $error = 'Sesi form kedaluwarsa. Muat ulang halaman lalu coba lagi.';

        } elseif (post_str('aksi') === 'arsipkan') {
            $idTugas = filter_var(post_str('id_tugas'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($idTugas !== false && tugas_set_arsip($idUser, $kelasId, $idTugas, true)) {
                if ($ajaxStatus) {
                    $balasStatus(200, ['ok' => true, 'id_tugas' => (string) $idTugas]);
                }
                redirect(url('tugas', ['ok' => 'arsip']));
            }
            $kodeError = 404;
            $error = 'Tugas selesai yang ingin diarsipkan tidak ditemukan di kelasmu.';

        } elseif (post_str('aksi') === 'status') {
            $idTugasRaw = post_str('id_tugas');
            $status = post_str('status');
            $idValid = ctype_digit($idTugasRaw) && strlen($idTugasRaw) <= 18 ? (int) $idTugasRaw : 0;

            // progres_set() memvalidasi status dan kepemilikan tugas.
            if (!in_array($status, ['todo', 'doing', 'done'], true)) {
                $error = 'Status tugas tidak dikenal.';
            } else {
                $mulaiProgres = microtime(true);

                try {
                    $berhasil = progres_set($idUser, $idValid, $status);
                } finally {
                    $durasiProgres = (microtime(true) - $mulaiProgres) * 1000;
                    error_log(sprintf('[performa tugas] progres_set: %.2f ms', $durasiProgres));
                }

                if (!$berhasil) {
                    $kodeError = 404;
                    $error = 'Tugas tidak ditemukan di kelasmu.';
                } else {
                    if ($ajaxStatus) {
                        $balasStatus(200, ['ok' => true, 'id_tugas' => (string) $idValid, 'status' => $status,
                            'message' => 'Status tugas diperbarui.']);
                    }
                    $query = ['ok' => 'status'];
                    if ($status === 'done') {
                        $query['konfirmasi_arsip'] = $idValid;
                    }
                    redirect(url('tugas', $query));
                }
            }

        } else {
            $error = 'Aksi tidak dikenal.';
        }
    } catch (Throwable $e) {
        error_log('[tugas] ' . $e->getMessage());
        $kodeError = 500;
        $error = 'Terjadi kesalahan di server. Coba lagi nanti.';
    }
    if ($ajaxStatus) {
        $balasStatus($kodeError, ['ok' => false, 'message' => $error]);
    }
}

// ---------------------------------------------------------------- Muat data

$tasks = [];
$galatMuat = '';

try {
    $tasks = tugas_daftar($idUser, $kelasId);
} catch (Throwable $e) {
    error_log('[tugas] muat data: ' . $e->getMessage());
    $galatMuat = 'Tugas belum bisa dimuat. Coba muat ulang halaman.';
}

$konfirmasiId = $okKey === 'status' ? ($_GET['konfirmasi_arsip'] ?? '') : '';
$konfirmasiTugas = null;
foreach ($tasks as $task) {
    if ($task['status'] === 'done' && (string) $task['id'] === $konfirmasiId) {
        $konfirmasiTugas = $task;
        break;
    }
}

$taskCounts = tugas_hitung($tasks);
$courseNames = array_values(array_unique(array_column($tasks, 'course')));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <?php require __DIR__ . '/../components/head.php'; ?>
</head>
<body data-task-page class="bg-[#F5F5F4] font-sans text-[#1C1917] antialiased [color-scheme:light] dark:bg-stone-950 dark:text-stone-100 dark:[color-scheme:dark]">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <div class="lg:ml-68">
        <?php require __DIR__ . '/../components/navbar.php'; ?>
        <main id="konten" class="workspace-content mx-auto max-w-7xl px-5 py-8 pt-4 sm:px-8 sm:pt-8 lg:px-10 lg:py-10 lg:pt-10">
            <section class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <h1 class="mt-1 mb-4 text-3xl font-semibold tracking-tight sm:mt-0 sm:text-4xl">
                    Tugas saya<span class="text-[#4F8A00] dark:text-lime-300">.</span>
                </h1>
                <?php if ($user['role'] === 'admin' && $user['class_active']): ?>
                    <a href="<?= e(url('admin/tugas')) ?>" class="button page-add" aria-label="Tambah tugas">
                        <?= icon('plus', 'page-add-icon') ?>
                        <span class="page-add-label">Tambah tugas</span>
                    </a>
                <?php endif; ?>
            </section>

            <?php if ($konfirmasiTugas !== null): ?>
                <section aria-labelledby="task-archive-fallback-title" class="panel mb-4 p-4">
                    <h2 id="task-archive-fallback-title" class="font-semibold">Apakah tugas ingin diarsipkan?</h2>
                    <p class="mt-1 text-sm text-[#57534E] dark:text-stone-400"><?= e($konfirmasiTugas['title']) ?></p>
                    <form action="<?= e(url('tugas')) ?>" method="POST" class="mt-3 flex flex-wrap gap-2">
                        <?= csrf_field() ?>
                        <input type="hidden" name="aksi" value="arsipkan">
                        <input type="hidden" name="id_tugas" value="<?= e($konfirmasiTugas['id']) ?>">
                        <a href="<?= e(url('tugas')) ?>" class="button button-secondary">Tidak</a>
                        <button type="submit" class="button">Ya, arsipkan</button>
                    </form>
                </section>
            <?php elseif ($ok !== ''): ?>
                <p role="status" class="mb-4 rounded-2xl border border-[#4F8A00]/30 bg-[#ECFCCB] px-4 py-3 text-sm text-[#166534] dark:border-lime-300/30 dark:bg-lime-300/10 dark:text-lime-200">
                    <?= e($ok) ?>
                </p>
            <?php endif; ?>

            <?php foreach ([$error, $galatMuat] as $pesan): ?>
                <?php if ($pesan !== ''): ?>
                    <p role="alert" class="mb-4 rounded-2xl border border-[#B91C1C]/30 bg-red-50 px-4 py-3 text-sm text-[#B91C1C] dark:border-red-300/30 dark:bg-red-300/10 dark:text-red-300">
                        <?= e($pesan) ?>
                    </p>
                <?php endif; ?>
            <?php endforeach; ?>

            <div class="mt-5 mb-3 flex items-center justify-between gap-2">
                <p id="task-result" role="status" aria-live="polite" class="shrink-0 text-base font-semibold text-[#57534E] md:text-lg dark:text-stone-400">
                    <span data-task-count class="text-[#365314] dark:text-lime-400"><?= $taskCounts['all'] ?></span> Tugas
                </p>
                <div class="flex min-w-0 gap-2">
                    <button id="course-picker" type="button" class="filter-tab min-w-0 max-w-36 px-3!"
                            aria-haspopup="dialog" aria-controls="course-drawer" aria-expanded="false"
                            aria-label="Mata kuliah: Semua. Pilih mata kuliah.">
                        <span data-course-label class="truncate">Matkul</span>
                    </button>
                    <button id="status-filter" type="button" class="filter-tab shrink-0 px-3!"
                            aria-label="Status: Semua. Ganti ke belum selesai.">
                        <?= icon('cycle', 'size-3.5') ?><span data-status-label>Semua</span>
                    </button>
                    <button id="task-sort" type="button" class="filter-tab min-w-11 shrink-0 px-3!"
                            aria-label="Urutan: Deadline terdekat. Ganti ke deadline terlama.">
                        <?= icon('sort', 'size-3.5') ?><span data-sort-label class="hidden sm:inline">Terdekat</span>
                    </button>
                </div>
            </div>

            <section id="task-list" aria-label="Daftar tugas"
                     class="grid items-start gap-3 sm:gap-4">
                <?php foreach ($tasks as $task): ?>
                    <?php require __DIR__ . '/../components/task-card.php'; ?>
                <?php endforeach; ?>
            </section>

            <?php if ($tasks === [] && $galatMuat === ''): ?>
                <div class="panel px-4 py-8 text-center sm:px-6 sm:py-14">
                    <span class="mx-auto flex size-12 items-center justify-center rounded-2xl bg-[#ECFCCB] text-[#365314] dark:bg-lime-300/10 dark:text-lime-300">
                        <?= icon('tasks') ?>
                    </span>
                    <h2 class="mt-4 text-lg font-semibold">Belum ada tugas.</h2>
                    <p class="mt-2 text-sm text-[#57534E] dark:text-stone-400">
                        Tugas dari admin kelas akan muncul di sini.
                    </p>
                </div>
            <?php endif; ?>

            <div id="tasks-empty" hidden class="panel px-4 py-8 text-center sm:px-6 sm:py-14">
                <span class="mx-auto flex size-12 items-center justify-center rounded-2xl bg-[#ECFCCB] text-[#365314] dark:bg-lime-300/10 dark:text-lime-300">
                    <?= icon('tasks') ?>
                </span>
                <h2 class="mt-4 text-lg font-semibold">Belum ada tugas di sini.</h2>
                <p class="mt-2 text-sm text-[#57534E] dark:text-stone-400">
                    Coba status atau mata kuliah lainnya.
                </p>
                <button type="button" data-reset-filters class="button button-secondary mt-5">
                    Reset filter
                </button>
            </div>
            <p id="task-feedback" role="status" aria-live="polite" aria-atomic="true" class="sr-only"></p>
        </main>
    </div>

    <dialog id="task-archive-dialog" aria-labelledby="task-archive-title" aria-describedby="task-archive-detail"
            class="fixed inset-0 m-auto w-[calc(100%_-_2rem)] max-w-md rounded-3xl border border-[#D6D3D1] bg-white p-5 text-[#1C1917] shadow-2xl backdrop:bg-black/55 dark:border-stone-700 dark:bg-stone-900 dark:text-stone-100">
        <h2 id="task-archive-title" class="text-lg font-semibold">Apakah tugas ingin diarsipkan?</h2>
        <p id="task-archive-detail" class="mt-1 break-words text-sm text-[#57534E] dark:text-stone-400"></p>
        <form method="dialog" class="mt-5 flex flex-wrap justify-end gap-2">
            <button type="submit" value="tidak" class="button button-secondary" autofocus>Tidak</button>
            <button type="submit" value="arsipkan" class="button">Ya, arsipkan</button>
        </form>
    </dialog>

    <dialog id="course-drawer" class="course-drawer" aria-labelledby="course-drawer-title">
        <div class="mb-5 flex items-center justify-between gap-3">
            <h2 id="course-drawer-title" class="text-lg font-semibold">
                Mata kuliah<span class="text-[#4F8A00] dark:text-lime-300">.</span>
            </h2>
            <form method="dialog">
                <button type="submit" class="icon-button" aria-label="Tutup pilihan mata kuliah" autofocus>
                    <?= icon('close') ?>
                </button>
            </form>
        </div>
        <div role="group" aria-label="Filter mata kuliah" class="flex flex-col gap-2">
            <button type="button" data-course-filter="" aria-pressed="true"
                    class="filter-tab justify-start! rounded-2xl! whitespace-normal! text-left">
                Semua mata kuliah
            </button>
            <?php foreach ($courseNames as $course): ?>
                <button type="button" data-course-filter="<?= e($course) ?>" aria-pressed="false"
                        class="filter-tab justify-start! rounded-2xl! whitespace-normal! text-left">
                    <?= e($course) ?>
                </button>
            <?php endforeach; ?>
        </div>
    </dialog>
    <?php require __DIR__ . '/../components/dock.php'; ?>
</body>
</html>