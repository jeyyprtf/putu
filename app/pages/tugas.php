<?php
/**
 * Halaman tugas mahasiswa.
 *
 * Urutan baca file ini:
 *   1. guard      : wajib login + wajib punya kelas
 *   2. aksi POST  : ubah status progres atau arsipkan tugas sendiri
 *   3. muat data  : daftar tugas kelas dan pribadi + hitungan ringkasan
 *   4. render HTML
 *
 * SQL tugas dikelola oleh app/tugas.php dan app/tugas_pribadi.php.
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
$isAdmin = ($user['role'] ?? '') === 'admin';
$bisaUbahTugas = $user['class_active'];

// ---------------------------------------------------------------- Pesan status

$pesanOk = [
    'status' => 'Status tugas diperbarui.',
    'arsip' => 'Tugas dipindahkan ke Arsip.',
    'pribadi-baru' => 'Tugas pribadi ditambahkan.',
    'pribadi-edit' => 'Tugas pribadi diperbarui.',
    'pribadi-hapus' => 'Tugas pribadi dihapus.',
];
$okKey = $_GET['ok'] ?? '';
$ok = is_string($okKey) ? ($pesanOk[$okKey] ?? '') : '';

$error = '';

// ---------------------------------------------------------------- Aksi (POST)

if (is_post()) {
    $kodeError = 422;
    $aksi = post_str('aksi');
    $sumber = $_POST['sumber'] ?? 'kelas';
    $idTugas = filter_var(post_str('id_tugas'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    try {
        if (!csrf_verify()) {
            $kodeError = 403;
            $error = 'Sesi form kedaluwarsa. Muat ulang halaman lalu coba lagi.';

        } elseif (!in_array($sumber, ['kelas', 'pribadi'], true) || $idTugas === false) {
            $error = 'Pilihan tugas tidak valid.';

        } elseif ($sumber === 'pribadi' && !tugas_pribadi_tersedia()) {
            $kodeError = 503;
            $error = 'Tugas pribadi belum tersedia.';

        } elseif ($aksi === 'hapus-pribadi' && $sumber === 'pribadi') {
            if (tugas_pribadi_hapus($idUser, $idTugas)) {
                redirect(url('tugas', ['ok' => 'pribadi-hapus']));
            }
            $kodeError = 404;
            $error = 'Tugas pribadi tidak ditemukan.';

        } elseif ($aksi === 'arsipkan') {
            $berhasil = $sumber === 'pribadi'
                ? tugas_pribadi_set_arsip($idUser, $idTugas, true)
                : tugas_set_arsip($idUser, $kelasId, $idTugas, true);
            if ($berhasil) {
                if ($ajaxStatus) {
                    $balasStatus(200, ['ok' => true, 'id_tugas' => (string) $idTugas]);
                }
                redirect(url('tugas', ['ok' => 'arsip']));
            }
            $kodeError = 404;
            $error = 'Tugas selesai yang ingin diarsipkan tidak ditemukan.';

        } elseif ($aksi === 'status') {
            $status = post_str('status');
            if (!in_array($status, ['todo', 'doing', 'done'], true)) {
                $error = 'Status tugas tidak dikenal.';
            } else {
                $mulaiProgres = microtime(true);

                try {
                    $berhasil = $sumber === 'pribadi'
                        ? tugas_pribadi_set_status($idUser, $idTugas, $status)
                        : progres_set($idUser, $idTugas, $status);
                } finally {
                    $durasiProgres = (microtime(true) - $mulaiProgres) * 1000;
                    error_log(sprintf('[performa tugas] progres_set: %.2f ms', $durasiProgres));
                }

                if (!$berhasil) {
                    $kodeError = 404;
                    $error = 'Tugas tidak ditemukan.';
                } else {
                    if ($ajaxStatus) {
                        $balasStatus(200, ['ok' => true, 'id_tugas' => (string) $idTugas, 'sumber' => $sumber, 'status' => $status,
                            'message' => 'Status tugas diperbarui.']);
                    }
                    $query = ['ok' => 'status'];
                    if ($status === 'done') {
                        $query['konfirmasi_arsip'] = $idTugas;
                        $query['sumber'] = $sumber;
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
$adaTugasPribadi = false;

try {
    $adaTugasPribadi = tugas_pribadi_tersedia();
    $tasks = array_merge(tugas_daftar($idUser, $kelasId), tugas_pribadi_daftar($idUser, $kelasId));
    usort($tasks, static fn (array $a, array $b): int =>
        ($a['deadline_at'] === null) <=> ($b['deadline_at'] === null)
        ?: strcmp((string) $a['deadline_at'], (string) $b['deadline_at'])
    );
} catch (Throwable $e) {
    error_log('[tugas] muat data: ' . $e->getMessage());
    $galatMuat = 'Tugas belum bisa dimuat. Coba muat ulang halaman.';
}

$konfirmasiId = $bisaUbahTugas && $okKey === 'status' ? ($_GET['konfirmasi_arsip'] ?? '') : '';
$konfirmasiSumber = $_GET['sumber'] ?? 'kelas';
$konfirmasiTugas = null;
foreach ($tasks as $task) {
    if ($task['status'] === 'done' && (string) $task['id'] === $konfirmasiId && $task['sumber'] === $konfirmasiSumber) {
        $konfirmasiTugas = $task;
        break;
    }
}

$taskCounts = tugas_hitung($tasks);
$courseNames = array_values(array_unique(array_filter(array_column($tasks, 'course'))));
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
                <?php if ($bisaUbahTugas): ?>
                    <div class="hidden flex-wrap gap-2 lg:flex">
                        <?php if ($adaTugasPribadi): ?>
                            <a href="<?= e(url('tugas-pribadi')) ?>" class="button button-secondary">
                                <?= icon('plus', 'size-4') ?> Tugas pribadi
                            </a>
                        <?php endif; ?>
                        <?php if ($isAdmin): ?>
                            <a href="<?= e(url('admin/tugas')) ?>" class="button">
                                <?= icon('plus', 'size-4') ?> Tugas kelas
                            </a>
                        <?php endif; ?>
                    </div>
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
                        <input type="hidden" name="sumber" value="<?= e($konfirmasiTugas['sumber']) ?>">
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
                <button id="task-filter-toggle" type="button" class="filter-tab group"
                        aria-controls="task-filter-panel" aria-expanded="false">
                    <?= icon('filter-right', 'size-4 shrink-0') ?>
                    Filter
                    <span data-task-filter-count hidden aria-hidden="true"
                          class="inline-grid size-5 place-items-center rounded-full bg-[#ECFCCB] text-xs font-semibold text-[#365314] dark:bg-lime-400/15 dark:text-lime-300"></span>
                    <?= icon('chevron', 'size-3.5 rotate-90 transition-transform group-aria-expanded:-rotate-90 motion-reduce:transition-none') ?>
                </button>
            </div>

            <section id="task-filter-panel" data-open="false" aria-label="Filter tugas" aria-hidden="true" inert
                     class="grid grid-rows-[0fr] opacity-0 transition-[grid-template-rows,opacity] duration-200 ease-out
                            data-[open=true]:grid-rows-[1fr] data-[open=true]:opacity-100 motion-reduce:transition-none">
                <div class="min-h-0 overflow-hidden">
                    <div class="panel mb-3 p-4">
                        <?php $filterFieldClass = 'min-h-11 w-full rounded-xl border border-[#D6D3D1] bg-white px-3 text-sm dark:border-stone-700 dark:bg-stone-900'; ?>
                        <div class="grid grid-cols-1 gap-3 min-[360px]:grid-cols-2 xl:grid-cols-4">
                            <?php if ($adaTugasPribadi): ?>
                                <div>
                                    <label for="task-source-filter" class="mb-2 block text-sm font-medium">Sumber tugas</label>
                                    <select id="task-source-filter" class="<?= e($filterFieldClass) ?>">
                                        <option value="">Semua sumber</option>
                                        <option value="pribadi">Tugas pribadi</option>
                                        <option value="kelas">Tugas kelas</option>
                                    </select>
                                </div>
                            <?php endif; ?>
                            <div>
                                <label for="task-course-filter" class="mb-2 block text-sm font-medium">Mata kuliah</label>
                                <select id="task-course-filter" class="<?= e($filterFieldClass) ?>">
                                    <option value="">Semua mata kuliah</option>
                                    <?php foreach ($courseNames as $course): ?>
                                        <option value="<?= e($course) ?>"><?= e($course) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label for="task-status-filter" class="mb-2 block text-sm font-medium">Status</label>
                                <select id="task-status-filter" class="<?= e($filterFieldClass) ?>">
                                    <option value="all">Semua status</option>
                                    <option value="unfinished">Belum selesai</option>
                                    <option value="done">Selesai</option>
                                </select>
                            </div>
                            <div>
                                <label for="task-sort" class="mb-2 block text-sm font-medium">Urutan deadline</label>
                                <select id="task-sort" class="<?= e($filterFieldClass) ?>">
                                    <option value="nearest">Terdekat</option>
                                    <option value="latest">Terlama</option>
                                </select>
                            </div>
                        </div>
                        <div class="mt-4 flex justify-end">
                            <button type="button" data-reset-filters class="button button-secondary">Reset filter</button>
                        </div>
                    </div>
                </div>
            </section>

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
                        <?= $bisaUbahTugas && $adaTugasPribadi
                            ? 'Tambah tugas pribadi dengan tombol +.'
                            : 'Tugas dari admin kelas akan muncul di sini.' ?>
                    </p>
                </div>
            <?php endif; ?>

            <div id="tasks-empty" hidden class="panel px-4 py-8 text-center sm:px-6 sm:py-14">
                <span class="mx-auto flex size-12 items-center justify-center rounded-2xl bg-[#ECFCCB] text-[#365314] dark:bg-lime-300/10 dark:text-lime-300">
                    <?= icon('tasks') ?>
                </span>
                <h2 class="mt-4 text-lg font-semibold">Belum ada tugas di sini.</h2>
                <p class="mt-2 text-sm text-[#57534E] dark:text-stone-400">
                    Coba ganti filter tugas.
                </p>
            </div>
            <?php if ($bisaUbahTugas && ($adaTugasPribadi || $isAdmin)): ?>
                <div class="fixed right-5 bottom-[calc(5.5rem_+_env(safe-area-inset-bottom,0px))] z-30 lg:hidden">
                    <?php $fabClass = 'grid size-12 place-items-center rounded-full bg-[#7CCF00] text-[#1E240E] shadow-lg'; ?>
                    <?php if ($isAdmin && $adaTugasPribadi): ?>
                        <details class="relative">
                            <summary class="<?= e($fabClass) ?> cursor-pointer list-none [&::-webkit-details-marker]:hidden" aria-label="Tambah tugas">
                                <?= icon('plus') ?>
                            </summary>
                            <div class="absolute right-0 bottom-full mb-2 grid w-44 gap-1 rounded-2xl border border-[#D6D3D1] bg-white p-1.5 shadow-xl dark:border-stone-700 dark:bg-stone-900">
                                <a href="<?= e(url('tugas-pribadi')) ?>" class="rounded-xl px-3 py-3 text-sm font-semibold hover:bg-stone-100 dark:hover:bg-stone-800">Tugas pribadi</a>
                                <a href="<?= e(url('admin/tugas')) ?>" class="rounded-xl px-3 py-3 text-sm font-semibold hover:bg-stone-100 dark:hover:bg-stone-800">Tugas kelas</a>
                            </div>
                        </details>
                    <?php else: ?>
                        <?php $tambahUrl = $adaTugasPribadi ? url('tugas-pribadi') : url('admin/tugas'); ?>
                        <a href="<?= e($tambahUrl) ?>" class="<?= e($fabClass) ?>" aria-label="<?= $adaTugasPribadi ? 'Tambah tugas pribadi' : 'Tambah tugas kelas' ?>">
                            <?= icon('plus') ?>
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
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
    <?php require __DIR__ . '/../components/dock.php'; ?>
</body>
</html>
