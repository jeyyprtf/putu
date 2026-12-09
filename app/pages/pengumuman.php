<?php
/** Daftar pengumuman aktif dan aksi kelas untuk admin. */
$page = 'pengumuman';
$title = 'Pengumuman';
require_once __DIR__ . '/../bootstrap.php';

$user = require_login();
$isAdmin = ($user['role'] ?? '') === 'admin';
$kelasId = (int) ($user['id_kelas'] ?? 0);
if ($kelasId < 1) {
    http_response_code(403);
    exit('Kamu belum tergabung dalam kelas.');
}

$pesanOk = [
    'dibuat' => 'Pengumuman diterbitkan.',
    'diubah' => 'Pengumuman diperbarui.',
    'dihapus' => 'Pengumuman dihapus.',
    'arsip' => 'Pengumuman dipindahkan ke Arsip.',
];
$okKey = $_GET['ok'] ?? '';
$ok = is_string($okKey) ? ($pesanOk[$okKey] ?? '') : '';
$error = '';

// Aksi admin dari kartu pengumuman.
if (is_post()) {
    if (!$isAdmin) {
        http_response_code(403);
        exit('Akses ditolak.');
    }
    try {
        if (!csrf_verify()) {
            $error = 'Sesi form kedaluwarsa. Muat ulang halaman lalu coba lagi.';
        } else {
            $aksi = post_str('aksi');
            $id = filter_var(post_str('id_pengumuman'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!in_array($aksi, ['hapus', 'arsipkan'], true)) {
                $error = 'Aksi tidak dikenal.';
            } elseif ($id === false) {
                $error = 'Pengumuman tidak ditemukan di kelasmu.';
            } else {
                $berhasil = $aksi === 'arsipkan'
                    ? pengumuman_set_arsip($id, $kelasId, (int) $user['id_user'], true)
                    : pengumuman_hapus($id, $kelasId);
                if ($berhasil) {
                    redirect(url('pengumuman', ['ok' => $aksi === 'arsipkan' ? 'arsip' : 'dihapus']));
                }
                $error = 'Pengumuman tidak ditemukan di kelasmu.';
            }
        }
    } catch (Throwable $e) {
        error_log('[pengumuman] aksi: ' . $e->getMessage());
        $error = 'Perubahan pengumuman gagal. Coba lagi nanti.';
    }
}

// Muat daftar untuk kelas pengguna.
$pengumuman = [];
$galatMuat = '';
try {
    $pengumuman = pengumuman_daftar($kelasId);
} catch (Throwable $e) {
    error_log('[pengumuman] muat daftar: ' . $e->getMessage());
    $galatMuat = 'Pengumuman belum bisa dimuat. Coba muat ulang halaman.';
}
$bukaId = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';
?>
<?php
$newsPanel = 'rounded-3xl border border-[#D6D3D1] bg-white dark:border-stone-800 dark:bg-stone-900';
$newsFilter = 'inline-flex min-h-11 items-center justify-center gap-2 whitespace-nowrap rounded-full border border-[#D6D3D1] bg-white px-4 py-2 text-xs text-[#57534E] transition hover:border-[#4F8A00] hover:text-[#365314]'
    . ' aria-[pressed=true]:border-[#7CCF00] aria-[pressed=true]:bg-[#ECFCCB] aria-[pressed=true]:font-semibold aria-[pressed=true]:text-[#365314]'
    . ' dark:border-stone-800 dark:bg-stone-900 dark:text-stone-400 dark:hover:border-stone-600 dark:hover:text-stone-100'
    . ' dark:aria-[pressed=true]:border-lime-500 dark:aria-[pressed=true]:bg-lime-500 dark:aria-[pressed=true]:text-lime-950';
?>
<!DOCTYPE html>
<html lang="<?= app_lang() ?>">
<head>
    <?php require __DIR__ . '/../components/head.php'; ?>
</head>
<body class="bg-[#F5F5F4] font-sans text-[#1C1917] antialiased dark:bg-stone-950 dark:text-stone-100">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <div class="lg:ml-68">
        <?php require __DIR__ . '/../components/navbar.php'; ?>
        <main id="konten" data-pin-scope="<?= e((int) $user['id_user'] . '-' . (int) $user['id_kelas']) ?>" class="workspace-content mx-auto max-w-7xl px-5 py-8 pt-4 sm:px-8 sm:pt-8 lg:px-10 lg:py-10">
            <header class="mb-6 flex flex-wrap items-center justify-between gap-3">
                <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">
                    <?= e(tr('Kabar kelas')) ?><span class="text-[#4F8A00] dark:text-lime-300">.</span>
                </h1>
                <?php if ($isAdmin): ?>
                    <a href="<?= e(url('admin/pengumuman')) ?>" class="button page-add" aria-label="<?= e(tr('Tambah pengumuman')) ?>">
                        <?= icon('plus', 'page-add-icon') ?>
                        <span class="page-add-label"><?= e(tr('Tambah pengumuman')) ?></span>
                    </a>
                <?php endif; ?>
            </header>

            <?php if ($ok !== ''): ?>
                <p role="status" class="mb-4 rounded-2xl border border-[#4F8A00]/30 bg-[#ECFCCB] px-4 py-3 text-sm text-[#166534] dark:border-lime-300/30 dark:bg-lime-300/10 dark:text-lime-200">
                    <?= e(tr($ok)) ?>
                </p>
            <?php endif; ?>

            <?php foreach ([$error, $galatMuat] as $pesan): ?>
                <?php if ($pesan !== ''): ?>
                    <p role="alert" class="mb-4 rounded-2xl border border-[#B91C1C]/30 bg-red-50 px-4 py-3 text-sm text-[#B91C1C] dark:border-red-300/30 dark:bg-red-300/10 dark:text-red-300">
                        <?= e($pesan) ?>
                    </p>
                <?php endif; ?>
            <?php endforeach; ?>

            <div class="mb-3 flex items-center justify-between gap-3">
                <p id="news-result" role="status" aria-live="polite" class="text-base font-semibold text-[#57534E] md:text-lg dark:text-stone-400">
                    <span class="text-[#365314] dark:text-lime-400"><?= count($pengumuman) ?></span> <?= e(tr('pengumuman')) ?>
                </p>
                <div class="flex gap-2" role="group" aria-label="<?= e(tr('Kategori pengumuman')) ?>">
                    <button type="button" data-news-filter="Semua" aria-pressed="true" class="<?= e($newsFilter) ?>">
                        <?= e(tr('Semua')) ?>
                    </button>
                    <button type="button" data-news-filter="Penting" aria-pressed="false" class="<?= e($newsFilter) ?>">
                        <?= e(tr('Penting')) ?>
                    </button>
                </div>
            </div>

            <div id="news-list" class="grid gap-3 sm:gap-4">
                <?php if ($pengumuman === [] && $galatMuat === ''): ?>
                    <div class="<?= e($newsPanel) ?> px-6 py-14 text-center">
                        <span class="mx-auto flex size-12 items-center justify-center rounded-2xl bg-[#ECFCCB] text-[#365314] dark:bg-lime-300/10 dark:text-lime-300">
                            <?= icon('bell') ?>
                        </span>
                        <h2 class="mt-4 text-lg font-semibold"><?= e(tr('Belum ada pengumuman.')) ?></h2>
                        <p class="mt-2 text-sm text-[#57534E] dark:text-stone-400">
                            <?= $isAdmin ? tr('Pilih Tambah pengumuman untuk menulis kabar pertama kelasmu.') : tr('Kabar dari admin kelas akan muncul di sini.') ?>
                        </p>
                    </div>
                <?php endif; ?>

                <?php foreach ($pengumuman as $item): ?>
                    <?php
                    $id = (int) $item['id_pengumuman'];
                    $isi = $item['isi_pengumuman'];
                    $penting = in_array($item['is_penting'], [true, 1, '1', 't', 'true'], true);
                    $ringkas = pengumuman_ringkas($isi);
                    $adaDetail = str_contains($isi, "\n") || $ringkas !== preg_replace('/\s+/u', ' ', trim($isi));
                    ?>
                    <article id="news-<?= e($id) ?>" data-news-card
                             data-important="<?= $penting ? 'true' : 'false' ?>"
                             data-swipe-actions="news" data-pin-key="news-<?= e($id) ?>" class="flex min-w-0">
                        <div class="<?= e($newsPanel) ?> min-w-0 flex-1 break-words p-4 sm:p-7">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-xs text-[#57534E] md:text-sm dark:text-stone-400">
                                    <?= e(tr('Oleh')) ?> <?= e($item['penulis']) ?>
                                </p>
                                <div class="ml-auto flex items-center gap-2">
                                    <?php if ($penting): ?>
                                        <span class="tag bg-[#FFFBEB] text-[#A16207] dark:bg-amber-300/10 dark:text-amber-200">
                                            <?= icon('bell', 'size-3') ?> <?= e(tr('Penting')) ?>
                                        </span>
                                    <?php endif; ?>
                                        <button type="button" data-swipe-toggle hidden aria-controls="news-actions-<?= e($id) ?>"
                                                aria-expanded="false" aria-label="Aksi pengumuman <?= e($item['judul']) ?>" class="swipe-toggle">
                                            <?= icon('chevron', 'size-4 rotate-180') ?>
                                        </button>
                                </div>
                            </div>

                            <h2 class="mt-3 text-xl font-semibold tracking-tight"><?= e($item['judul']) ?></h2>
                            <p class="mt-2 text-sm leading-6 text-[#57534E] dark:text-stone-400"><?= e($ringkas) ?></p>

                            <?php if ($adaDetail): ?>
                                <details data-animated-detail class="group/news-detail mt-2" <?= $bukaId === (string) $id ? 'open' : '' ?>>
                                    <summary class="flex min-h-11 w-fit cursor-pointer items-center gap-2 text-xs font-semibold text-[#365314] md:text-sm dark:text-lime-300">
                                        <span class="group-open/news-detail:hidden"><?= e(tr('Baca selengkapnya')) ?></span>
                                        <span class="hidden group-open/news-detail:inline"><?= e(tr('tutup detail')) ?></span>
                                        <?= icon('chevron', 'details-arrow size-3 transition-transform') ?>
                                    </summary>
                                    <div class="whitespace-pre-line text-sm leading-7 text-[#57534E] dark:text-stone-300"><?= e($isi) ?></div>
                                </details>
                            <?php endif; ?>

                            <footer class="mt-4 flex flex-col gap-3 border-t border-[#D6D3D1] pt-3 lg:flex-row lg:items-center lg:justify-between dark:border-stone-800">
                                <span class="text-xs text-[#57534E] md:text-sm dark:text-stone-400">
                                    <?= e(date_id($item['tanggal'])) ?>
                                </span>

                            </footer>
                        </div>

                            <div id="news-actions-<?= e($id) ?>" data-swipe-panel role="group" aria-label="<?= e(tr('Aksi pengumuman')) ?>">
                                <div data-swipe-panel-body class="<?= e($newsPanel) ?> flex flex-col justify-center gap-1 p-1 text-xs font-medium">
                                    <?php require __DIR__ . '/../components/swipe-pin.php'; ?>
                                    <?php if ($isAdmin && $user['class_active']): ?>
                                    <form action="<?= e(url('pengumuman')) ?>" method="POST">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="aksi" value="arsipkan">
                                        <input type="hidden" name="id_pengumuman" value="<?= e($id) ?>">
                                        <button type="submit"
                                                class="flex min-h-11 w-full items-center gap-1.5 rounded-xl px-2 text-[#365314] hover:bg-[#ECFCCB] dark:text-lime-300 dark:hover:bg-lime-400/10">
                                            <?= icon('archive', 'size-4 shrink-0') ?>
                                            <span><?= e(tr('Arsipkan')) ?></span>
                                        </button>
                                    </form>
                                    <a href="<?= e(url('admin/pengumuman', ['id' => $id])) ?>"
                                       class="flex min-h-11 w-full items-center gap-1.5 rounded-xl px-2 text-[#57534E] hover:bg-[#EEECE9] dark:text-stone-300 dark:hover:bg-stone-800">
                                        <?= icon('edit', 'size-4 shrink-0') ?> <span>Edit</span>
                                    </a>

                                    <form action="<?= e(url('pengumuman')) ?>" method="POST" class="min-w-0"
                                          onsubmit="return confirm('Hapus pengumuman ini secara permanen untuk seluruh kelas?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="aksi" value="hapus">
                                        <input type="hidden" name="id_pengumuman" value="<?= e($id) ?>">
                                        <button type="submit"
                                                class="flex min-h-11 w-full items-center gap-1.5 rounded-xl px-2 text-red-700 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-400/10">
                                            <?= icon('trash', 'size-4 shrink-0') ?> <span><?= e(tr('Hapus')) ?></span>
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                    </article>
                <?php endforeach; ?>

                <div id="news-empty" hidden
                     data-has-news="<?= $pengumuman !== [] && $galatMuat === '' ? 'true' : 'false' ?>"
                     class="<?= e($newsPanel) ?> px-6 py-14 text-center">
                    <h2 class="text-lg font-semibold"><?= e(tr('Belum ada pengumuman untuk filter ini.')) ?></h2>
                    <button type="button" data-news-reset
                            class="mt-5 inline-flex min-h-11 items-center justify-center rounded-2xl bg-[#EEECE9] px-5 py-3 text-sm font-bold text-[#1C1917] transition hover:bg-[#D6D3D1] dark:bg-stone-800 dark:text-stone-200 dark:hover:bg-stone-700">
                        <?= e(tr('Lihat semua')) ?>
                    </button>
                </div>
            </div>
        </main>
    </div>
    <?php require __DIR__ . '/../components/dock.php'; ?>
</body>
</html>