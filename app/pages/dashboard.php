<?php
$page = 'dashboard';
$title = 'Ringkasan';

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../jadwal.php';
require_once __DIR__ . '/../tugas.php';

// 1. Wajib login & sudah tergabung di kelas
$user = require_login();
$idUser = (int) $user['id_user'];
$kelasId = (int) $user['id_kelas'];

// 2. Indeks hari ini (0 = Senin ... 6 = Minggu)
$days = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
$hariIni = new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta'));
$todayIndex = (int) $hariIni->format('N') - 1;

// 3. Muat jadwal hari ini dari database
$todayClasses = [];

try {
    $todayClasses = array_values(array_filter(
        jadwal_agenda($kelasId, $hariIni, $hariIni),
        static fn(array $kelas): bool => empty($kelas['asal'])
    ));
} catch (Throwable $e) {
    error_log('[dashboard:jadwal] ' . $e->getMessage());
}

// 4. Muat daftar tugas & hitung progres dari database
$tasks = [];

try {
    $tasks = tugas_daftar($idUser, $kelasId);
} catch (Throwable $e) {
    error_log('[dashboard:tugas] ' . $e->getMessage());
}

$taskCounts = tugas_hitung($tasks);

$percent = $taskCounts['all'] > 0
    ? (int) round(($taskCounts['done'] / $taskCounts['all']) * 100)
    : 0;

// 5. Urutkan tugas berdasarkan deadline terdekat & ambil 5 tugas aktif teratas
$deadlineTasks = $tasks;

usort(
    $deadlineTasks,
    static fn(array $a, array $b): int => task_deadline_at($a) <=> task_deadline_at($b)
);

$activeTasks = array_values(array_filter(
    $deadlineTasks,
    static fn(array $t): bool => ($t['status'] ?? '') !== 'done'
));

$nearestTaskIds = array_column(array_slice($activeTasks, 0, 5), 'id');

// 6. Pastikan data nama profil mengikuti user yang sedang login
$profile['name'] = $user['nama'] ?? ($profile['name'] ?? 'Mahasiswa');

// 7. Ambil saldo Putu AI jika Plus aktif
$paiWallet = null;

if (!empty($user['plus_active'])) {
    try {
        require_once __DIR__ . '/../pai.php';

        $paiWallet = pai_wallet($kelasId, pai_period());

        $paiLimit = pai_monthly_limit();
        $paiMonthly = max(0, (int) $paiWallet['monthly']);
        $paiTopup = max(0, (int) $paiWallet['topup']);

        // Bar hanya menghitung sisa kredit bulanan, tanpa top-up.
        $paiPercent = min(100, 100 * $paiMonthly / $paiLimit);

        // Ambang warna mengikuti komponen Paket Kelas.
        $paiColor = match (true) {
            $paiPercent <= 15 => 'red',
            $paiPercent <= 40 => 'orange',
            $paiPercent <= 65 => 'yellow',
            default => 'lime',
        };
    } catch (Throwable $e) {
        // Jika saldo gagal dimuat, dashboard tetap bisa dibuka.
        $paiWallet = null;
        error_log('[dashboard:pai] ' . $e->getMessage());
    }
}

$dashboardPanel = 'rounded-3xl border border-[#D6D3D1] bg-white dark:border-stone-800 dark:bg-stone-900';
$dashboardLink = 'font-semibold text-[#365314] hover:text-[#1E240E] dark:text-lime-300 dark:hover:text-lime-200';
?>
<!DOCTYPE html>
<html lang="<?= app_lang() ?>">
<head>
    <?php require __DIR__ . '/../components/head.php'; ?>
</head>

