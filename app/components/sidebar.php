<?php
$sidebarJumlahTugas = null;
$sidebarIdUser = (int) ($user['id_user'] ?? 0);
$sidebarIdKelas = (int) ($user['id_kelas'] ?? 0);

if ($sidebarIdUser > 0 && $sidebarIdKelas > 0) {
    try {
        $sidebarJumlahTugas = tugas_jumlah_aktif($sidebarIdUser, $sidebarIdKelas);
    } catch (Throwable $e) {
        error_log('[sidebar:tugas] ' . $e->getMessage());
    }
}

$sidebarIsAdmin = ($user['role'] ?? '') === 'admin';
$sidebarAdminAktif = $sidebarIsAdmin && ($page === 'admin' || str_starts_with($page, 'admin/'));
$sidebarLainnyaAktif = in_array($page, ['anggota', 'pengaturan', 'arsip'], true) || $sidebarAdminAktif;

$sidebarLinkClass = 'flex min-h-11 items-center gap-3 rounded-xl px-4 py-3 text-sm text-[#57534E] hover:bg-[#EEECE9] hover:text-[#1C1917]'
    . ' aria-[current=page]:bg-[#ECFCCB] aria-[current=page]:font-semibold aria-[current=page]:text-[#1E240E]'
    . ' dark:text-stone-400 dark:hover:bg-stone-800 dark:hover:text-stone-100'
    . ' dark:aria-[current=page]:bg-lime-400/12 dark:aria-[current=page]:text-lime-200';
?>
<aside class="fixed inset-y-3 left-3 z-40 hidden w-60 flex-col overflow-y-auto rounded-3xl border border-[#D6D3D1] bg-white p-5 text-[#1C1917] lg:flex dark:border-stone-800 dark:bg-stone-900/60 dark:text-stone-100">
    <?php require_once __DIR__ . '/plan-badge.php'; ?>

    <div class="flex min-w-0 items-center justify-between gap-2 px-2 py-2">
        <a href="<?= e(url()) ?>" class="shrink-0" aria-label="PUTU beranda">
            <span class="text-3xl font-extrabold tracking-tighter">
                putu<span class="text-[#7CCF00] dark:text-lime-500">.</span>
            </span>
        </a>

        <?php plan_badge($user ?? $currentUser ?? [], 'sidebar'); ?>
    </div>

    <div class="mt-6 flex items-center gap-3 rounded-3xl border border-[#D6D3D1] bg-[#F5F5F4] p-3 dark:border-stone-800 dark:bg-stone-950/50">
        <span class="text-[#4F8A00] dark:text-lime-300"><?= icon('book') ?></span>
        <div>
            <p class="text-xs font-semibold leading-5"><?= e($profile['kelas']) ?></p>
            <p class="text-xs text-[#57534E] dark:text-stone-400"><?= e($profile['role']) ?></p>
        </div>
    </div>
    <p class="mt-7 mb-3 px-3 text-[10px] font-semibold uppercase tracking-widest text-[#57534E] dark:text-stone-500">
        Workspace
    </p>
    <nav aria-label="Navigasi utama" class="space-y-2">
        <a href="<?= e(url('dashboard')) ?>" class="<?= e($sidebarLinkClass) ?>" <?= $page === 'dashboard' ? 'aria-current="page"' : '' ?>>
            <?= icon('grid') ?><span>Ringkasan</span>
        </a>
        <a href="<?= e(url('tugas')) ?>" class="<?= e($sidebarLinkClass) ?>" <?= $page === 'tugas' ? 'aria-current="page"' : '' ?>>
            <?= icon('tasks') ?><span>Daftar Tugas</span>
            <?php if ($sidebarJumlahTugas !== null): ?>
                <span data-sidebar-task-count class="ml-auto text-xs"><?= (int) $sidebarJumlahTugas ?></span>
            <?php endif; ?>
        </a>
        <a href="<?= e(url('jadwal')) ?>" class="<?= e($sidebarLinkClass) ?>" <?= $page === 'jadwal' ? 'aria-current="page"' : '' ?>>
            <?= icon('calendar') ?><span>Jadwal</span>
        </a>
        <a href="<?= e(url('pengumuman')) ?>" class="<?= e($sidebarLinkClass) ?>" <?= $page === 'pengumuman' ? 'aria-current="page"' : '' ?>>
            <?= icon('bell') ?><span>Pengumuman</span>
        </a>
        <details <?= $sidebarLainnyaAktif ? 'open' : '' ?>>
            <summary class="<?= e($sidebarLinkClass) ?> cursor-pointer list-none [&::-webkit-details-marker]:hidden">
                <span aria-hidden="true" class="inline-flex size-5 items-center justify-center text-xl leading-none">⋮</span>
                <span>Lainnya</span>
            </summary>
            <div class="mt-2 space-y-1 rounded-2xl bg-[#EEECE9] p-2 dark:bg-stone-950/80">
                <a href="<?= e(url('arsip')) ?>" class="<?= e($sidebarLinkClass) ?>" <?= $page === 'arsip' ? 'aria-current="page"' : '' ?>>
                    <?= icon('archive') ?><span>Arsip</span>
                </a>
                <a href="<?= e(url('anggota')) ?>" class="<?= e($sidebarLinkClass) ?>" <?= $page === 'anggota' ? 'aria-current="page"' : '' ?>>
                    <?= icon('users') ?><span>Anggota kelas</span>
                </a>
                <a href="<?= e(url('pengaturan')) ?>" class="<?= e($sidebarLinkClass) ?>" <?= $page === 'pengaturan' ? 'aria-current="page"' : '' ?>>
                    <?= icon('user') ?><span>Profil &amp; pengaturan</span>
                </a>
                <?php if ($sidebarIsAdmin): ?>
                    <a href="<?= e(url('admin/admin')) ?>" class="<?= e($sidebarLinkClass) ?>" <?= $page === 'admin' ? 'aria-current="page"' : '' ?>>
                        <?= icon('grid') ?><span>Halaman admin</span>
                    </a>
                <?php endif; ?>
            </div>
        </details>
    </nav>
    <div class="mt-auto space-y-3 pt-8">
        <details class="rounded-3xl border border-[#D6D3D1] p-3 text-xs text-[#57534E] dark:border-stone-800 dark:text-stone-400">
            <summary class="flex min-h-6 items-center gap-2 text-[#1C1917] dark:text-stone-300">
                <?= icon('info', 'size-4') ?>Panduan singkat
            </summary>
            <p class="mt-3 leading-6">
                Pilih tugas untuk melihat detail dan ubah statusnya. Sebagian data masih contoh sementara fitur database dikerjakan bertahap.
            </p>
        </details>
        <form action="<?= e(url('logout')) ?>" method="POST" data-logout-confirm>
            <?= csrf_field() ?>
            <button type="submit" class="<?= e($sidebarLinkClass) ?> w-full text-[#B91C1C]! dark:text-red-400!">
                <?= icon('logout') ?>Keluar
            </button>
        </form>
    </div>
</aside>
<?php require_once __DIR__ . '/logout-confirm.php'; ?>