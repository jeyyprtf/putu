<?php
$deadline = task_deadline_at($task);
$deadlineLabel = deadline_label($task);
$tugasPribadi = $task['sumber'] === 'pribadi';
$bisaKelolaTugas = $bisaUbahTugas && ($tugasPribadi || $isAdmin);
$controlId = $tugasPribadi ? 'pribadi-' . $task['id'] : (string) $task['id'];
?>
<article
    <?= $bisaUbahTugas ? 'data-swipe-actions="task"' : '' ?>
    class="<?= $bisaUbahTugas ? 'flex min-w-0' : '' ?>"
    data-task-card
    data-task-scope="<?= e($task['sumber']) ?>"
    data-task-id="<?= e($task['id']) ?>"
    data-course="<?= e($task['course'] ?? '') ?>"
    data-deadline="<?= e($task['deadline'] ?? '') ?>"
    data-deadline-at="<?= e($deadline?->format('Y-m-d\TH:i:s.vP') ?? '') ?>"
    data-status="<?= e($task['status']) ?>"
>
    <div class="rounded-3xl border border-[#D6D3D1] bg-white p-4 text-[#1C1917] sm:p-6 dark:border-stone-800 dark:bg-stone-900 dark:text-stone-100
                <?= $bisaUbahTugas ? 'min-w-0 flex-1' : '' ?>">
        <div class="mb-1 flex min-h-8 items-center">
            <?php require __DIR__ . '/task-source-badge.php'; ?>
        </div>
        <div class="flex items-center justify-between gap-3">
            <p class="min-w-0 break-words text-xs leading-5 text-[#57534E] dark:text-stone-400">
                <span class="font-medium text-[#1C1917] dark:text-stone-200"><?= e($task['course'] ?? '-') ?></span>
                <span aria-hidden="true"> · </span><?= e($task['type'] ?? '-') ?>
            </p>
            <div class="flex shrink-0 items-center gap-1 sm:gap-2">
                <span
                    class="tag task-deadline shrink-0"
                    data-deadline-badge
                    <?= $deadlineLabel === '-' ? 'hidden' : '' ?>
                    data-urgent="<?= in_array($deadlineLabel, ['Hari ini', 'Besok', '2 hari lagi']) ? 'true' : 'false' ?>"
                    data-late="<?= $deadlineLabel === 'Terlambat' ? 'true' : 'false' ?>"
                    data-done="<?= $task['status'] === 'done' ? 'true' : 'false' ?>"
                ><?= e($deadlineLabel) ?></span>
            </div>
        </div>

        <div class="mt-2 flex items-start gap-2">
            <details class="group/task-detail min-w-0 flex-1" <?= !$tugasPribadi && ($_GET['task'] ?? '') === (string) $task['id'] ? 'open' : '' ?>>
                <summary class="min-h-11 cursor-pointer list-none rounded-md [&::-webkit-details-marker]:hidden">
                    <h2 class="min-w-0 break-words text-lg font-semibold leading-7 tracking-tight">
                        <?= e($task['title']) ?>
                    </h2>
                    <span class="block text-xs leading-5 text-[#57534E] group-open/task-detail:hidden dark:text-stone-400"><?= e(tr('liat detail...')) ?></span>
                    <span class="hidden text-xs leading-5 text-[#57534E] group-open/task-detail:block dark:text-stone-400"><?= e(tr('tutup detail')) ?></span>
                </summary>
                <p class="mt-2 whitespace-pre-wrap break-words text-sm leading-6 text-[#57534E] dark:text-stone-400"><?= e($task['description'] ?? '-') ?></p>
                <?php if (!$tugasPribadi): ?>
                    <p class="mt-2 text-xs leading-5 text-[#57534E] dark:text-stone-400">
                        <?= e(tr('Menandai selesai mencatat progres pribadi. Pengumpulan tetap melalui LMS.')) ?>
                    </p>
                <?php endif; ?>
            </details>
            <?php if ($bisaUbahTugas): ?>
                <button type="button" data-swipe-toggle hidden aria-controls="task-actions-<?= e($controlId) ?>"
                        aria-expanded="false" aria-label="Aksi tugas <?= e($task['title']) ?>"
                        class="grid size-11 shrink-0 place-items-center rounded-full text-[#57534E] hover:bg-stone-100 dark:text-stone-300 dark:hover:bg-stone-800">
                    <?= icon('chevron', 'size-4 rotate-180') ?>
                </button>
            <?php endif; ?>
        </div>

        <div class="mt-3 flex flex-col items-stretch gap-3 border-t border-[#D6D3D1] pt-3 lg:flex-row lg:items-center dark:border-stone-800">
            <p class="flex items-center gap-2 text-xs text-[#57534E] dark:text-stone-400">
                <?= icon('calendar', 'size-4') ?>
                <?php if ($deadline !== null): ?>
                    <time datetime="<?= e($deadline->format('Y-m-d\TH:i:s.vP')) ?>"><?= e(task_deadline_text($deadline)) ?></time>
                <?php else: ?>
                    <span>-</span>
                <?php endif; ?>
            </p>

            <form action="<?= e(url('tugas')) ?>" method="POST" data-task-status-form class="flex flex-wrap items-center gap-2 lg:ml-auto">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="status">
                <input type="hidden" name="id_tugas" value="<?= e($task['id']) ?>">
                <input type="hidden" name="sumber" value="<?= e($task['sumber']) ?>">

                <label for="status-<?= e($controlId) ?>" class="sr-only">
                    <?= e(tr('Status tugas')) ?> <?= e($task['title']) ?>
                </label>
                <div class="relative min-w-0 max-w-full flex-1 lg:flex-none">
                    <select
                        id="status-<?= e($controlId) ?>"
                        name="status"
                        data-task-status
                        <?= $bisaUbahTugas ? '' : 'disabled' ?>
                        aria-describedby="task-save-<?= e($controlId) ?>"
                        class="block min-h-11 w-full appearance-none rounded-4xl border border-[#D6D3D1] bg-white py-2 pl-3 pr-9 text-xs lg:w-auto text-[#1C1917] dark:border-stone-700 dark:bg-stone-950 dark:text-stone-200"
                    >
                        <option value="todo" <?= $task['status'] === 'todo' ? 'selected' : '' ?>>
                            <?= e(tr('Belum dikerjakan')) ?>
                        </option>
                        <option value="doing" <?= $task['status'] === 'doing' ? 'selected' : '' ?>>
                            <?= e(tr('Sedang dikerjakan')) ?>
                        </option>
                        <option value="done" <?= $task['status'] === 'done' ? 'selected' : '' ?>>
                            <?= e(tr('Selesai')) ?>
                        </option>
                    </select>
                    <span aria-hidden="true" class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-[#57534E] dark:text-stone-400">
                        <?= icon('chevron', 'size-4 rotate-90') ?>
                    </span>
                </div>

                <button type="submit" data-task-save <?= $bisaUbahTugas ? '' : 'disabled' ?> class="inline-flex min-h-11 items-center justify-center rounded-4xl bg-[#EEECE9] px-4 text-xs font-bold text-[#1C1917] transition hover:bg-[#D6D3D1] dark:bg-stone-800 dark:text-stone-200 dark:hover:bg-stone-700">
                    <?= e(tr('Simpan')) ?>
                </button>
                <span id="task-save-<?= e($controlId) ?>" data-task-save-feedback hidden
                      class="text-xs text-[#57534E] data-[state=error]:text-[#B91C1C] dark:text-stone-400 dark:data-[state=error]:text-red-300"></span>
            </form>
        </div>
    </div>
    <?php if ($bisaUbahTugas): ?>
        <?php
        $editPage = $tugasPribadi ? 'tugas-pribadi' : 'admin/tugas';
        $hapusPage = $tugasPribadi ? 'tugas' : 'admin/tugas';
        $hapusAksi = $tugasPribadi ? 'hapus-pribadi' : 'nonaktifkan';
        $hapusPesan = $tugasPribadi
            ? 'Hapus tugas pribadi ini secara permanen?'
            : 'Yakin ingin menonaktifkan tugas ini? Tugas akan disembunyikan dari daftar.';
        ?>
        <div id="task-actions-<?= e($controlId) ?>" data-swipe-panel role="group" aria-label="<?= e(tr('Aksi tugas')) ?>">
            <div data-swipe-panel-body class="flex flex-col justify-center gap-1 rounded-3xl border border-[#D6D3D1] bg-white p-1 text-xs font-medium dark:border-stone-800 dark:bg-stone-900">
                <form action="<?= e(url('tugas')) ?>" method="POST" data-task-archive-form
                      <?= $task['status'] !== 'done' ? 'hidden' : '' ?>>
                    <?= csrf_field() ?>
                    <input type="hidden" name="aksi" value="arsipkan">
                    <input type="hidden" name="id_tugas" value="<?= e($task['id']) ?>">
                    <input type="hidden" name="sumber" value="<?= e($task['sumber']) ?>">
                    <button type="submit"
                            class="flex min-h-11 w-full items-center gap-1.5 rounded-xl px-2 text-[#365314] hover:bg-[#ECFCCB] dark:text-lime-300 dark:hover:bg-lime-400/10">
                        <?= icon('archive', 'size-4 shrink-0') ?>
                        <span><?= e(tr('Arsipkan')) ?></span>
                    </button>
                </form>
                <?php require __DIR__ . '/swipe-pin.php'; ?>
                <?php if ($bisaKelolaTugas): ?>
                    <a href="<?= e(url($editPage, ['edit' => $task['id']])) ?>" aria-label="<?= e(tr('Edit tugas')) ?>"
                       class="flex min-h-11 w-full items-center gap-1.5 rounded-xl px-2 text-[#57534E] hover:bg-stone-100 dark:text-stone-300 dark:hover:bg-stone-800">
                        <?= icon('edit', 'size-4 shrink-0') ?>
                        <span>Edit</span>
                    </a>
                    <form action="<?= e(url($hapusPage)) ?>" method="POST"
                          onsubmit="return confirm('<?= e($hapusPesan) ?>');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="aksi" value="<?= e($hapusAksi) ?>">
                        <?php if ($tugasPribadi): ?>
                            <input type="hidden" name="sumber" value="pribadi">
                        <?php endif; ?>
                        <input type="hidden" name="id_tugas" value="<?= e($task['id']) ?>">
                        <button type="submit" aria-label="<?= e(tr('Hapus tugas')) ?>"
                                class="flex min-h-11 w-full items-center gap-1.5 rounded-xl px-2 text-red-700 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-400/10">
                            <?= icon('trash', 'size-4 shrink-0') ?>
                            <span><?= e(tr('Hapus')) ?></span>
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</article>
