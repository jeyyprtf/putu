<?php
$archiveId = (string) ($arsipTugas ? $item['id'] : $item['id_pengumuman']);
$archiveTitle = $arsipTugas ? $item['title'] : $item['judul'];
$tugasPribadi = $arsipTugas && $item['sumber'] === 'pribadi';
$archiveDetail = $arsipTugas ? ($item['description'] ?? ($tugasPribadi ? '-' : '')) : $item['isi_pengumuman'];
$archiveMeta = $arsipTugas ? ($item['course'] ?? '-') : date_id($item['tanggal'], true);
?>
<article class="rounded-3xl border border-[#D6D3D1] bg-white p-4 sm:p-6 dark:border-stone-800 dark:bg-stone-900">
    <?php if ($arsipTugas): ?>
        <?php require __DIR__ . '/task-source-badge.php'; ?>
    <?php endif; ?>
    <div class="flex items-center justify-between gap-3">
        <p class="min-w-0 break-words text-xs font-medium text-[#57534E] dark:text-stone-400"><?= e($archiveMeta) ?></p>
        <?php if ($bisaPulihkan): ?>
            <form action="<?= e($tabUrl) ?>" method="POST" class="shrink-0">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="pulihkan">
                <input type="hidden" name="id" value="<?= e($archiveId) ?>">
                <?php if ($arsipTugas): ?>
                    <input type="hidden" name="sumber" value="<?= e($item['sumber']) ?>">
                <?php endif; ?>
                <button type="submit"
                        class="inline-flex min-h-11 items-center rounded-full px-3 text-xs font-semibold text-[#365314] hover:bg-[#ECFCCB] dark:text-lime-300 dark:hover:bg-lime-400/10">
                    <?= e(tr('Pulihkan')) ?>
                </button>
            </form>
        <?php endif; ?>
    </div>

    <?php if (trim($archiveDetail) !== ''): ?>
        <details class="mt-2">
            <summary class="flex min-h-11 cursor-pointer items-start justify-between gap-4 [&::-webkit-details-marker]:hidden">
                <h2 class="min-w-0 break-words text-lg font-semibold tracking-tight"><?= e($archiveTitle) ?></h2>
                <span class="details-arrow mt-1 shrink-0 text-[#57534E] transition-transform dark:text-stone-400">
                    <?= icon('chevron', 'size-4') ?>
                </span>
            </summary>
            <p class="whitespace-pre-wrap break-words text-sm leading-6 text-[#57534E] dark:text-stone-400"><?= e($archiveDetail) ?></p>
        </details>
    <?php else: ?>
        <h2 class="mt-2 break-words text-lg font-semibold tracking-tight"><?= e($archiveTitle) ?></h2>
    <?php endif; ?>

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
</article>
