<?php
$page = 'anggota';
$title = 'Anggota Kelas';

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../anggota.php';

$user = require_login();
$idUser = (int) $user['id_user'];

$anggota = [];
$kelas = null;
$kelasId = 0;
$semester = '';
$isAdminKelas = false;
$galatMuat = '';
$galatAksi = '';

$pesanOk = $_SESSION['anggota_pesan'] ?? '';
unset($_SESSION['anggota_pesan']);

$tokenAnggota = $_SESSION['anggota_token'] ??= bin2hex(random_bytes(32));

try {
    // Baca kelas dan jabatan terbaru, termasuk jika sesi login masih aktif
    // setelah pengguna diturunkan jabatannya atau dikeluarkan dari kelas.
    $stmt = db()->prepare(
        'SELECT id_kelas, role FROM users WHERE id_user = :id'
    );
    $stmt->execute(['id' => $idUser]);
    $akun = $stmt->fetch(PDO::FETCH_ASSOC);

    $kelasId = (int) ($akun['id_kelas'] ?? 0);
    $isAdminKelas = $kelasId > 0 && $user['class_active'] && ($akun['role'] ?? '') === 'admin';

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            $tokenPost = $_POST['token_anggota'] ?? null;

            if (!is_string($tokenPost) || !hash_equals($tokenAnggota, $tokenPost)) {
                throw new DomainException('Formulir sudah kedaluwarsa. Muat ulang halaman.');
            }

            $kelasForm = filter_input(INPUT_POST, 'id_kelas', FILTER_VALIDATE_INT);
            $idTarget = filter_input(INPUT_POST, 'id_target', FILTER_VALIDATE_INT);
            $aksi = $_POST['aksi'] ?? '';
            $roleBaru = $_POST['role'] ?? '';

            if (!$kelasForm || $kelasForm !== $kelasId) {
                throw new DomainException('Kelas sudah berubah. Muat ulang halaman.');
            }

            anggota_kelola(
                $idUser,
                $kelasId,
                (int) $idTarget,
                is_string($aksi) ? $aksi : '',
                is_string($roleBaru) ? $roleBaru : ''
            );

            $_SESSION['anggota_pesan'] = $aksi === 'keluarkan'
                ? 'Anggota berhasil dikeluarkan dari kelas.'
                : ($aksi === 'transfer_owner' ? 'Pemilik kelas berhasil dipindahkan.' : 'Jabatan anggota berhasil diperbarui.');

            // Pertahankan URL halaman, termasuk parameter router jika ada.
            $urlHalaman = '/' . ltrim($_SERVER['REQUEST_URI'], '/');
            header('Location: ' . $urlHalaman, true, 303);
            exit;
        } catch (DomainException $e) {
            $galatAksi = $e->getMessage();
        } catch (Throwable $e) {
            error_log('[anggota/kelola] ' . $e->getMessage());
            $galatAksi = 'Perubahan gagal disimpan. Silakan coba lagi.';
        }
    }

    if ($kelasId > 0) {
        $kelas = anggota_kelas($kelasId);
        $semester = anggota_semester($kelasId);
        $anggota = anggota_daftar($kelasId, $idUser);
    }
} catch (Throwable $e) {
    error_log('[anggota/muat] ' . $e->getMessage());
    $galatMuat = 'Data anggota gagal dimuat. Silakan muat ulang halaman.';
}

$totalAnggota = count($anggota);
$totalAdmin = count(array_keys(array_column($anggota, 'role'), 'admin', true));
$labelKelas = trim((string) ($kelas['nama_kelas'] ?? ''));
?>

