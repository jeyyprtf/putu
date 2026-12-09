<?php
$navbarIconClass = 'inline-flex size-11 shrink-0 items-center justify-center rounded-full border border-[#D6D3D1] bg-white text-[#57534E] hover:border-[#4F8A00] hover:text-[#4F8A00] dark:border-stone-800 dark:bg-stone-900 dark:text-stone-400 dark:hover:border-stone-600 dark:hover:text-lime-300';
?>
<header class="sticky top-0 z-30 border-b border-[#D6D3D1] bg-white/90 text-[#1C1917] backdrop-blur-xl dark:border-stone-800/80 dark:bg-stone-950/90 dark:text-stone-100">
    <div class="mx-auto flex min-h-18 max-w-7xl items-center justify-between gap-3 px-5 sm:px-8 lg:px-10">
        <?php require_once __DIR__ . '/plan-badge.php'; ?>

        <div class="flex min-w-0 items-center gap-2 lg:hidden">
            <a href="<?= e(url()) ?>" class="shrink-0" aria-label="<?= e(tr('PUTU beranda')) ?>">
                <span class="text-2xl font-extrabold tracking-tighter">
                    putu<span class="text-[#7CCF00] dark:text-lime-500">.</span>
                </span>
            </a>

            <?php plan_badge($user ?? $currentUser ?? []); ?>
        </div>
        <p class="hidden text-xs text-[#57534E] lg:block dark:text-stone-400">
            Workspace <span class="mx-3 dark:text-stone-600">/</span> <span class="text-[#1C1917] dark:text-stone-200"><?= e(tr($title)) ?></span>
        </p>
        <div class="flex items-center gap-2 sm:gap-3">
            <p class="hidden text-xs text-[#57534E] sm:block dark:text-stone-400">
                <?= e(tr($days[$todayIndex])) ?>, <?= e(date_id('today', true)) ?>
            </p>
            <?php require __DIR__ . '/../components/theme-toggle.php'; ?>
            <a href="<?= e(url('pengumuman')) ?>" class="<?= e($navbarIconClass) ?> relative" aria-label="<?= e(tr('Lihat pengumuman')) ?>">
                <?= icon('bell') ?><span class="absolute top-2 right-2 size-1.5 rounded-full bg-[#7CCF00] dark:bg-lime-400"></span>
            </a>
            <a href="<?= e(url('pengaturan', ['panel'=>'akun'])) ?>" class="flex min-h-11 items-center gap-3 rounded-full hover:text-[#4F8A00] dark:hover:text-lime-200" aria-label="<?= e(tr('Buka profil dan pengaturan')) ?>" <?= $page === 'pengaturan' ? 'aria-current="page"' : '' ?>>
                <span class="flex size-10 items-center justify-center rounded-full bg-[#ECFCCB] text-sm font-semibold text-[#1E240E] dark:bg-lime-300/15 dark:text-lime-200"><?= e($profile['initial']) ?></span>
                <div class="hidden sm:block">
                    <p class="max-w-32 truncate text-xs font-semibold"><?= e($profile['name']) ?></p>
                    <p class="mt-1 text-[10px] text-[#57534E] dark:text-stone-400"><?= e(tr($profile['role'])) ?></p>
                </div>
            </a>
        </div>
    </div>
</header>
<?php if ($page !== 'pengaturan' && !empty($currentUser['id_kelas']) && in_array($currentUser['package_status'], ['grace', 'read_only', 'pending_deletion'], true)): ?>
    <p class="bg-amber-50 px-5 py-3 text-center text-sm text-amber-950 dark:bg-amber-950 dark:text-amber-100">
        <?= $currentUser['package_status'] === 'grace' ? tr('Masa aktif berakhir. Kelas masih dalam tenggat 7 hari.') : tr('Masa aktif berakhir. Data kelas hanya bisa dibaca.') ?> <a class="font-semibold underline" href="<?= e(url('pengaturan', ['panel'=>'paket'])) ?>#paket"><?= e(tr('Lihat paket kelas')) ?></a>
    </p>
<?php endif; ?>
