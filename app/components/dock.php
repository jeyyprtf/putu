<?php
$dockTabs = [
    ['route' => 'dashboard',  'icon' => 'grid',     'label' => 'Ringkasan'],
    ['route' => 'tugas',      'icon' => 'tasks',    'label' => 'Tugas saya'],
    ['route' => 'jadwal',     'icon' => 'calendar', 'label' => 'Jadwal'],
    ['route' => 'pengumuman', 'icon' => 'megaphone',     'label' => 'Pengumuman'],
];

?>

<nav
    aria-label="<?= e(tr('Navigasi utama mobile')) ?>"
    class="group/dock fixed inset-x-3 bottom-[calc(0.75rem_+_env(safe-area-inset-bottom,0px))]
           z-40 mx-auto max-w-sm rounded-4xl border border-[#D6D3D1]
           bg-white/95 shadow-2xl backdrop-blur-xl lg:hidden
           dark:border-stone-700/60 dark:bg-stone-900/95"
>
    <div class="mx-auto grid h-16 max-w-lg grid-cols-5 items-center px-1">
        <?php foreach ($dockTabs as $tab): ?>
            <a
                href="<?= e(url($tab['route'])) ?>"
                aria-label="<?= e(tr($tab['label'])) ?>"
                <?= $page === $tab['route'] ? 'aria-current="page"' : '' ?>
                class="group/tab flex min-h-11 min-w-0 flex-col items-center justify-center gap-1
                       rounded-xl text-[#57534E] aria-[current=page]:font-semibold
                       aria-[current=page]:text-[#365314]
                       dark:text-stone-400 dark:aria-[current=page]:text-lime-400"
            >
                <span
                    aria-hidden="true"
                    class="grid h-12 w-15 place-items-center rounded-full
                           group-aria-[current=page]/tab:bg-[#ECFCCB]
                           dark:group-aria-[current=page]/tab:bg-lime-500/15"
                >
                    <?= icon($tab['icon'], 'size-5') ?>
                </span>
            </a>
        <?php endforeach; ?>

        <a href="<?= e(url('pengaturan')) ?>" class="settings-dock-more flex min-h-11 items-center justify-center" aria-label="<?= e(tr('Lainnya')) ?>">
            <?= icon('more') ?>
        </a>
    </div>
</nav>