<?php
$memberPanel = 'rounded-3xl border border-[#D6D3D1] bg-white dark:border-stone-800 dark:bg-stone-900';
$memberFilter = 'inline-flex min-h-11 shrink-0 items-center justify-center whitespace-nowrap rounded-full border border-[#D6D3D1] bg-white px-4 py-2 text-xs text-[#57534E] transition hover:border-[#4F8A00] hover:text-[#365314]'
    . ' aria-[pressed=true]:border-[#7CCF00] aria-[pressed=true]:bg-[#ECFCCB] aria-[pressed=true]:font-semibold aria-[pressed=true]:text-[#365314]'
    . ' dark:border-stone-800 dark:bg-stone-900 dark:text-stone-400 dark:hover:border-stone-600 dark:hover:text-stone-100'
    . ' dark:aria-[pressed=true]:border-lime-500 dark:aria-[pressed=true]:bg-lime-500 dark:aria-[pressed=true]:text-lime-950';
?>
<!DOCTYPE html>
<html lang="<?= app_lang() ?>">
<head>
    <?php require __DIR__ . '/../components/head.php'; ?>
</head>
<body class="bg-[#F5F5F4] font-sans text-[#1C1917] antialiased [color-scheme:light] dark:bg-stone-950 dark:text-stone-100 dark:[color-scheme:dark]">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <div class="lg:ml-68">
        <?php require __DIR__ . '/../components/navbar.php'; ?>
        <main id="konten" class="workspace-content mx-auto max-w-7xl px-5 py-8 pt-4 sm:px-8 sm:pt-8 lg:px-10 lg:py-10 lg:pt-10">
            <section class="mb-4 flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between sm:gap-4">
                <h1 class="mt-1 text-3xl font-semibold tracking-tight sm:mt-0 sm:text-4xl">
                    <?= e(tr('Anggota kelas')) ?><span class="text-[#4F8A00] dark:text-lime-300">.</span>
                </h1>
                <p class="shrink-0 text-sm text-[#57534E] dark:text-stone-400">
                    <?php if ($labelKelas !== ''): ?><?= e($labelKelas) ?> · <?php endif; ?><?= $totalAnggota ?> <?= e(tr('anggota')) ?>
                </p>
            </section>

            <?php if ($pesanOk !== ''): ?>
                <p role="status" class="mb-4 rounded-2xl bg-[#ECFCCB] px-4 py-3 text-sm text-[#166534] dark:bg-lime-300/10 dark:text-lime-200">
                    <?= e($pesanOk) ?>
                </p>
            <?php endif; ?>

            <?php if ($galatAksi !== ''): ?>
                <p role="alert" class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm text-[#B91C1C] dark:bg-red-300/10 dark:text-red-300">
                    <?= e($galatAksi) ?>
                </p>
            <?php endif; ?>

            <?php if ($galatMuat !== ''): ?>
                <p role="alert" class="mb-4 rounded-2xl border border-[#B91C1C]/30 bg-red-50 px-4 py-3 text-sm text-[#B91C1C] dark:border-red-300/30 dark:bg-red-300/10 dark:text-red-300">
                    <?= e($galatMuat) ?>
                </p>
            <?php endif; ?>

            <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center">
                <div class="min-w-0 flex-1">
                    <label for="member-search" class="sr-only"><?= e(tr('Cari nama anggota')) ?></label>
                    <input id="member-search" type="search" autocomplete="off" placeholder="<?= e(tr('Cari nama anggota')) ?>"
                           class="block min-h-12 w-full rounded-2xl border border-[#D6D3D1] bg-white px-4 py-3 text-sm text-[#1C1917] placeholder:text-[#78716C] focus:border-[#4F8A00] focus:outline-2 focus:outline-offset-2 focus:outline-[#4F8A00] dark:border-stone-700 dark:bg-stone-900 dark:text-stone-100 dark:placeholder:text-stone-400 dark:focus:border-lime-300 dark:focus:outline-lime-300">
                </div>
                <div class="flex shrink-0 gap-2 overflow-x-auto" role="group" aria-label="<?= e(tr('Filter jabatan')) ?>">
                    <button type="button" data-member-filter="Semua" aria-pressed="true" class="<?= e($memberFilter) ?>"><?= e(tr('Semua')) ?></button>
                    <button type="button" data-member-filter="Admin kelas" aria-pressed="false" class="<?= e($memberFilter) ?>"><?= e(tr('Admin kelas')) ?></button>
                    <button type="button" data-member-filter="Mahasiswa" aria-pressed="false" class="<?= e($memberFilter) ?>"><?= e(tr('Mahasiswa')) ?></button>
                </div>
            </div>

            <p id="member-result" role="status" aria-live="polite" class="sr-only"><?= $totalAnggota ?> <?= e(tr('anggota')) ?></p>

            <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_21rem]">
                <section id="member-list" aria-label="<?= e(tr('Daftar anggota')) ?>" class="flex flex-col gap-3">
                    <?php if ($anggota === [] && $galatMuat === ''): ?>
                        <div class="<?= e($memberPanel) ?> px-6 py-14 text-center">
                            <span class="mx-auto flex size-12 items-center justify-center rounded-2xl bg-[#ECFCCB] text-[#365314] dark:bg-lime-300/10 dark:text-lime-300">
                                <?= icon('users') ?>
                            </span>
                            <h2 class="mt-4 text-lg font-semibold"><?= e(tr('Belum ada anggota lain.')) ?></h2>
                            <p class="mt-2 text-sm text-[#57534E] dark:text-stone-400">
                                <?= e(tr('Anggota kelas akan muncul di sini setelah bergabung.')) ?>
                            </p>
                        </div>
                    <?php endif; ?>

                    <?php foreach ($anggota as $m): ?>
                        <?php require __DIR__ . '/../components/member-card.php'; ?>
                    <?php endforeach; ?>

                    <div id="members-empty" class="<?= e($memberPanel) ?> hidden px-6 py-14 text-center">
                        <span class="mx-auto flex size-12 items-center justify-center rounded-2xl bg-[#ECFCCB] text-[#365314] dark:bg-lime-300/10 dark:text-lime-300">
                            <?= icon('users') ?>
                        </span>
                        <h2 class="mt-4 text-lg font-semibold"><?= e(tr('Tidak ada anggota yang cocok.')) ?></h2>
                        <p class="mt-2 text-sm text-[#57534E] dark:text-stone-400"><?= e(tr('Coba kata kunci atau filter lainnya.')) ?></p>
                        <button type="button" data-member-reset
                                class="mt-5 inline-flex min-h-11 items-center justify-center rounded-2xl bg-[#EEECE9] px-5 py-3 text-sm font-bold text-[#1C1917] transition hover:bg-[#D6D3D1] dark:bg-stone-800 dark:text-stone-200 dark:hover:bg-stone-700">
                            <?= e(tr('Reset filter')) ?>
                        </button>
                    </div>
                </section>

                <aside class="<?= e($memberPanel) ?> p-5 xl:sticky xl:top-24">
                    <h2 class="text-lg font-semibold"><?= e(tr('Tentang kelas')) ?></h2>
                    <dl class="mt-2 divide-y divide-[#D6D3D1] text-sm dark:divide-stone-800">
                        <div class="flex items-center justify-between gap-3 py-3">
                            <dt class="text-[#57534E] dark:text-stone-400"><?= e(tr('Kelas')) ?></dt>
                            <dd class="text-right font-medium"><?= e($labelKelas !== '' ? $labelKelas : '—') ?></dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-3">
                            <dt class="text-[#57534E] dark:text-stone-400">Semester</dt>
                            <dd class="text-right font-medium"><?= e($semester !== '' ? $semester : '—') ?></dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-3">
                            <dt class="text-[#57534E] dark:text-stone-400"><?= e(tr('Anggota')) ?></dt>
                            <dd class="text-right font-medium"><?= $totalAnggota ?></dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-3">
                            <dt class="text-[#57534E] dark:text-stone-400"><?= e(tr('Admin kelas')) ?></dt>
                            <dd class="text-right font-medium"><?= $totalAdmin ?></dd>
                        </div>
                    </dl>
                </aside>
            </div>

            <?php if ($isAdminKelas && $galatMuat === ''): ?>
                <?php require __DIR__ . '/../components/member-manage.php'; ?>
            <?php endif; ?>
        </main>
    </div>
    <?php require __DIR__ . '/../components/dock.php'; ?>
</body>
</html>
