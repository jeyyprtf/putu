<?php
$deadline = task_deadline_at($task);
$deadlineLabel = deadline_label($task);
?>
<article
    class="rounded-3xl border border-[#D6D3D1] bg-white p-4 text-[#1C1917] sm:p-6 dark:border-stone-800 dark:bg-stone-900 dark:text-stone-100"
    data-task-card
    data-task-id="<?= e($task['id']) ?>"
    data-course="<?= e($task['course']) ?>"
    data-deadline="<?= e($task['deadline']) ?>"
    data-deadline-at="<?= e($deadline->format('Y-m-d\TH:i:s.vP')) ?>"
    data-status="<?= e($task['status']) ?>"
>
    <div class="flex items-center justify-between gap-3">
        <p class="min-w-0 break-words text-xs leading-5 text-[#57534E] dark:text-stone-400">
            <span class="font-medium text-[#1C1917] dark:text-stone-200"><?= e($task['course']) ?></span>
            <span aria-hidden="true"> · </span><?= e($task['type']) ?>
        </p>
        <div class="flex shrink-0 items-center gap-1 sm:gap-2">
            <form action="<?= e(url('tugas')) ?>" method="POST" data-task-archive-form
                  <?= $task['status'] !== 'done' ? 'hidden' : '' ?>>
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="arsipkan">
                <input type="hidden" name="id_tugas" value="<?= e($task['id']) ?>">
                <button type="submit"
                        class="inline-flex min-h-11 items-center rounded-full px-2 text-xs font-semibold text-[#365314] hover:bg-[#ECFCCB] dark:text-lime-300 dark:hover:bg-lime-400/10">
                    Arsipkan
                </button>
            </form>
            <span
                class="tag task-deadline shrink-0"
                data-deadline-badge
                data-urgent="<?= in_array($deadlineLabel, ['Hari ini', 'Besok', '2 hari lagi']) ? 'true' : 'false' ?>"
                data-late="<?= $deadlineLabel === 'Terlambat' ? 'true' : 'false' ?>"
                data-done="<?= $task['status'] === 'done' ? 'true' : 'false' ?>"
            ><?= e($deadlineLabel) ?></span>
        </div>
    </div>

    <details class="mt-2" <?= (string) ($_GET['task'] ?? '') === (string) $task['id'] ? 'open' : '' ?>>
        <summary class="flex min-h-11 items-start justify-between gap-4">
            <h2 class="text-lg font-semibold leading-7 tracking-tight">
                <?= e($task['title']) ?>
            </h2>
            <span class="details-arrow mt-1 shrink-0 text-[#57534E] transition-transform dark:text-stone-400">
                <?= icon('chevron', 'size-4') ?>
            </span>
        </summary>
        <p class="mt-2 text-sm leading-6 text-[#57534E] dark:text-stone-400">
            <?= e($task['description']) ?>
        </p>
        <p class="mt-2 text-xs leading-5 text-[#57534E] dark:text-stone-400">
            Menandai selesai mencatat progres pribadi. Pengumpulan tetap melalui LMS.
        </p>
    </details>

    <div class="mt-3 flex flex-col items-stretch gap-3 border-t border-[#D6D3D1] pt-3 lg:flex-row lg:items-center dark:border-stone-800">
        <p class="flex items-center gap-2 text-xs text-[#57534E] dark:text-stone-400">
            <?= icon('calendar', 'size-4') ?>
            <time datetime="<?= e($deadline->format('Y-m-d\TH:i:s.vP')) ?>"><?= e(task_deadline_text($deadline)) ?></time>
        </p>

        <form action="<?= e(url('tugas')) ?>" method="POST" data-task-status-form class="flex flex-wrap items-center gap-2 lg:ml-auto">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="status">
            <input type="hidden" name="id_tugas" value="<?= e($task['id']) ?>">

            <label for="status-<?= e($task['id']) ?>" class="sr-only">
                Status tugas <?= e($task['title']) ?>
            </label>
            <div class="relative min-w-0 max-w-full flex-1 lg:flex-none">
                <select
                    id="status-<?= e($task['id']) ?>"
                    name="status"
                    data-task-status
                    <?= $user['class_active'] ? '' : 'disabled' ?>
                    aria-describedby="task-save-<?= e($task['id']) ?>"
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

            <button type="submit" data-task-save <?= $user['class_active'] ? '' : 'disabled' ?> class="inline-flex min-h-11 items-center justify-center rounded-4xl bg-[#EEECE9] px-4 text-xs font-bold text-[#1C1917] transition hover:bg-[#D6D3D1] dark:bg-stone-800 dark:text-stone-200 dark:hover:bg-stone-700">
                Simpan
            </button>
            <span id="task-save-<?= e($task['id']) ?>" data-task-save-feedback hidden
                  class="text-xs text-[#57534E] data-[state=error]:text-[#B91C1C] dark:text-stone-400 dark:data-[state=error]:text-red-300"></span>
        </form>

        <?php if ($user['role'] === 'admin' && $user['class_active']): ?>
            <div class="grid grid-cols-2 gap-2 lg:flex lg:items-center">
                <a
                    href="<?= e(url('admin/tugas', ['edit' => $task['id']])) ?>"
                    class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-4xl border border-[#D6D3D1] px-3 py-2 text-xs font-semibold text-[#57534E] transition hover:bg-[#EEECE9] lg:w-auto dark:border-stone-700 dark:text-stone-300 dark:hover:bg-stone-800"
                >
                    <?= icon('edit', 'size-4') ?> Edit
                </a>

                <form
                    action="<?= e(url('admin/tugas')) ?>"
                    method="POST"
                    onsubmit="return confirm('Yakin ingin menonaktifkan tugas ini? Tugas akan disembunyikan dari daftar.');"
                >
                    <?= csrf_field() ?>
                    <input type="hidden" name="aksi" value="nonaktifkan">
                    <input type="hidden" name="id_tugas" value="<?= e($task['id']) ?>">

                    <button
                        type="submit"
                        class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-4xl border border-[#B91C1C]/40 px-3 py-2 text-xs font-semibold text-[#B91C1C] transition hover:bg-red-50 dark:border-red-400/40 dark:text-red-400 dark:hover:bg-red-400/10"
                    >
                        <?= icon('trash', 'size-4') ?> Hapus
                    </button>
                </form>
            </div>
        <?php endif; ?>
    </div>
</article>