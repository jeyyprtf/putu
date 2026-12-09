<aside aria-label="<?= e(tr('Ruang belajar PUTU')) ?>" class="relative m-3 hidden min-h-[700px] overflow-hidden rounded-3xl bg-stone-900 lg:block">
    <img src="<?= e(asset('public/assets/images/library-study.jpg')) ?>" alt="<?= e(tr('Mahasiswa berheadphone mencari buku di perpustakaan')) ?>" class="absolute inset-0 h-full w-full object-cover" width="1400" height="883" fetchpriority="high">
    <div class="auth-photo absolute inset-0">
    </div>
    <div class="relative flex h-full flex-col justify-between gap-16 p-10 xl:p-12">
        <a href="<?= e(url()) ?>" class="w-fit text-4xl font-extrabold tracking-tighter drop-shadow-lg" aria-label="<?= e(tr('PUTU beranda')) ?>">
            putu<span class="text-lime-400">.</span>
        </a>
        <div>
            <p class="eyebrow">
                Your academic sidekick
            </p>
            <h2 class="mt-5 max-w-lg text-4xl font-medium leading-tight tracking-tighter xl:text-5xl">
                <?= e(tr('Kuliah lebih teratur.')) ?><br><span class="text-lime-200"><?= e(tr('Pikiran lebih lega.')) ?></span>
            </h2>
            <p class="mt-5 max-w-sm text-sm leading-7 text-stone-200">
                <?= e(tr('Beri tempat untuk tugas, jadwal, dan kabar kelas. Sisakan ruang untuk hal yang berarti.')) ?>
            </p>
            <a href="https://unsplash.com/photos/person-browsing-books-on-a-library-shelf-pPIalGzMv-k" target="_blank" rel="noopener noreferrer" class="mt-8 inline-block text-[10px] text-stone-300 underline underline-offset-4">
                <?= e(tr('Foto: Austin / Unsplash')) ?>
            </a>
        </div>
    </div>
</aside>
