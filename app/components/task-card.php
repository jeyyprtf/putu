<?php
$deadline = task_deadline_at($task);
$deadlineLabel = deadline_label($task);
$tugasPribadi = $task['sumber'] === 'pribadi';
$bisaKelolaTugas = $bisaUbahTugas && ($tugasPribadi || $isAdmin);
$controlId = $tugasPribadi ? 'pribadi-' . $task['id'] : (string) $task['id'];
?>
<article
    <?= $bisaKelolaTugas ? 'data-task-swipe' : '' ?>
    class="<?= $bisaKelolaTugas ? 'flex min-w-0 gap-2 [touch-action:pan-y_pinch-zoom]' : '' ?>"
    data-task-card
    data-task-scope="<?= e($task['sumber']) ?>"
    data-task-id="<?= e($task['id']) ?>"
    data-course="<?= e($task['course'] ?? '') ?>"
    data-deadline="<?= e($task['deadline'] ?? '') ?>"
    data-deadline-at="<?= e($deadline?->format('Y-m-d\TH:i:s.vP') ?? '') ?>"
    data-status="<?= e($task['status']) ?>"
>
    <div class="rounded-3xl border border-[#D6D3D1] bg-white p-4 text-[#1C1917] sm:p-6 dark:border-stone-800 dark:bg-stone-900 dark:text-stone-100
                <?= $bisaKelolaTugas ? 'min-w-0 flex-1' : '' ?>">
        <div class="mb-1 flex min-h-8 items-center justify-between gap-2">
            <?php require __DIR__ . '/task-source-badge.php'; ?>
            <?php if ($bisaKelolaTugas): ?>
                <button type="button" data-task-more aria-controls="task-actions-<?= e($controlId) ?>"
                        aria-expanded="false" aria-label="Aksi tugas <?= e($task['title']) ?>"
                        class="grid size-11 shrink-0 place-items-center rounded-full text-[#57534E] hover:bg-stone-100 dark:text-stone-300 dark:hover:bg-stone-800">
                    <?= icon('more', 'size-5') ?>
                </button>
            <?php endif; ?>
        </div>
        <div class="flex items-center justify-between gap-3">
            <p class="min-w-0 break-words text-xs leading-5 text-[#57534E] dark:text-stone-400">
                <span class="font-medium text-[#1C1917] dark:text-stone-200"><?= e($task['course'] ?? '-') ?></span>
                <span aria-hidden="true"> · </span><?= e($task['type'] ?? '-') ?>
            </p>
            <div class="flex shrink-0 items-center gap-1 sm:gap-2">
                <?php if ($bisaUbahTugas): ?>
                    <form action="<?= e(url('tugas')) ?>" method="POST" data-task-archive-form
                          <?= $task['status'] !== 'done' ? 'hidden' : '' ?>>
                        <?= csrf_field() ?>
                        <input type="hidden" name="aksi" value="arsipkan">
                        <input type="hidden" name="id_tugas" value="<?= e($task['id']) ?>">
                        <input type="hidden" name="sumber" value="<?= e($task['sumber']) ?>">
                        <button type="submit"
                                class="inline-flex min-h-11 items-center rounded-full px-2 text-xs font-semibold text-[#365314] hover:bg-[#ECFCCB] dark:text-lime-300 dark:hover:bg-lime-400/10">
                            Arsipkan
                        </button>
                    </form>
                <?php endif; ?>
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

        <details class="mt-2" <?= !$tugasPribadi && ($_GET['task'] ?? '') === (string) $task['id'] ? 'open' : '' ?>>
            <summary class="flex min-h-11 items-start justify-between gap-4">
                <h2 class="min-w-0 break-words text-lg font-semibold leading-7 tracking-tight">
                    <?= e($task['title']) ?>
                </h2>
                <span class="details-arrow mt-1 shrink-0 text-[#57534E] transition-transform dark:text-stone-400">
                    <?= icon('chevron', 'size-4') ?>
                </span>
            </summary>
            <p class="mt-2 whitespace-pre-wrap break-words text-sm leading-6 text-[#57534E] dark:text-stone-400"><?= e($task['description'] ?? '-') ?></p>
            <?php if (!$tugasPribadi): ?>
                <p class="mt-2 text-xs leading-5 text-[#57534E] dark:text-stone-400">
                    Menandai selesai mencatat progres pribadi. Pengumpulan tetap melalui LMS.
                </p>
            <?php endif; ?>
        </details>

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
                    Status tugas <?= e($task['title']) ?>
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
                            Belum dikerjakan
                        </option>
                        <option value="doing" <?= $task['status'] === 'doing' ? 'selected' : '' ?>>
                            Sedang dikerjakan
                        </option>
                        <option value="done" <?= $task['status'] === 'done' ? 'selected' : '' ?>>
                            Selesai
                        </option>
                    </select>
                    <span aria-hidden="true" class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-[#57534E] dark:text-stone-400">
                        <?= icon('chevron', 'size-4 rotate-90') ?>
                    </span>
                </div>

                <button type="submit" data-task-save <?= $bisaUbahTugas ? '' : 'disabled' ?> class="inline-flex min-h-11 items-center justify-center rounded-4xl bg-[#EEECE9] px-4 text-xs font-bold text-[#1C1917] transition hover:bg-[#D6D3D1] dark:bg-stone-800 dark:text-stone-200 dark:hover:bg-stone-700">
                    Simpan
                </button>
                <span id="task-save-<?= e($controlId) ?>" data-task-save-feedback hidden
                      class="text-xs text-[#57534E] data-[state=error]:text-[#B91C1C] dark:text-stone-400 dark:data-[state=error]:text-red-300"></span>
            </form>
        </div>
    </div>
    <?php if ($bisaKelolaTugas): ?>
        <?php
        $editPage = $tugasPribadi ? 'tugas-pribadi' : 'admin/tugas';
        $hapusPage = $tugasPribadi ? 'tugas' : 'admin/tugas';
        $hapusAksi = $tugasPribadi ? 'hapus-pribadi' : 'nonaktifkan';
        $hapusPesan = $tugasPribadi
            ? 'Hapus tugas pribadi ini secara permanen?'
            : 'Yakin ingin menonaktifkan tugas ini? Tugas akan disembunyikan dari daftar.';
        ?>
        <div id="task-actions-<?= e($controlId) ?>" data-task-actions role="group" aria-label="Aksi tugas" hidden
             class="flex w-14 shrink-0 flex-col sm:w-16 items-center justify-center gap-2 rounded-3xl border border-[#D6D3D1] bg-white px-1 py-3 dark:border-stone-800 dark:bg-stone-900">
            <button type="button" aria-label="Bintang belum tersedia" disabled
                    class="grid size-11 place-items-center rounded-full text-stone-500 opacity-50 dark:text-stone-400">
                <?= icon('star', 'size-4') ?>
            </button>
            <a href="<?= e(url($editPage, ['edit' => $task['id']])) ?>" aria-label="Edit tugas"
               class="grid size-11 place-items-center rounded-full text-[#57534E] hover:bg-stone-100 dark:text-stone-300 dark:hover:bg-stone-800">
                <?= icon('edit', 'size-4') ?>
            </a>
            <form action="<?= e(url($hapusPage)) ?>" method="POST"
                  onsubmit="return confirm('<?= e($hapusPesan) ?>');">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="<?= e($hapusAksi) ?>">
                <?php if ($tugasPribadi): ?>
                    <input type="hidden" name="sumber" value="pribadi">
                <?php endif; ?>
                <input type="hidden" name="id_tugas" value="<?= e($task['id']) ?>">
                <button type="submit" aria-label="Hapus tugas"
                        class="grid size-11 place-items-center rounded-full text-red-700 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-400/10">
                    <?= icon('trash', 'size-4') ?>
                </button>
            </form>
        </div>
    <?php endif; ?>
</article>