<body class="bg-[#F5F5F4] font-sans text-[#1C1917] antialiased dark:bg-stone-950 dark:text-stone-100">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>

    <div class="lg:ml-68">
        <?php require __DIR__ . '/../components/navbar.php'; ?>

        <main
            id="konten"
            data-dashboard
            class="workspace-content mx-auto max-w-7xl px-5 pb-8 pt-4 sm:px-8 sm:pt-8 lg:px-10 lg:py-10"
        >
            <section class="mb-5">
                <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">
                    <?= e(tr('Halo,')) ?> <span class="break-words"><?= e($profile['name']) ?></span><span class="text-[#4F8A00] dark:text-lime-300">.</span>
                </h1>
            </section>

            <section
                aria-label="<?= e(tr('Progres tugas')) ?>"
                class="<?= e($dashboardPanel) ?> mb-4 px-4 py-4 sm:px-5"
            >
                <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 text-xs sm:text-sm">
                    <h2 class="font-medium text-[#57534E] dark:text-stone-300">
                        <?= e(tr('Progres tugas')) ?>
                    </h2>

                    <p class="text-[#57534E] dark:text-stone-400">
                        <span data-count="done"><?= $taskCounts['done'] ?></span>/<?= $taskCounts['all'] ?> <?= e(tr('selesai')) ?>

                        <span
                            data-progress-percent
                            class="ml-2 font-semibold text-[#365314] dark:text-lime-300"
                        >
                            <?= $percent ?>%
                        </span>
                    </p>
                </div>

                <progress
                    data-progress
                    value="<?= $taskCounts['done'] ?>"
                    max="<?= max(1, $taskCounts['all']) ?>"
                    aria-label="<?= e(tr('Progres tugas selesai')) ?>"
                    class="mt-3 block h-1.5 w-full overflow-hidden rounded-full accent-lime-400"
                ><?= $percent ?>%</progress>
            </section>

            <div class="mb-4 grid grid-cols-2 gap-3 sm:gap-4">
                <section
                    aria-label="<?= e(tr('Ringkasan tugas')) ?>"
                    class="<?= e($dashboardPanel) ?> flex flex-col p-4 sm:p-5"
                >
                    <h2 class="text-xs font-medium text-[#57534E] sm:text-sm dark:text-stone-300">
                        <?= e(tr('Total tugas')) ?>
                    </h2>

                    <p class="mt-3 flex items-baseline gap-1.5">
                        <span
                            data-count="active"
                            class="text-4xl font-semibold tracking-tight sm:text-5xl"
                        >
                            <?= $taskCounts['active'] ?>
                        </span>

                        <span class="text-xs text-[#57534E] sm:text-sm dark:text-stone-400">
                            <?= e(tr('aktif')) ?>
                        </span>
                    </p>

                    <div class="mt-4 grid grid-cols-2 divide-x divide-[#D6D3D1] border-t border-[#D6D3D1] pt-3 text-center dark:divide-stone-800 dark:border-stone-800">
                        <div title="<?= e(tr('Deadline dalam 2 hari atau sudah lewat')) ?>" class="px-1">
                            <p
                                data-count="priority"
                                class="text-xl font-semibold text-[#A16207] sm:text-2xl dark:text-amber-300"
                            >
                                <?= $taskCounts['priority'] ?>
                            </p>

                            <p class="mt-1 text-[10px] text-[#57534E] sm:text-xs dark:text-stone-400">
                                <?= e(tr('Mendesak')) ?>
                            </p>
                        </div>

                        <div title="<?= e(tr('Deadline lebih dari 2 hari lagi')) ?>" class="px-1">
                            <p
                                data-count="calm"
                                class="text-xl font-semibold text-[#365314] sm:text-2xl dark:text-lime-300"
                            >
                                <?= $taskCounts['calm'] ?>
                            </p>

                            <p class="mt-1 text-[10px] text-[#57534E] sm:text-xs dark:text-stone-400">
                                <?= e(tr('Santai')) ?>
                            </p>
                        </div>
                    </div>
                </section>

                <section
                    aria-label="<?= e(tr('Jumlah jadwal hari ini')) ?>"
                    class="<?= e($dashboardPanel) ?> flex flex-col p-4 sm:p-5"
                >
                    <h2 class="text-xs font-medium text-[#57534E] sm:text-sm dark:text-stone-300">
                        <?= e(tr('Jadwal hari ini')) ?>
                    </h2>

                    <p
                        data-today-class-count
                        class="mt-3 text-4xl font-semibold tracking-tight sm:text-5xl"
                    >
                        <?= count($todayClasses) ?>
                    </p>

                    <p class="mt-2 text-xs text-[#57534E] sm:text-sm dark:text-stone-400">
                        <?= e(tr('kelas terjadwal')) ?>
                    </p>

                    <div class="mt-auto border-t border-[#D6D3D1] pt-3 dark:border-stone-800">
                        <a
                            href="<?= e(url('jadwal')) ?>"
                            class="<?= e($dashboardLink) ?> inline-flex min-h-9 items-center gap-1.5 text-xs sm:text-sm"
                        >
                            <?= e(tr('Lihat jadwal')) ?> <?= icon('arrow', 'size-3') ?>
                        </a>
                    </div>
                </section>
            </div>

            <?php if ($paiWallet !== null): ?>
                <section
                    aria-labelledby="pai-credit-title"
                    class="<?= e($dashboardPanel) ?> mb-4 p-4 sm:p-5"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h2 id="pai-credit-title" class="text-base font-semibold">
                                <?= e(tr('Kredit Putu AI')) ?>
                            </h2>

                            <p class="mt-1 text-xs text-[#57534E] sm:text-sm dark:text-stone-400">
                                <?= e(tr('Kredit bersama kelas')) ?>
                            </p>
                        </div>

                        <a
                            href="<?= e(url('pengaturan', ['panel'=>'paket'])) ?>#paket"
                            class="<?= e($dashboardLink) ?> inline-flex min-h-11 shrink-0 items-center gap-1 text-xs sm:text-sm"
                        >
                            <?= e(tr('Lihat detail')) ?> <?= icon('arrow', 'size-3') ?>
                        </a>
                    </div>

                    <p class="mt-3 text-sm text-[#57534E] dark:text-stone-400">
                        <strong class="text-xl font-semibold text-[#1C1917] dark:text-stone-100">
                            <?= e(pai_credits($paiMonthly)) ?>
                        </strong>

                        <?= e(tr('dari')) ?> <?= e(pai_credits($paiLimit)) ?> <?= e(tr('kredit bulanan tersisa')) ?>
                    </p>

                    <meter
                        class="class-credit-meter mt-2"
                        data-quota="<?= e($paiColor) ?>"
                        min="0"
                        max="<?= $paiLimit ?>"
                        value="<?= $paiMonthly ?>"
                        aria-label="<?= e(tr('Sisa kredit AI bulanan kelas')) ?>"
                    ></meter>

                    <?php if ($paiTopup > 0): ?>
                        <p class="mt-2 text-xs text-[#57534E] dark:text-stone-400">
                            +<?= e(pai_credits($paiTopup)) ?> <?= e(tr('kredit top-up')) ?>
                        </p>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <div class="grid grid-cols-1 items-start gap-4 lg:grid-cols-2">
                <section
                    aria-labelledby="today-agenda-title"
                    class="<?= e($dashboardPanel) ?> p-4 sm:p-5"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h2 id="today-agenda-title" class="text-base font-semibold">
                                <?= e(tr('Agenda hari ini')) ?>
                            </h2>

                            <p class="mt-1 text-xs text-[#57534E] sm:text-sm dark:text-stone-400">
                                <?= e(tr($days[$todayIndex])) ?>, <?= e(date_id('today')) ?>
                            </p>
                        </div>

                        <a
                            href="<?= e(url('jadwal')) ?>"
                            class="<?= e($dashboardLink) ?> inline-flex min-h-11 shrink-0 items-center gap-1 text-xs"
                        >
                            <?= e(tr('Jadwal')) ?> <?= icon('arrow', 'size-3') ?>
                        </a>
                    </div>

                    <div class="mt-3 divide-y divide-[#D6D3D1] dark:divide-stone-800">
                        <?php foreach ($todayClasses as $class): ?>
                            <div data-today-class class="flex items-start gap-3 py-3">
                                <div class="w-15 shrink-0 border-r border-[#D6D3D1] pr-3 dark:border-stone-800">
                                    <p class="text-sm font-semibold">
                                        <?= e($class['start']) ?>
                                    </p>

                                    <p class="mt-1 text-xs text-[#57534E] dark:text-stone-400">
                                        <?= e($class['end']) ?>
                                    </p>
                                </div>

                                <div class="min-w-0">
                                    <h3 class="break-words text-sm font-medium leading-5">
                                        <?= e($class['course']) ?>
                                    </h3>

                                    <p class="mt-1 break-words text-xs leading-5 text-[#57534E] dark:text-stone-400">
                                        <?= e($class['type']) ?>

                                        <?php if ($class['room'] !== null): ?>
                                            · <?= e($class['room']) ?>
                                        <?php endif; ?>

                                        · <?= e($class['lecturer']) ?>
                                    </p>

                                    <?php if ($class['link'] !== null): ?>
                                        <a
                                            href="<?= e($class['link']) ?>"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="mt-1 inline-block text-xs text-[#365314] underline underline-offset-4 dark:text-lime-300"
                                        >
                                            <?= e(tr('Buka tautan pertemuan')) ?>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>

                        <?php if (!$todayClasses): ?>
                            <p class="py-3 text-sm text-[#57534E] dark:text-stone-400">
                                <?= e(tr('Tidak ada kuliah hari ini.')) ?>
                            </p>
                        <?php endif; ?>
                    </div>
                </section>

                <section
                    aria-labelledby="nearest-deadlines-title"
                    class="<?= e($dashboardPanel) ?> p-4 sm:p-5"
                >
                    <div class="flex items-center justify-between gap-3">
                        <h2 id="nearest-deadlines-title" class="text-base font-semibold">
                            <?= e(tr('Deadline terdekat')) ?>
                        </h2>

                        <a
                            href="<?= e(url('tugas')) ?>"
                            class="<?= e($dashboardLink) ?> inline-flex min-h-11 shrink-0 items-center gap-1 text-xs"
                        >
                            <?= e(tr('Semua')) ?> <?= icon('arrow', 'size-3') ?>
                        </a>
                    </div>

                    <div class="divide-y divide-[#D6D3D1] dark:divide-stone-800">
                        <?php foreach ($deadlineTasks as $task): ?>
                            <?php
                            $deadline = task_deadline_at($task);
                            $deadlineLabel = deadline_label($task);
                            ?>

                            <a
                                href="<?= e(url('tugas', ['task' => $task['id']])) ?>"
                                data-priority-task="<?= e($task['id']) ?>"
                                data-deadline="<?= e($task['deadline']) ?>"
                                data-deadline-at="<?= e($deadline->format('Y-m-d\TH:i:s.vP')) ?>"
                                data-status="<?= e($task['status']) ?>"
                                <?= !in_array($task['id'], $nearestTaskIds, true) ? 'hidden' : '' ?>
                                class="group flex items-start gap-3 py-3"
                            >
                                <div class="min-w-0 flex-1">
                                    <h3 class="break-words text-sm font-medium leading-5 group-hover:text-[#365314] dark:group-hover:text-lime-200">
                                        <?= e($task['title']) ?>
                                    </h3>

                                    <p class="mt-1 break-words text-xs leading-5 text-[#57534E] dark:text-stone-400">
                                        <?= e($task['course']) ?>
                                    </p>
                                </div>

                                <div class="shrink-0 text-right">
                                    <span
                                        data-deadline-badge
                                        class="tag task-deadline"
                                        data-urgent="<?= in_array($deadlineLabel, ['Hari ini', 'Besok', '2 hari lagi']) ? 'true' : 'false' ?>"
                                        data-late="<?= $deadlineLabel === 'Terlambat' ? 'true' : 'false' ?>"
                                        data-done="<?= $task['status'] === 'done' ? 'true' : 'false' ?>"
                                    ><?= e($deadlineLabel) ?></span>

                                    <time
                                        datetime="<?= e($deadline->format('Y-m-d\TH:i:s.vP')) ?>"
                                        class="mt-1 block text-[11px] text-[#57534E] dark:text-stone-400"
                                    >
                                        <?= e(task_deadline_text($deadline)) ?>
                                    </time>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>

                    <p
                        id="priorities-empty"
                        <?= $taskCounts['active'] !== 0 ? 'hidden' : '' ?>
                        class="py-3 text-sm text-[#57534E] dark:text-stone-400"
                    >
                        <?= e(tr('Semua tugas sudah selesai.')) ?>
                    </p>
                </section>
            </div>
        </main>
    </div>

    <?php require __DIR__ . '/../components/dock.php'; ?>
</body>
</html>