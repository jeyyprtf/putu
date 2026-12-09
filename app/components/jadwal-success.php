<dialog id="jadwal-success" data-auto-open class="m-auto w-[calc(100%-2rem)] max-w-md rounded-2xl border border-stone-700 bg-stone-900 p-7 text-center text-stone-100 backdrop:bg-black/70 backdrop:backdrop-blur-sm">
    <button type="button" data-dialog-close class="absolute right-4 top-3 text-2xl text-stone-400" aria-label="<?= e(tr('Tutup')) ?>">×</button>
    <div class="mx-auto mb-5 flex size-20 items-center justify-center rounded-full bg-lime-300/15 text-lime-300"><?= icon('check','size-12') ?></div>
    <h2 class="text-xl font-semibold"><?= e(tr('Jadwal berhasil ditambahkan.')) ?></h2>
    <p class="mt-2 text-sm text-stone-400"><?= $temporary?'Perubahan sudah tampil pada agenda sesuai tanggal.':'Untuk menambah jadwal rutin lagi, gunakan halaman admin.' ?></p>
    <button type="button" class="button mt-6 w-full" data-open-dialog="jadwal-modal"><?= e(tr('Tambahkan jadwal lagi')) ?></button>
</dialog>
