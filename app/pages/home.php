<?php
$page = 'home';
$title = 'Tugas, jadwal, dan pengumuman kelas';
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../pai.php';

$heroSlides = [
    [
        'image' => 'hero-reminder-dashboard.webp',
        'alt' => 'Dasbor PUTU di laptop dan pengingat WhatsApp untuk Laporan Basis Data di layar kunci ponsel.',
    ],
    [
        'image' => 'hero-dashboard.webp',
        'alt' => 'Laptop menampilkan ringkasan tugas, progres, dan jadwal pada dasbor PUTU.',
    ],
    [
        'image' => 'hero-mahasiswa.webp',
        'alt' => 'Mahasiswa tersenyum sambil mengecek tugas di laptop pada pagi hari di kelas.',
    ],
    [
        'image' => 'hero-tugas.webp',
        'alt' => 'Daftar tugas PUTU dengan tenggat dan status pengerjaan.',
    ],
    [
        'image' => 'hero-jadwal.webp',
        'alt' => 'Tampilan jadwal kuliah PUTU di ponsel.',
    ],
];

$previewSlides = [
    [
        'label' => 'Dashboard desktop',
        'browser' => 'putu / dashboard',
        'image' => 'dashboard-desktop.webp',
        'alt' => 'Dashboard PUTU di desktop',
        'position' => 'active',
    ],
    [
        'label' => 'Dashboard mobile',
        'browser' => 'putu / dashboard',
        'image' => 'dashboard-mobile.webp',
        'alt' => 'Dashboard PUTU di ponsel',
        'position' => 'next',
    ],
    [
        'label' => 'Tugas mobile',
        'browser' => 'putu / tugas',
        'image' => 'tugas-mobile.webp',
        'alt' => 'Halaman Tugas PUTU di ponsel',
        'position' => 'hidden',
    ],
    [
        'label' => 'Jadwal mobile',
        'browser' => 'putu / jadwal',
        'image' => 'jadwal-mobile.webp',
        'alt' => 'Halaman Jadwal PUTU di ponsel',
        'position' => 'prev',
    ],
];

$sharedFeatures = [
    'users' => 'Kelola anggota kelas',
    'list-checks' => 'Tugas & progres',
    'calendar' => 'Jadwal kuliah',
    'megaphone' => 'Pengumuman kelas',
    'bell' => 'Notifikasi browser',
];

