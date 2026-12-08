<?php
/**
 * Identitas paket untuk sidebar dan navbar.
 *
 * Sidebar:
 * - Trial: pita di sudut kanan atas sidebar.
 * - Plus: badge di samping logo.
 *
 * Navbar mobile:
 * - Trial: pita di sudut kiri atas navbar.
 * - Plus: badge di samping logo.
 */
function plan_badge(array $badgeUser, string $placement): void
{
    if ((int) ($badgeUser['id_kelas'] ?? 0) < 1) {
        return;
    }

    $isPlus = !empty($badgeUser['plus_until']);
    ?>

    <?php if ($isPlus): ?>
        <a
            href="<?= e(url('pengaturan')) ?>#paket"
            class="inline-flex shrink-0 items-center gap-1 rounded-full border border-lime-500/40 bg-lime-50 py-0.5 pl-1 pr-2.5 text-[#365314] no-underline transition hover:border-lime-600/60 hover:bg-lime-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-lime-500 dark:border-lime-400/35 dark:bg-lime-400/10 dark:text-lime-200 dark:hover:border-lime-400/60 dark:hover:bg-lime-400/20"
            aria-label="Paket kelas Plus. Lihat detail paket"
        >
            <svg
                aria-hidden="true"
                viewBox="0 0 40 40"
                class="size-6 shrink-0 text-[#65A30D] dark:text-lime-300"
                fill="none"
            >
                <g stroke="currentColor" stroke-width="0.7" opacity="0.55">
                    <ellipse cx="20" cy="20" rx="16" ry="6" transform="rotate(-45 20 20)"/>
                    <ellipse cx="20" cy="20" rx="16" ry="6" transform="rotate(-25 20 20)"/>
                    <ellipse cx="20" cy="20" rx="16" ry="6" transform="rotate(-5 20 20)"/>
                    <ellipse cx="20" cy="20" rx="16" ry="6" transform="rotate(15 20 20)"/>
                    <ellipse cx="20" cy="20" rx="16" ry="6" transform="rotate(35 20 20)"/>
                </g>

                <path
                    fill="currentColor"
                    d="M20 7C20.8 15.2 24.8 19.2 33 20C24.8 20.8 20.8 24.8 20 33C19.2 24.8 15.2 20.8 7 20C15.2 19.2 19.2 15.2 20 7Z"
                />
            </svg>

            <span class="text-sm font-semibold italic tracking-tight">
                Plus
            </span>
        </a>

    <?php elseif ($placement === 'sidebar'): ?>
        <a
            href="<?= e(url('pengaturan')) ?>#paket"
            class="absolute right-0 top-0 z-10 block size-20 overflow-hidden rounded-tr-3xl"
            aria-label="Paket kelas Trial. Lihat detail paket"
        >
            <span
                aria-hidden="true"
                class="absolute right-[-27px] top-[15px] w-28 rotate-45 bg-stone-700 py-1 text-center text-[10px] font-bold uppercase tracking-widest text-white dark:bg-stone-600"
            >
                Trial
            </span>
        </a>

    <?php else: ?>
        <a
            href="<?= e(url('pengaturan')) ?>#paket"
            class="absolute left-0 top-0 z-10 block size-16 overflow-hidden"
            aria-label="Paket kelas Trial. Lihat detail paket"
        >
            <span
                aria-hidden="true"
                class="absolute left-[-25px] top-[12px] w-24 -rotate-45 bg-stone-700 py-1 text-center text-[9px] font-bold uppercase tracking-widest text-white dark:bg-stone-600"
            >
                Trial
            </span>
        </a>
    <?php endif; ?>

    <?php
}