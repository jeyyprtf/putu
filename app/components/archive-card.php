<?php
$archiveId = (string) ($arsipTugas ? $item['id'] : $item['id_pengumuman']);
$archiveTitle = $arsipTugas ? $item['title'] : $item['judul'];
$tugasPribadi = $arsipTugas && $item['sumber'] === 'pribadi';
$archiveDetail = $arsipTugas ? ($item['description'] ?? ($tugasPribadi ? '-' : '')) : $item['isi_pengumuman'];
$archiveMeta = $arsipTugas ? ($item['course'] ?? '-') : date_id($item['tanggal'], true);
$archiveControlId = 'archive-actions-' . ($tugasPribadi ? 'pribadi-' : '') . $archiveId;
?>
<article <?= $bisaPulihkan ? 'data-swipe-actions="archive"' : '' ?> class="flex min-w-0">
    <div class="min-w-0 flex-1 rounded-3xl border border-[#D6D3D1] bg-white p-4 sm:p-6 dark:border-stone-800 dark:bg-stone-900">
        <?php if ($arsipTugas): ?>
            <div class="mb-1"><?php require __DIR__ . '/task-source-badge.php'; ?></div>
        <?php endif; ?>
        <p class="break-words text-xs font-medium text-[#57534E] dark:text-stone-400"><?= e($archiveMeta) ?></p>

        <div class="mt-2 flex items-start gap-2">
            <?php if (trim($archiveDetail) !== ''): ?>
                <details data-animated-detail class="group/archive-detail min-w-0 flex-1">
                    <summary class="min-h-11 cursor-pointer list-none rounded-md [&::-webkit-details-marker]:hidden">
                        <h2 class="break-words text-lg font-semibold tracking-tight"><?= e($archiveTitle) ?></h2>
                        <span class="block text-xs leading-5 text-[#57534E] group-open/archive-detail:hidden dark:text-stone-400"><?= e(tr('liat detail...')) ?></span>
                        <span class="hidden text-xs leading-5 text-[#57534E] group-open/archive-detail:block dark:text-stone-400"><?= e(tr('tutup detail')) ?></span>
                    </summary>
                    <p class="mt-2 whitespace-pre-wrap break-words text-sm leading-6 text-[#57534E] dark:text-stone-400"><?= e($archiveDetail) ?></p>
                </details>
            <?php else: ?>
                <h2 class="min-w-0 flex-1 break-words text-lg font-semibold tracking-tight"><?= e($archiveTitle) ?></h2>
            <?php endif; ?>

            <?php if ($bisaPulihkan): ?>
                <button type="button" data-swipe-toggle hidden aria-controls="<?= e($archiveControlId) ?>"
                        aria-expanded="false" aria-label="<?= e(tr('Aksi arsip') . ' ' . $archiveTitle) ?>" class="swipe-toggle">
                    <?= icon('chevron', 'size-4 rotate-180') ?>
                </button>
            <?php endif; ?>
        </div>

        <?php if ($arsipTugas): ?>
            <?php $archiveDeadline = task_deadline_at($item); ?>
            <div class="mt-3 flex items-center gap-2 border-t border-[#D6D3D1] pt-3 text-xs text-[#57534E] dark:border-stone-800 dark:text-stone-400">
                <?= icon('calendar', 'size-4') ?>
                <?php if ($archiveDeadline !== null): ?>
                    <time datetime="<?= e($archiveDeadline->format(DateTimeInterface::ATOM)) ?>"><?= e(task_deadline_text($archiveDeadline)) ?></time>
                <?php else: ?>
                    <span>-</span>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($bisaPulihkan): ?>
        <div id="<?= e($archiveControlId) ?>" data-swipe-panel role="group" aria-label="<?= e(tr('Aksi arsip')) ?>">
            <div data-swipe-panel-body class="flex flex-col justify-center rounded-3xl border border-[#D6D3D1] bg-white p-1 text-xs font-medium dark:border-stone-800 dark:bg-stone-900">
                <form action="<?= e($tabUrl) ?>" method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="aksi" value="pulihkan">
                    <input type="hidden" name="id" value="<?= e($archiveId) ?>">
                    <?php if ($arsipTugas): ?>
                        <input type="hidden" name="sumber" value="<?= e($item['sumber']) ?>">
                    <?php endif; ?>
                    <button type="submit" class="flex min-h-11 w-full items-center gap-1.5 rounded-xl px-2 text-[#365314] hover:bg-[#ECFCCB] dark:text-lime-300 dark:hover:bg-lime-400/10">
                        <?= icon('cycle', 'size-4 shrink-0') ?>
                        <span><?= e(tr('Pulihkan')) ?></span>
                    </button>
                </form>
            </div>
        </div>
    <?php endif; ?>
</article>
