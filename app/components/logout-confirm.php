<?php
/**
 * Popup konfirmasi logout PUTU.
 * Dipakai bersama oleh tombol logout desktop dan mobile.
 */
?>

<dialog
    id="logout-confirm"
    aria-labelledby="logout-confirm-title"
    aria-describedby="logout-confirm-description"
    class="fixed inset-0 m-auto w-[calc(100%-2rem)] max-w-lg rounded-[2rem]
           border border-[#D6D3D1] bg-white p-0 text-[#1C1917] shadow-2xl
           backdrop:bg-black/50 backdrop:backdrop-blur-sm
           dark:border-stone-700/50 dark:bg-stone-900 dark:text-stone-100
           dark:backdrop:bg-black/75"
>
    <div class="p-6 sm:p-8">
        <div class="mb-7 flex size-16 items-center justify-center rounded-2xl
                    bg-red-50 text-[#B91C1C] dark:bg-red-950/60 dark:text-red-400">
            <?= icon('logout', 'size-8') ?>
        </div>

        <h2 id="logout-confirm-title" class="text-2xl font-bold tracking-tight sm:text-3xl">
            <?= e(tr('Keluar dari PUTU?')) ?>
        </h2>

        <p id="logout-confirm-description" class="mt-4 text-sm leading-relaxed text-[#57534E] sm:text-base dark:text-stone-400">
            <?= e(tr('Kamu akan kembali ke halaman masuk dan perlu login kembali untuk mengakses kelasmu.')) ?>
        </p>

        <div class="mt-8 grid grid-cols-2 gap-3">
            <button type="button" data-logout-cancel
                    class="flex min-h-12 items-center justify-center rounded-full border border-[#D6D3D1]
                           px-4 font-semibold text-[#1C1917] transition hover:bg-[#EEECE9]
                           dark:border-stone-700 dark:text-stone-200 dark:hover:bg-stone-800">
                <?= e(tr('Batal')) ?>
            </button>

            <button type="button" data-logout-accept
                    class="flex min-h-12 items-center justify-center rounded-full border border-[#B91C1C]
                           px-4 font-semibold text-[#B91C1C] transition hover:bg-red-50
                           dark:border-red-400 dark:text-red-400 dark:hover:bg-red-400/10">
                <?= e(tr('Keluar')) ?>
            </button>
        </div>
    </div>
</dialog>