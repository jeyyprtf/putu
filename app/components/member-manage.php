<dialog
    id="anggota-dialog"
    aria-labelledby="anggota-dialog-title"
    class="fixed inset-0 m-auto max-h-[85dvh] w-[calc(100%-2rem)] max-w-md overflow-y-auto
           rounded-3xl border border-[#D6D3D1] bg-white p-5 text-[#1C1917] shadow-2xl
           [color-scheme:light] backdrop:bg-black/50 backdrop:backdrop-blur-sm
           dark:border-stone-800 dark:bg-stone-900 dark:text-stone-100
           dark:[color-scheme:dark] dark:backdrop:bg-black/70"
    style="width: min(28rem, calc(100% - 2rem))"
>
    <h2 id="anggota-dialog-title" class="text-lg font-semibold"><?= e(tr('Kelola anggota')) ?></h2>
    <p id="anggota-dialog-nama" class="mt-1 break-words text-sm text-[#57534E] dark:text-stone-400"></p>

    <form method="post" id="anggota-form" class="mt-5">
        <input type="hidden" name="token_anggota" value="<?= e($tokenAnggota) ?>">
        <input type="hidden" name="id_kelas" value="<?= $kelasId ?>">
        <input type="hidden" name="id_target" id="anggota-target">

        <div id="anggota-edit">
            <label for="anggota-role" class="mb-2 block text-sm font-medium"><?= e(tr('Jabatan')) ?></label>
            <select
                id="anggota-role"
                name="role"
                class="min-h-12 w-full rounded-2xl border border-[#D6D3D1] bg-white px-4 py-3 text-sm text-[#1C1917]
                       focus:border-[#4F8A00] focus:outline-2 focus:outline-offset-2 focus:outline-[#4F8A00]
                       dark:border-stone-700 dark:bg-stone-900 dark:text-stone-100
                       dark:focus:border-lime-300 dark:focus:outline-lime-300"
            >
                <option value="mahasiswa"><?= e(tr('Mahasiswa')) ?></option>
                <option value="admin"><?= e(tr('Admin kelas')) ?></option>
            </select>

            <button
                type="submit"
                name="aksi"
                value="ubah_role"
                class="mt-4 inline-flex min-h-11 w-full items-center justify-center rounded-2xl
                       bg-[#7CCF00] px-5 py-3 text-sm font-bold text-[#1E240E] transition hover:bg-[#BBF451]
                       dark:bg-lime-300 dark:text-stone-950 dark:hover:bg-lime-400"
            >
                <?= e(tr('Simpan jabatan')) ?>
            </button>

            <button
                type="button"
                id="anggota-minta-keluar"
                class="mt-2 inline-flex min-h-11 w-full items-center justify-center rounded-2xl
                       bg-[#EEECE9] px-5 py-3 text-sm font-bold text-[#B91C1C] transition hover:bg-[#D6D3D1]
                       dark:bg-stone-800 dark:text-red-300 dark:hover:bg-stone-700"
            >
                <?= e(tr('Keluarkan dari kelas')) ?>
            </button>

            <?php if ((int) $user['owner_id'] === $idUser): ?>
                <details id="anggota-transfer" class="mt-3 text-sm">
                    <summary class="cursor-pointer"><?= e(tr('Pindahkan kepemilikan')) ?></summary>
                    <p class="mt-2"><?= e(tr('Anggota ini akan menjadi admin dan pemilik kelas serta mengelola paket Plus.')) ?></p>
                    <button type="submit" name="aksi" value="transfer_owner" class="button button-secondary mt-2"><?= e(tr('Konfirmasi pemindahan')) ?></button>
                </details>
            <?php endif; ?>
        </div>

        <div id="anggota-konfirmasi" hidden>
            <p class="text-sm leading-6 text-[#57534E] dark:text-stone-300">
                <?= e(tr('Keluarkan')) ?> <strong id="anggota-konfirmasi-nama" class="break-words"></strong>
                <?= e(tr('dari kelas ini? Akunnya tetap tersimpan.')) ?>
            </p>

            <button
                type="submit"
                name="aksi"
                value="keluarkan"
                class="mt-4 inline-flex min-h-11 w-full items-center justify-center rounded-2xl
                       bg-[#B91C1C] px-5 py-3 text-sm font-bold text-white transition hover:bg-red-800
                       dark:bg-red-300 dark:text-stone-950 dark:hover:bg-red-400"
            >
                <?= e(tr('Ya, keluarkan')) ?>
            </button>
        </div>

        <button
            type="button"
            id="anggota-batal"
            class="mt-2 inline-flex min-h-11 w-full items-center justify-center rounded-2xl
                   bg-[#EEECE9] px-5 py-3 text-sm font-bold text-[#1C1917] transition hover:bg-[#D6D3D1]
                   dark:bg-stone-800 dark:text-stone-200 dark:hover:bg-stone-700"
        >
            <?= e(tr('Batal')) ?>
        </button>
    </form>
</dialog>