$plusFeatures = [
    'coins' => pai_credits(pai_monthly_limit()) . tr(' AI Credits per bulan'),
    'whatsapp' => 'Pengingat via WhatsApp',
    'telegram' => 'Pengingat via Telegram',
];
?>
<!DOCTYPE html>
<html lang="<?= app_lang() ?>">
    <head>
        <?php require __DIR__ . '/../components/head.php'; ?>
    </head>
    <body data-home class="home-page bg-stone-50 font-sans text-stone-950 antialiased dark:bg-stone-950 dark:text-stone-100">
        <nav aria-label="<?= e(tr('Navigasi beranda')) ?>" class="sticky top-0 z-50 border-b border-stone-200 bg-stone-50/95 backdrop-blur-sm dark:border-white/15 dark:bg-stone-950/95">
            <div class="mx-auto flex w-full max-w-7xl items-center justify-between px-5 py-4 sm:px-10">
                <a href="<?= e(url()) ?>" class="text-3xl font-extrabold tracking-tighter">
                    putu<span class="text-lime-600 dark:text-lime-500">.</span>
                </a>
                <div class="hidden items-center gap-7 text-sm font-medium text-stone-600 md:flex dark:text-stone-300">
                    <a href="#fitur" class="py-3 hover:text-lime-800 dark:hover:text-lime-300"><?= e(tr('Kenapa PUTU?')) ?></a>
                    <a href="#harga" class="py-3 hover:text-lime-800 dark:hover:text-lime-300"><?= e(tr('Harga')) ?></a>
                </div>
                <div class="gap-2 flex items-center">
                    <?php require __DIR__ . '/../components/theme-toggle.php'; ?>
                    <a href="<?= e(url('login')) ?>" class="inline-flex min-h-11 items-center px-2 font-bold tracking-tight hover:text-lime-800 sm:px-4 dark:hover:text-lime-300">
                        <?= e(tr('Masuk')) ?>
                    </a>
                    <a href="<?= e(url('register')) ?>" class="group flex min-h-11 items-center gap-2 rounded-2xl bg-lime-500 px-3 py-2 transition hover:bg-lime-400 sm:px-5">
                        <span class="text-lime-950 font-bold tracking-tighter hover:text-black transition duration-300"><?= e(tr('Daftar')) ?></span>
                        <span aria-hidden="true" class="hidden size-4 text-lime-950 transition-transform group-hover:translate-x-1 sm:inline-block">
                            <?php require __DIR__ . '/../../resources/icons/arrowUpRight.svg'; ?>
                        </span>
                    </a>
                </div>
            </div>
        </nav>

        <main>
            <section id="hero-carousel" aria-label="<?= e(tr('Pratinjau PUTU')) ?>" aria-roledescription="carousel" class="bg-stone-950 text-stone-100">
                <div class="putu-stage" tabindex="0" aria-label="<?= e(tr('Gunakan tombol panah untuk menggeser pratinjau')) ?>">
                    <?php foreach ($heroSlides as $index => $slide): ?>
                        <img
                            src="<?= e($versionedAsset('public/assets/images/' . $slide['image'])) ?>"
                            alt="<?= e(tr($slide['alt'])) ?>"
                            class="putu-slide"
                            data-position="<?= $index === 0 ? 'active' : 'hidden' ?>"
                            aria-hidden="<?= $index === 0 ? 'false' : 'true' ?>"
                            <?= $index === 0 ? 'fetchpriority="high"' : 'decoding="async"' ?>
                            draggable="false"
                        >
                    <?php endforeach; ?>
                    <div aria-hidden="true" class="putu-shade"></div>
                    <div class="relative mx-auto flex w-full max-w-7xl flex-col justify-end px-5 pt-64 pb-9 sm:px-10 sm:pt-72 lg:min-h-[35rem] lg:justify-center lg:px-20 lg:py-14 min-[1440px]:px-10">
                        <div class="max-w-lg">
                            <h1 class="text-4xl leading-[1.08] font-bold tracking-tighter sm:text-5xl xl:text-6xl">
                                <?= e(tr('Tugas apa yang harus dikumpulkan')) ?> <span class="text-lime-300"><?= e(tr('minggu ini?')) ?></span>
                            </h1>
                            <p class="mt-4 max-w-md text-base leading-relaxed text-stone-200 sm:text-lg"><?= e(tr('Pengurus mencatat sekali. Anggota bisa cek tugas, jadwal, dan pengumuman kelas di satu tempat.')) ?></p>
                            <div class="mt-5 flex flex-wrap items-center gap-x-5 gap-y-2">
                                <a href="<?= e(url('register')) ?>" class="button"><?= e(tr('Daftar gratis')) ?></a>
                                <a href="#harga" class="inline-flex min-h-11 items-center font-medium text-stone-200 hover:text-lime-300"><?= e(tr('Lihat paket ↓')) ?></a>
                            </div>
                        </div>
                    </div>
                    <button type="button" class="putu-control" data-slide-step="-1" aria-label="<?= e(tr('Slide sebelumnya')) ?>"></button>
                    <button type="button" class="putu-control" data-slide-step="1" aria-label="<?= e(tr('Slide berikutnya')) ?>"></button>
                </div>
            </section>

            <?php require_once __DIR__ . '/../components/plan-brand.php'; ?>
            <section id="harga" aria-labelledby="harga-title" class="scroll-mt-20 bg-[#f5f2e9] py-9 text-stone-950 md:py-12 dark:bg-stone-900 dark:text-stone-100">
                <div class="mx-auto w-full max-w-7xl px-5 md:px-10">
                    <div class="mb-6 flex flex-col items-start gap-4 md:flex-row md:items-center md:justify-between">
                        <h2 id="harga-title" class="max-w-64 text-[28px] leading-[1.2] font-bold tracking-tight md:max-w-none md:text-4xl"><?= e(tr('Pilih paket untuk kelasmu')) ?></h2>
                        <fieldset class="grid w-full grid-cols-2 gap-1 rounded-xl border border-stone-300 bg-white p-1 md:w-52 dark:border-stone-700 dark:bg-stone-950">
                            <legend class="sr-only"><?= e(tr('Periode putu. Plus')) ?></legend>
                            <label class="cursor-pointer">
                                <input id="periode-bulanan" type="radio" name="periode-harga" value="bulanan" class="peer sr-only">
                                <span class="flex min-h-11 items-center justify-center rounded-lg px-4 text-sm font-semibold text-stone-700 peer-checked:bg-lime-300 peer-checked:text-lime-950 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-lime-700 dark:text-stone-300 dark:peer-focus-visible:outline-lime-300"><?= e(tr('Bulanan')) ?></span>
                            </label>
                            <label class="cursor-pointer">
                                <input type="radio" name="periode-harga" value="semester" class="peer sr-only" checked>
                                <span class="flex min-h-11 items-center justify-center rounded-lg px-4 text-sm font-semibold text-stone-700 peer-checked:bg-lime-300 peer-checked:text-lime-950 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-lime-700 dark:text-stone-300 dark:peer-focus-visible:outline-lime-300">Semester</span>
                            </label>
                        </fieldset>
                    </div>

                    <div class="grid gap-4 md:grid-cols-2 md:gap-6">
                        <article aria-labelledby="paket-gratis" class="flex min-w-0 flex-col overflow-hidden rounded-2xl border border-stone-300 bg-white px-5 pb-5 md:px-8 md:pb-6 dark:border-stone-700 dark:bg-stone-950">
                            <div class="-mx-5 md:-mx-8">
                                <?php plan_brand('paket-gratis', true, true); ?>
                            </div>
                            <p class="mt-3 text-5xl leading-none font-bold tracking-tighter md:text-6xl">Rp0</p>
                            <p class="mt-1 text-sm text-stone-600 dark:text-stone-400"><?= e(tr('30 hari pertama untuk seluruh kelas')) ?></p>

                            <ul class="mt-5 space-y-2 border-t border-stone-200 pt-4 text-sm text-stone-700 dark:border-stone-800 dark:text-stone-300">
                                <?php foreach ($sharedFeatures as $symbol => $feature): ?>
                                    <li class="flex items-start gap-2.5">
                                        <?= icon($symbol, 'mt-0.5 size-4 shrink-0 text-lime-800 dark:text-lime-300') ?>
                                        <?= e(tr($feature)) ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>

                            <div class="mt-auto pt-5 md:pb-6">
                                <a href="<?= e(url('register')) ?>" class="flex min-h-11 items-center justify-center rounded-xl border border-stone-300 px-4 py-2 text-sm font-semibold transition hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800"><?= e(tr('Mulai 30 hari gratis')) ?></a>
                            </div>
                        </article>

                        <article aria-labelledby="paket-plus" class="flex min-w-0 flex-col overflow-hidden rounded-2xl border border-lime-800/35 bg-[#f4fce4] px-5 pb-5 md:px-8 md:pb-6 dark:border-lime-400/40 dark:bg-[#171d11]">
                            <div class="-mx-5 md:-mx-8">
                                <?php plan_brand('paket-plus', false, true); ?>
                            </div>

                            <div class="mt-3" data-price="semester">
                                <p class="flex flex-col gap-1 md:flex-row md:flex-wrap md:items-baseline">
                                    <strong class="text-5xl leading-none tracking-tighter text-lime-900 md:text-6xl dark:text-lime-300"><?= e(paket_rupiah(intdiv(PUTU_PLUS_PRICES[6], 6))) ?></strong>
                                    <span class="text-sm text-stone-700 dark:text-stone-300"><?= e(tr('/ bulan per kelas')) ?></span>
                                </p>
                                <p class="mt-1 text-sm text-stone-600 dark:text-stone-400"><?= e(paket_rupiah(PUTU_PLUS_PRICES[6])) ?> <?= e(tr('dibayar sekali untuk 6 bulan.')) ?></p>
                                <div class="mt-3 flex flex-col items-start gap-2 md:flex-row md:flex-wrap md:items-center">
                                    <span class="rounded-md bg-lime-200 px-2.5 py-1 text-sm font-bold text-lime-950 dark:bg-lime-300"><?= e(tr('Hemat')) ?> <?= (int) round(100 * (1 - PUTU_PLUS_PRICES[6] / (PUTU_PLUS_PRICES[1] * 6))) ?>%</span>
                                    <p class="text-sm text-stone-700 dark:text-stone-300"><?= e(paket_rupiah(intdiv(PUTU_PLUS_PRICES[6], 30))) ?><?= e(tr('/orang per semester untuk 30 anggota')) ?></p>
                                </div>
                            </div>

                            <div class="mt-3" data-price="bulanan">
                                <p class="flex flex-col gap-1 md:flex-row md:flex-wrap md:items-baseline">
                                    <strong class="text-5xl leading-none tracking-tighter text-lime-900 md:text-6xl dark:text-lime-300"><?= e(paket_rupiah(PUTU_PLUS_PRICES[1])) ?></strong>
                                    <span class="text-sm text-stone-700 dark:text-stone-300"><?= e(tr('/ bulan per kelas')) ?></span>
                                </p>
                                <p class="mt-1 text-sm text-stone-600 dark:text-stone-400"><?= e(tr('Dibayar untuk 1 bulan.')) ?></p>
                            </div>

                            <ul class="mt-4 space-y-1.5 border-t border-lime-800/20 pt-3 text-sm font-semibold text-lime-900 md:mt-5 dark:border-lime-300/20 dark:text-lime-300">
                                <li class="mb-2 flex items-start gap-2.5 rounded-xl border border-lime-700/30 bg-lime-100 px-2.5 py-2.5 dark:border-lime-300/20 dark:bg-lime-300/10">
                                    <?= icon('sparkles', 'mt-0.5 size-4 shrink-0') ?>
                                    Putu AI · Personalized AI Assistant
                                </li>
                                <?php foreach ($plusFeatures as $symbol => $feature): ?>
                                    <li class="flex items-start gap-2.5">
                                        <?= icon($symbol, 'mt-0.5 size-4 shrink-0 ' . match ($symbol) {
                                            'whatsapp' => 'text-green-700 dark:text-[#25D366]',
                                            'telegram' => 'text-sky-700 dark:text-[#38AAE3]',
                                            default => '',
                                        }) ?>
                                        <?= e(tr($feature)) ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>

                            <ul class="mt-3 space-y-1.5 border-t border-lime-800/20 pt-3 text-sm text-stone-700 dark:border-lime-300/20 dark:text-stone-300">
                                <?php foreach ($sharedFeatures as $symbol => $feature): ?>
                                    <li class="flex items-start gap-2.5">
                                        <?= icon($symbol, 'mt-0.5 size-4 shrink-0 text-lime-800 dark:text-lime-300') ?>
                                        <?= e(tr($feature)) ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>

                            <div class="mt-auto pt-5 md:pt-6">
                                <a href="<?= e($currentUser === null ? url('register') : url('pengaturan', ['panel' => 'paket']) . '#paket') ?>" class="button min-h-12 w-full rounded-xl" aria-describedby="paket-plus-daftar"><?= e(tr('Dapatkan putu. Plus')) ?></a>
                                <p id="paket-plus-daftar" class="mt-2 text-center text-xs text-stone-600 dark:text-stone-400"><?= e(tr('Aktifkan Plus untuk lanjut mengelola kelas setelah masa gratis.')) ?></p>
                            </div>
                        </article>
                    </div>
                </div>
            </section>

            <section id="fitur" aria-labelledby="fitur-title" class="mx-auto grid w-full max-w-7xl scroll-mt-20 items-center gap-6 px-5 py-12 sm:px-10 lg:grid-cols-2 lg:py-16">
                <div>
                    <h2 id="fitur-title" class="text-3xl font-bold tracking-tight"><?= e(tr('Kenapa PUTU?')) ?></h2>
                    <p class="mt-4 max-w-md leading-relaxed text-stone-700 dark:text-stone-300"><?= e(tr('Saat dosen mengubah deadline atau ruang kuliah, pengurus cukup memperbarui satu catatan. Anggota bisa langsung melihat info terbaru di halaman kelas.')) ?></p>
                    <a href="<?= e(url('register')) ?>" class="button mt-5"><?= e(tr('Daftar sekarang')) ?></a>
                </div>
                <div id="feature-carousel" role="region" aria-label="<?= e(tr('Pratinjau aplikasi PUTU')) ?>" aria-roledescription="carousel">
                    <div class="putu-stage" tabindex="0" aria-label="<?= e(tr('Geser pratinjau aplikasi')) ?>">
                        <?php foreach ($previewSlides as $index => $slide): ?>
                            <div
                                class="putu-slide"
                                data-label="<?= e(tr($slide['label'])) ?>"
                                data-position="<?= e($slide['position']) ?>"
                                aria-hidden="<?= $index === 0 ? 'false' : 'true' ?>"
                            >
                                <div class="putu-browser" aria-hidden="true">
                                    <?= e($slide['browser']) ?>
                                </div>
                                <div class="putu-visual">
                                    <img
                                        src="<?= e($versionedAsset('public/assets/images/' . $slide['image'])) ?>"
                                        alt="<?= e(tr($slide['alt'])) ?>"
                                        draggable="false"
                                    >
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="putu-dots" role="group" aria-label="<?= e(tr('Pilih pratinjau')) ?>">
                        <?php foreach ($previewSlides as $index => $slide): ?>
                            <button
                                type="button"
                                class="putu-dot"
                                aria-label="<?= e(tr('Lihat ') . $slide['label']) ?>"
                                aria-current="<?= $index === 0 ? 'true' : 'false' ?>"
                            ></button>
                        <?php endforeach; ?>
                    </div>
                    <p class="putu-descriptor text-stone-600 dark:text-stone-400">
                        <?= e($previewSlides[0]['label']) ?>
                    </p>
                </div>
            </section>
        </main>

        <footer class="home-footer border-t border-stone-200 bg-stone-100 dark:border-stone-800 dark:bg-stone-900">
            <div class="mx-auto w-full max-w-7xl px-5 pt-9 sm:px-10 sm:pt-12">
                <div class="grid grid-cols-2 gap-x-5 gap-y-6 pb-8 text-sm lg:grid-cols-[1.5fr_1fr_1fr_1.25fr]">
                    <div class="col-span-2 lg:col-span-1">
                        <a href="<?= e(url()) ?>" class="text-3xl font-extrabold tracking-tighter">putu<span class="text-lime-700 dark:text-lime-300">.</span></a>
                        <p class="mt-2 max-w-xs leading-relaxed text-stone-600 dark:text-stone-400"><?= e(tr('Ruang kelas digital untuk mencatat tugas, jadwal kuliah, dan pengumuman.')) ?></p>
                    </div>
                    <div>
                        <h2 class="font-semibold"><?= e(tr('Jelajahi')) ?></h2>
                        <ul class="mt-1 text-stone-700 dark:text-stone-300">
                            <li><a href="#fitur" class="inline-flex py-2 hover:underline"><?= e(tr('Kenapa PUTU?')) ?></a></li>
                            <li><a href="#harga" class="inline-flex py-2 hover:underline"><?= e(tr('Harga')) ?></a></li>
                            <li><a href="<?= e(url('login')) ?>" class="inline-flex py-2 hover:underline"><?= e(tr('Masuk')) ?></a></li>
                        </ul>
                    </div>
                    <div>
                        <h2 class="font-semibold"><?= e(tr('Bantuan')) ?></h2>
                        <ul class="mt-1 text-stone-700 dark:text-stone-300">
                            <li><a href="https://github.com/jeyyprtf/putu/issues" class="inline-flex py-2 hover:underline"><?= e(tr('Saran')) ?> &amp; <?= e(tr('laporan masalah')) ?></a></li>
                            <li><a href="https://github.com/jeyyprtf/putu" class="inline-flex py-2 hover:underline"><?= e(tr('Proyek di GitHub')) ?></a></li>
                        </ul>
                    </div>
                    <div class="col-span-2 min-w-0 lg:col-span-1">
                        <h2 class="font-semibold"><?= e(tr('Kontak')) ?></h2>
                        <ul class="mt-1 text-stone-700 dark:text-stone-300">
                            <li><a href="mailto:business@juanrouter.com" class="inline-block break-all py-2 hover:underline">business@juanrouter.com</a></li>
                            <li><a href="https://wa.me/6288805385353" class="inline-block py-2 hover:underline">WhatsApp · 088805385353</a></li>
                            <li><a href="https://www.instagram.com/juanrouter/" class="inline-block py-2 hover:underline">Instagram · @juanrouter</a></li>
                        </ul>
                    </div>
                </div>
                <p class="border-t border-stone-200 py-5 text-xs text-stone-600 dark:border-stone-800 dark:text-stone-400">© <?= date('Y') ?> PUTU</p>
            </div>
        </footer>
    </body>
</html>
