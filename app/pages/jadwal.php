<?php
/** Halaman jadwal kuliah: cek kelas, muat agenda, lalu tampilkan per hari. */
$page = 'jadwal';
$title = 'Jadwal kuliah';
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../jadwal.php';

$user = require_login();
$kelasId = (int) ($user['id_kelas'] ?? 0);
$canManageSchedule = $user['role'] === 'admin' && $user['class_active'];
$days = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
$hariIni = new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta'));
$pilihan = jadwal_tanggal($_GET['tanggal'] ?? null) ?? $hariIni;
$awal = $pilihan->modify('monday this week');
$todayIndex = (int) $pilihan->format('N') - 1;
$pesan = $_SESSION['jadwal_pesan'] ?? '';
$popup = $canManageSchedule && !empty($_SESSION['jadwal_popup']);
unset($_SESSION['jadwal_pesan'], $_SESSION['jadwal_popup']);
$sementaraAktif = false;

// ID kelas selalu berasal dari sesi pengguna.
$jadwal = [];
$galatMuat = '';
if ($kelasId < 1) {
    $galatMuat = 'Kamu belum tergabung dalam kelas.';
} else {
    try {
        $jadwal = jadwal_agenda($kelasId, $awal, $awal->modify('+6 days'));
        $sementaraAktif = jadwal_sementara_tersedia();
    } catch (Throwable $e) {
        error_log('[jadwal] muat daftar: ' . $e->getMessage());
        $galatMuat = 'Jadwal belum bisa dimuat. Coba muat ulang halaman.';
    }
}
$classesByDay = jadwal_per_hari($jadwal);
$bisaGeserJadwal = $canManageSchedule && $sementaraAktif;
?>
<!DOCTYPE html>
<html lang="<?= app_lang() ?>">
<head>
    <?php require __DIR__ . '/../components/head.php'; ?>
