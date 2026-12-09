<?php
function plan_badge(array $badgeUser): void
{
    if (empty($badgeUser['id_kelas'])) return;
    $plus = !empty($badgeUser['plus_active']);
    ?>
    <a href="<?= e(url('pengaturan', ['panel'=>'paket'])) ?>" class="plan-pill <?= $plus ? 'is-plus' : '' ?>" aria-label="<?= e(tr('Paket kelas')) ?>">
        <?php if ($plus): ?>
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
        <?php endif; ?>
        <span><?= $plus ? 'Plus' : 'Trial' ?></span>
    </a>
    <?php
}
