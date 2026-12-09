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

$sidebarLinkClass = 'flex min-h-11 items-center gap-3 rounded-xl px-4 py-3 text-sm text-[#57534E] hover:bg-[#EEECE9] hover:text-[#1C1917]'
    . ' aria-[current=page]:bg-[#ECFCCB] aria-[current=page]:font-semibold aria-[current=page]:text-[#1E240E]'
    . ' dark:text-stone-400 dark:hover:bg-stone-800 dark:hover:text-stone-100'
    . ' dark:aria-[current=page]:bg-lime-400/12 dark:aria-[current=page]:text-lime-200';
?>
<aside class="fixed inset-y-3 left-3 z-40 hidden w-60 flex-col overflow-y-auto rounded-3xl border border-[#D6D3D1] bg-white p-5 text-[#1C1917] lg:flex dark:border-stone-800 dark:bg-stone-900/60 dark:text-stone-100">
    <?php require_once __DIR__ . '/plan-badge.php'; ?>

    <div class="flex min-w-0 items-center justify-between gap-2 px-2 py-2">
        <a href="<?= e(url()) ?>" class="shrink-0" aria-label="<?= e(tr('PUTU beranda')) ?>">
            <span class="text-3xl font-extrabold tracking-tighter">
                putu<span class="text-[#7CCF00] dark:text-lime-500">.</span>
            </span>
        </a>

        <?php plan_badge($user ?? $currentUser ?? []); ?>
    </div>

    <div class="mt-6 flex items-center gap-3 rounded-3xl border border-[#D6D3D1] bg-[#F5F5F4] p-3 dark:border-stone-800 dark:bg-stone-950/50">
        <span class="text-[#4F8A00] dark:text-lime-300"><?= icon('book') ?></span>
        <div>
            <p class="text-xs font-semibold leading-5"><?= e($profile['kelas']) ?></p>
            <p class="text-xs text-[#57534E] dark:text-stone-400"><?= e(tr($profile['role'])) ?></p>
        </div>
    </div>
    <p class="mt-7 mb-3 px-3 text-[10px] font-semibold uppercase tracking-widest text-[#57534E] dark:text-stone-500">
        Workspace
    </p>
    <nav aria-label="<?= e(tr('Navigasi utama')) ?>" class="space-y-2">
        <a href="<?= e(url('dashboard')) ?>" class="<?= e($sidebarLinkClass) ?>" <?= $page === 'dashboard' ? 'aria-current="page"' : '' ?>>
            <?= icon('grid') ?><span><?= e(tr('Ringkasan')) ?></span>
        </a>
        <a href="<?= e(url('tugas')) ?>" class="<?= e($sidebarLinkClass) ?>" <?= $page === 'tugas' ? 'aria-current="page"' : '' ?>>
            <?= icon('tasks') ?><span><?= e(tr('Daftar Tugas')) ?></span>
            <?php if ($sidebarJumlahTugas !== null): ?>
                <span data-sidebar-task-count class="ml-auto text-xs"><?= (int) $sidebarJumlahTugas ?></span>
            <?php endif; ?>
        </a>
        <a href="<?= e(url('jadwal')) ?>" class="<?= e($sidebarLinkClass) ?>" <?= $page === 'jadwal' ? 'aria-current="page"' : '' ?>>
            <?= icon('calendar') ?><span><?= e(tr('Jadwal')) ?></span>
        </a>
        <a href="<?= e(url('pengaturan')) ?>" class="<?= e($sidebarLinkClass) ?>" <?= $page === 'pengaturan' ? 'aria-current="page"' : '' ?>>
            <?= icon('settings') ?><span><?= e(tr('Pengaturan')) ?></span>
        </a>
    </nav>
    <?php require_once __DIR__ . '/settings-menu.php'; ?>
    <div class="mt-auto pt-6">
        <button type="button" popovertarget="workspace-more" class="settings-row more-trigger">
            <?= icon('more') ?><span><?= e(tr('Lainnya')) ?></span><?= icon('chevron', 'size-4') ?>
        </button>
        <div popover="auto" id="workspace-more" class="workspace-more">
            <a href="<?= e(settings_url('akun')) ?>" class="settings-row">
                <b class="settings-avatar"><?= e($profile['initial']) ?></b>
                <span><strong><?= e($profile['name']) ?></strong><small><?= empty($user['plus_until']) ? 'Trial' : 'putu. Plus' ?></small></span>
                <?= icon('chevron', 'size-4') ?>
            </a>
            <div class="menu-group">
                <?php settings_row(settings_plan_link($user));
                settings_row(['sparkles','Personalisasi Putu AI',settings_url('pai')]);
                settings_row(['user','Profil',settings_url('akun')]);
                settings_row(['settings','Pengaturan',url('pengaturan')]); ?>
            </div>
            <div class="menu-group">
                <p class="menu-caption"><?= e(tr('Kelas')) ?></p>
                <?php foreach (settings_groups($user)['Kelas'] as $item) settings_row($item); ?>
            </div>
            <div class="menu-group"><?php settings_help(); ?></div>
        </div>
    </div>
</aside>
<?php
require_once __DIR__ . '/logout-confirm.php';
require_once __DIR__ . '/quick-guide.php';
?>