</head>
<body data-academic-theme class="bg-[#F5F5F4] font-sans text-[#1C1917] antialiased [color-scheme:light] dark:bg-stone-950 dark:text-stone-100 dark:[color-scheme:dark]">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <div class="lg:ml-68">
        <?php require __DIR__ . '/../components/navbar.php'; ?>
        <main id="konten" class="workspace-content mx-auto max-w-7xl px-5 py-8 pt-4 sm:px-8 sm:pt-8 lg:px-10 lg:py-10">
            <header class="mb-6 flex flex-wrap items-center justify-between gap-3">
                <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl"><?= e(tr('Jadwal kuliah')) ?><span class="text-[#4F8A00] dark:text-lime-300">.</span></h1>
                <?php if ($canManageSchedule && $sementaraAktif): ?>
                    <a href="<?= e(url('admin/jadwal', ['mode' => 'sementara', 'tanggal' => $pilihan->format('Y-m-d')])) ?>"
                       class="button page-add ml-auto" data-putu-dialog data-schedule-add aria-label="<?= e(tr('Tambah jadwal sementara')) ?>">
                        <?= icon('plus', 'page-add-icon') ?>
                        <span class="page-add-label"><?= e(tr('Tambah jadwal sementara')) ?></span>
                    </a>
                <?php endif; ?>
            </header>

            <?php if ($pesan !== ''): ?>
                <p role="status" class="mb-4 rounded-xl bg-[#ECFCCB] dark:bg-lime-300/10 p-3 text-sm text-[#365314] dark:text-lime-200"><?= e($pesan) ?></p>
            <?php endif; ?>
            <?php if ($galatMuat !== ''): ?>
                <p role="alert" class="rounded-2xl border border-[#FECACA] dark:border-red-300/30 bg-[#FEF2F2] dark:bg-red-300/10 px-4 py-3 text-xs md:text-sm text-[#B91C1C] dark:text-red-300"><?= e($galatMuat) ?></p>
            <?php else: ?>
                <div class="mb-3 flex items-center justify-between gap-2">
                    <h2 class="text-lg font-semibold"><?= e(tr('Agenda kuliah')) ?></h2>
                    <div role="group" aria-label="<?= e(tr('Tampilan jadwal')) ?>" class="flex gap-2">
                        <button type="button" data-schedule-view="daily" aria-pressed="false" class="filter-tab"><?= e(tr('Harian')) ?></button>
                        <button type="button" data-schedule-view="weekly" aria-pressed="true" class="filter-tab"><?= e(tr('Mingguan')) ?></button>
                    </div>
                </div>
                <div id="day-picker" hidden role="group" aria-label="<?= e(tr('Pilih hari')) ?>" class="mb-3 grid w-full grid-cols-7 gap-1.5 py-1 sm:gap-2">
                    <?php foreach ($days as $index => $day): ?>
                        <button type="button" data-day="<?= $index ?>" aria-label="<?= e(tr($day)) ?>"
                                aria-pressed="<?= $index === $todayIndex ? 'true' : 'false' ?>" class="filter-tab w-full min-w-0 px-1! text-xs md:text-sm sm:text-xs md:text-sm">
                            <?= e(substr(tr($day), 0, 3)) ?>
                        </button>
                    <?php endforeach; ?>
                </div>

                <div id="schedule-list" data-today="<?= $todayIndex ?>" data-selected-date="<?= e($pilihan->format('Y-m-d')) ?>" class="grid items-start gap-5 xl:grid-cols-1">
                    <?php foreach ($days as $index => $day): ?>
                        <?php
                        $kelasHariIni = $classesByDay[$index];
                        $tanggalHari = $awal->modify('+' . $index . ' days')->format('Y-m-d');
                        $jumlah = count(array_filter($kelasHariIni, static fn(array $item): bool => empty($item['asal'])));
                        ?>
                        <section data-schedule-day="<?= $index ?>" data-schedule-date="<?= e($tanggalHari) ?>" aria-labelledby="day-<?= $index ?>" class="grid min-w-0 gap-3">
                            <header class="flex flex-wrap items-center justify-between gap-2 px-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 id="day-<?= $index ?>" class="font-semibold"><?= e(tr($day)) ?></h3>
                                    <?php if ($tanggalHari === $hariIni->format('Y-m-d')): ?>
                                        <span class="tag bg-[#ECFCCB] dark:bg-lime-300/10 text-[#365314] dark:text-lime-200"><?= e(tr('Hari ini')) ?></span>
                                    <?php endif; ?>
                                </div>
                                <span class="text-xs md:text-sm text-[#57534E] dark:text-stone-400"><?= $jumlah ?> <?= e(tr('kelas aktif')) ?></span>
                            </header>

                            <?php if ($kelasHariIni === []): ?>
                                <div class="panel grid justify-items-center gap-3 p-6 text-center">
                                    <p class="text-sm text-[#57534E] dark:text-stone-400"><?= e(tr('Belum ada mata kuliah.')) ?></p>
                                    <?php if ($canManageSchedule): ?>
                                        <a href="<?= e(url('admin/jadwal', ['tanggal' => $tanggalHari])) ?>" data-putu-dialog
                                           class="button button-secondary"><?= icon('plus', 'size-4') ?> <?= e(tr('Tambah jadwal rutin')) ?></a>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>

                            <?php foreach ($kelasHariIni as $nomor => $class): ?>
                                <?php $kontrolJadwal = 'schedule-actions-' . $index . '-' . $nomor; ?>
                                <article <?= $bisaGeserJadwal ? 'data-swipe-actions="schedule"' : '' ?> class="flex min-w-0">
                                    <div class="panel min-w-0 flex-1 p-4 sm:p-6 <?= !empty($class['asal']) ? 'text-[#57534E] dark:text-stone-400' : '' ?>">
                                        <div class="mb-3 flex items-center justify-between gap-2">
                                            <h4 class="min-w-0 break-words text-lg font-semibold tracking-tight"><?= e($class['course']) ?></h4>
                                            <?php if ($bisaGeserJadwal): ?>
                                                <button type="button" data-swipe-toggle hidden aria-controls="<?= e($kontrolJadwal) ?>"
                                                        aria-expanded="false" aria-label="<?= e(tr('Opsi jadwal ') . $class['course'] . ' ' . $class['start']) ?>"
                                                        class="swipe-toggle">
                                                    <?= icon('chevron', 'size-4 rotate-180') ?>
                                                </button>
                                            <?php elseif ($canManageSchedule): ?>
                                                <a href="<?= e(url('admin/jadwal', ['id' => $class['id']])) ?>" data-putu-dialog class="button button-secondary"><?= e(tr('Edit')) ?></a>
                                            <?php endif; ?>
                                        </div>
                                        <div class="flex min-w-0 flex-1 items-start gap-3 sm:gap-4">
                                            <div class="w-12 shrink-0 sm:w-14 border-r border-[#D6D3D1] dark:border-stone-700 pr-3">
                                                <p class="text-xs font-semibold md:text-sm">
                                                    <?= e($class['start']) ?>
                                                </p>
                                                <p class="mt-2 text-xs text-[#57534E] dark:text-stone-400 md:text-sm">
                                                    <?= e($class['end']) ?>
                                                </p>
                                            </div>

                                            <div class="min-w-0">
                                                <?php if ($class['status'] !== 'rutin'): ?>
                                                    <span class="tag <?= !empty($class['asal']) ? 'bg-[#FEF3C7] dark:bg-amber-300/10 text-[#92400E] dark:text-amber-200' : 'bg-[#ECFCCB] dark:bg-lime-300/10 text-[#365314] dark:text-lime-200' ?>">
                                                        <?= e(tr(ucfirst($class['status']))) ?>
                                                    </span>
                                                <?php endif; ?>
                                                <?php if (!empty($class['tujuan'])): ?>
                                                    <?php $hariTujuan = (int) (new DateTimeImmutable($class['tujuan']))->format('N') - 1; ?>
                                                    <a class="mt-1 inline-block text-xs text-[#92400E] dark:text-amber-200 underline-offset-4 hover:underline"
                                                       href="<?= e(url('jadwal', ['tanggal' => $class['tujuan']])) ?>">
                                                        <?= e(tr('Ke')) ?> <?= e(tr($days[$hariTujuan]) . ' · ' . $class['mulai_tujuan']) ?> WIB
                                                    </a>
                                                <?php elseif (!empty($class['tanggal_asal'])): ?>
                                                    <?php $hariAsal = (int) (new DateTimeImmutable($class['tanggal_asal']))->format('N') - 1; ?>
                                                    <a class="mt-1 inline-block text-xs text-[#57534E] dark:text-stone-400 underline-offset-4 hover:underline"
                                                       href="<?= e(url('jadwal', ['tanggal' => $class['tanggal_asal']])) ?>"><?= e(tr('Dari')) ?> <?= e(tr($days[$hariAsal])) ?></a>
                                                <?php endif; ?>
                                                <p class="mt-1 text-xs text-[#4D7C0F] dark:text-lime-200/80 md:text-sm">
                                                    <?= e(tr($class['type'])) ?>
                                                </p>

                                                <?php if ($class['room'] !== null): ?>
                                                    <p class="mt-4 flex items-start gap-2 text-xs leading-5 text-[#57534E] dark:text-stone-400 md:text-sm">
                                                        <?= icon('location', 'mt-0.5 size-3 shrink-0') ?>
                                                        <span class="min-w-0 break-words"><?= e($class['room']) ?></span>
                                                    </p>
                                                <?php elseif ($class['link'] !== null && empty($class['asal'])): ?>
                                                    <a href="<?= e($class['link']) ?>" target="_blank" rel="noopener noreferrer"
                                                       class="mt-2 inline-block text-xs text-[#4F8A00] dark:text-lime-300 underline underline-offset-4"><?= e(tr('Buka tautan pertemuan')) ?></a>
                                                <?php endif; ?>

                                                <p class="mt-1 break-words text-xs leading-5 text-[#57534E] dark:text-stone-400 md:text-sm">
                                                    <?= e($class['lecturer']) ?>
                                                </p>
                                            </div>
                                        </div>
                                    </div>

                                    <?php if ($bisaGeserJadwal): ?>
                                        <?php
                                        $ubah = ['mode' => 'ubah', 'tanggal' => $tanggalHari];
                                        if ($class['id'] > 0) {
                                            $ubah += ['id' => $class['id'], 'asal' => $class['tanggal_asal'] ?? $tanggalHari];
                                        } else {
                                            $ubah['id_sementara'] = $class['id_sementara'];
                                        }
                                        ?>
                                        <div id="<?= e($kontrolJadwal) ?>" data-swipe-panel role="group" aria-label="<?= e(tr('Aksi jadwal ') . $class['course'] . ' ' . $class['start']) ?>">
                                            <div data-swipe-panel-body class="panel flex flex-col justify-center p-1 text-xs sm:p-2 sm:text-sm">
                                                <a href="<?= e(url('admin/jadwal', $ubah)) ?>" data-putu-dialog class="flex min-h-11 items-center gap-1.5 rounded-xl px-1.5 py-1 sm:px-2 hover:bg-[#EEECE9] dark:hover:bg-stone-800">
                                                    <?= icon('cycle', 'size-3.5 shrink-0 sm:size-4') ?>
                                                    <span class="min-w-0 break-words"><?= e(tr('Pindah jadwal')) ?></span>
                                                </a>
                                                <?php if ($class['id'] > 0): ?>
                                                    <a href="<?= e(url('admin/jadwal', $ubah + ['jenis' => 'ditiadakan'])) ?>" data-putu-dialog class="flex min-h-11 items-center gap-1.5 rounded-xl px-1.5 py-1 sm:px-2 hover:bg-[#EEECE9] dark:hover:bg-stone-800">
                                                        <?= icon('close', 'size-3.5 shrink-0 sm:size-4') ?>
                                                        <span class="min-w-0 break-words"><?= e(tr('Tiadakan pertemuan')) ?></span>
                                                    </a>
                                                    <a href="<?= e(url('admin/jadwal', ['id' => $class['id'], 'tanggal' => $tanggalHari])) ?>" data-putu-dialog class="flex min-h-11 items-center gap-1.5 rounded-xl px-1.5 py-1 sm:px-2 hover:bg-[#EEECE9] dark:hover:bg-stone-800">
                                                        <?= icon('edit', 'size-3.5 shrink-0 sm:size-4') ?>
                                                        <span class="min-w-0 break-words"><?= e(tr('Edit jadwal rutin')) ?></span>
                                                    </a>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        </section>
                    <?php endforeach; ?>
                </div>
                <p id="schedule-feedback" class="sr-only" role="status" aria-live="polite"></p>
            <?php endif; ?>
        </main>
    </div>
    <?php require __DIR__ . '/../components/dock.php'; ?>
    <?php if ($canManageSchedule): ?>
        <?php require __DIR__ . '/../components/dialog-shell.php'; ?>
        <?php if ($popup): ?>
            <dialog class="putu-dialog relative text-center" aria-labelledby="jadwal-added-title" data-auto-dialog>
                <form method="dialog">
                    <button type="submit" class="icon-button absolute top-3 right-3" aria-label="<?= e(tr('Tutup popup')) ?>"><?= icon('close') ?></button>
                </form>
                <div class="p-6">
                    <div class="mx-auto mb-4 grid size-14 place-items-center rounded-full bg-[#ECFCCB] dark:bg-lime-300/15 text-[#4F8A00] dark:text-lime-300"><?= icon('check', 'size-7') ?></div>
                    <h2 id="jadwal-added-title" class="text-xl font-semibold"><?= e(tr('Jadwal berhasil ditambahkan.')) ?></h2>
                    <p class="mt-2 text-sm text-[#57534E] dark:text-stone-400"><?= e(tr('Untuk menambah jadwal rutin lagi, buka halaman admin.')) ?></p>
                    <a href="<?= e(url('admin/admin', ['tab' => 'jadwal', 'buka' => 'tambah', 'tanggal' => $pilihan->format('Y-m-d')])) ?>"
                       class="button mt-5"><?= e(tr('Tambahkan jadwal lagi')) ?></a>
                </div>
            </dialog>
            <noscript><p role="status" class="p-4"><?= e(tr('Jadwal berhasil ditambahkan.')) ?></p></noscript>
        <?php endif; ?>
    <?php endif; ?>
</body>
</html>
