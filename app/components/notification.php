<?php
/**
 * Notifikasi umum PUTU.
 *
 * Data yang diterima:
 * $notifications = [
 *     ['type' => 'success', 'message' => 'Berhasil disimpan.'],
 *     ['type' => 'error', 'message' => 'Terjadi kesalahan.'],
 * ];
 *
 * Opsional: tambahkan 'title' untuk judul khusus.
 */
$notifications = isset($notifications) && is_array($notifications)
    ? $notifications
    : [];

$notifications = array_values(array_filter(
    $notifications,
    static fn ($item) => is_array($item)
        && in_array($item['type'] ?? '', ['success', 'error'], true)
        && is_string($item['message'] ?? null)
        && trim($item['message']) !== ''
));
?>

<?php if ($notifications !== []): ?>
    <div
        class="pointer-events-none fixed inset-x-4 top-4 z-[100] flex flex-col gap-3 sm:inset-x-auto sm:right-6 sm:top-6 sm:w-full sm:max-w-md"
        aria-label="<?= e(tr('Notifikasi')) ?>"
    >
        <?php foreach ($notifications as $notification): ?>
            <?php
            $isSuccess = $notification['type'] === 'success';
            $defaultTitle = $isSuccess ? 'Berhasil' : 'Terjadi kesalahan';
            $notificationTitle = isset($notification['title'])
                && is_string($notification['title'])
                && trim($notification['title']) !== ''
                    ? $notification['title']
                    : $defaultTitle;
            ?>
            <div
                data-notification
                data-notification-type="<?= $isSuccess ? 'success' : 'error' ?>"
                role="<?= $isSuccess ? 'status' : 'alert' ?>"
                class="pointer-events-auto flex w-full items-start gap-3 rounded-2xl border border-stone-700/70 bg-stone-900 p-4 shadow-2xl sm:gap-4 sm:p-5"
            >
                <span
                    aria-hidden="true"
                    class="flex size-10 shrink-0 items-center justify-center rounded-full <?= $isSuccess ? 'bg-lime-400/10 text-lime-400' : 'bg-red-500/10 text-red-400' ?>"
                >
                    <?php if ($isSuccess): ?>
                        <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="9"></circle>
                            <path d="m8.5 12 2.5 2.5 4.5-5"></path>
                        </svg>
                    <?php else: ?>
                        <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="9"></circle>
                            <path d="M12 8v4.5"></path>
                            <path d="M12 16h.01"></path>
                        </svg>
                    <?php endif; ?>
                </span>

                <div class="min-w-0 flex-1 pt-0.5">
                    <p class="text-base font-semibold text-stone-100">
                        <?= e(tr($notificationTitle)) ?>
                    </p>
                    <p class="mt-1 whitespace-pre-line break-words text-sm leading-6 text-stone-400">
                        <?= e(tr($notification['message'])) ?>
                    </p>
                </div>

                <button
                    type="button"
                    data-notification-close
                    aria-label="<?= e(tr('Tutup notifikasi')) ?>"
                    class="-m-1 flex size-9 shrink-0 items-center justify-center rounded-lg text-stone-400 transition hover:bg-stone-800 hover:text-stone-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-lime-300"
                >
                    <svg aria-hidden="true" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round">
                        <path d="M6 6l12 12M18 6 6 18"></path>
                    </svg>
                </button>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>