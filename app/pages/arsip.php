<?php
$page = 'arsip';
$title = 'Arsip';
require_once __DIR__ . '/../bootstrap.php';

$user = require_login();
$idUser = (int) $user['id_user'];
$kelasId = (int) $user['id_kelas'];
$isAdmin = ($user['role'] ?? '') === 'admin';
$tab = ($_GET['tab'] ?? '') === 'pengumuman' ? 'pengumuman' : 'tugas';
$arsipTugas = $tab === 'tugas';
$bisaPulihkan = $user['class_active'] && ($arsipTugas || $isAdmin);
$tabUrl = url('arsip', ['tab' => $tab]);

$error = '';
if (is_post()) {
    if (!$bisaPulihkan) {
        http_response_code(403);
        exit('Hanya admin kelas yang bisa memulihkan pengumuman.');
    }

    $id = filter_var(post_str('id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $sumber = $_POST['sumber'] ?? 'kelas';
    if (!csrf_verify()) {
        http_response_code(403);
        $error = 'Sesi form kedaluwarsa. Muat ulang halaman lalu coba lagi.';
    } elseif (post_str('aksi') !== 'pulihkan' || $id === false || ($arsipTugas && !in_array($sumber, ['kelas', 'pribadi'], true))) {
        http_response_code(422);
        $error = 'Pilihan arsip tidak valid.';
    } else {
        try {
            $berhasil = match (true) {
                !$arsipTugas => pengumuman_set_arsip($id, $kelasId, $idUser, false),
                $sumber === 'pribadi' => tugas_pribadi_set_arsip($idUser, $id, false),
                default => tugas_set_arsip($idUser, $kelasId, $id, false),
            };
            if ($berhasil) {
                redirect(url('arsip', ['tab' => $tab, 'ok' => 'pulih']));
            }
            $error = 'Arsip tidak ditemukan.';
        } catch (Throwable $e) {
            error_log('[arsip] pulihkan: ' . $e->getMessage());
            $error = 'Arsip gagal dipulihkan. Coba lagi nanti.';
        }
    }
}

$items = [];
$galatMuat = '';
try {
    if ($arsipTugas) {
        $items = array_merge(tugas_arsip_daftar($idUser, $kelasId), tugas_pribadi_daftar($idUser, $kelasId, true));
        usort($items, static fn (array $a, array $b): int => strcmp($b['diarsipkan_at'], $a['diarsipkan_at']));
    } else {
        $items = pengumuman_daftar($kelasId, true);
    }
} catch (Throwable $e) {
    error_log('[arsip] muat: ' . $e->getMessage());
    $galatMuat = 'Arsip belum bisa dimuat. Coba muat ulang halaman.';
}

$tabClass = 'filter-tab aria-[current=page]:border-[#7CCF00] aria-[current=page]:bg-[#ECFCCB] aria-[current=page]:text-[#365314]'
    . ' dark:aria-[current=page]:border-lime-500 dark:aria-[current=page]:bg-lime-500/15 dark:aria-[current=page]:text-lime-300';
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
       <main id="konten" class="workspace-content mx-auto max-w-7xl px-5 py-8 pt-4 sm:px-8 sm:pt-8 lg:px-10 lg:py-10 [color-scheme:light] dark:[color-scheme:dark]">
            <h1 class="mb-5 text-3xl font-semibold tracking-tight sm:text-4xl">
                <?= e(tr('Arsip')) ?><span class="text-[#4F8A00] dark:text-lime-300">.</span>
            </h1>
            <nav aria-label="<?= e(tr('Jenis arsip')) ?>" class="mb-4 flex flex-wrap gap-2">
                <a href="<?= e(url('arsip', ['tab' => 'tugas'])) ?>" class="<?= e($tabClass) ?>"
                   <?= $arsipTugas ? 'aria-current="page"' : '' ?>><?= e(tr('Tugas')) ?></a>
                <a href="<?= e(url('arsip', ['tab' => 'pengumuman'])) ?>" class="<?= e($tabClass) ?>"
                   <?= !$arsipTugas ? 'aria-current="page"' : '' ?>><?= e(tr('Pengumuman')) ?></a>
            </nav>

            <?php if (!is_post() && ($_GET['ok'] ?? '') === 'pulih'): ?>
                <p role="status" class="mb-4 rounded-2xl bg-[#ECFCCB] px-4 py-3 text-sm text-[#166534] dark:bg-lime-300/10 dark:text-lime-200">
                    <?= $arsipTugas ? tr('Tugas dikembalikan ke Tugas Saya.') : tr('Pengumuman dikembalikan ke daftar kelas.') ?>
                </p>
            <?php endif; ?>
            <?php foreach ([$error, $galatMuat] as $pesan): ?>
                <?php if ($pesan !== ''): ?>
                    <p role="alert" class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm text-[#B91C1C] dark:bg-red-300/10 dark:text-red-300">
                        <?= e($pesan) ?>
                    </p>
                <?php endif; ?>
            <?php endforeach; ?>

            <?php if ($items === [] && $galatMuat === ''): ?>
                <p class="panel px-5 py-10 text-center text-sm text-[#57534E] dark:text-stone-400">
                    <?= $arsipTugas ? tr('Belum ada tugas yang diarsipkan.') : tr('Belum ada pengumuman yang diarsipkan.') ?>
                </p>
            <?php endif; ?>
            <section aria-label="<?= $arsipTugas ? tr('Arsip tugas') : tr('Arsip pengumuman') ?>" class="grid gap-3 sm:gap-4">
                <?php foreach ($items as $item): ?>
                    <?php require __DIR__ . '/../components/archive-card.php'; ?>
                <?php endforeach; ?>
            </section>
        </main>
    </div>
    <?php require __DIR__ . '/../components/dock.php'; ?>
</body>
</html>
