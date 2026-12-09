<?php
$page = 'admin';
$title = 'Kelola data akademik';
require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/../../akademik.php';
require_once __DIR__ . '/../../adminJadwal.php';
require_once __DIR__ . '/../../components/form-dialog.php';

// Guard
$user = require_login();
$idUser = (int) $user['id_user'];
$kelasId = (int) $user['id_kelas'];

if (($user['role'] ?? '') !== 'admin' || $kelasId <= 0) {
    redirect(url('dashboard'));
    exit;
}

// Tab dan mode tampilan
$route = 'admin/admin';
$tabs = akademik_tabs() + ['jadwal' => ['label' => 'Jadwal', 'id' => 'id_jadwal', 'nama' => 'nama_matkul']];
$tab = $_GET['tab'] ?? 'matkul';
if ($tab === 'dosen' && !is_post()) {
    redirect(url($route, ['tab' => 'matkul']));
}
$mode = $_GET['mode'] ?? 'daftar';

if (!is_string($tab) || !isset($tabs[$tab]) || !in_array($mode, ['daftar', 'tambah', 'edit', 'hapus'], true)) {
    http_response_code(404);
    exit('Halaman tidak ditemukan.');
}

$jadwalTab = $tab === 'jadwal';
if ($jadwalTab && ($mode !== 'daftar' || is_post())) {
    http_response_code(404);
    exit('Halaman tidak ditemukan.');
}
$meta = $tabs[$tab];
$label = strtolower($meta['label']);
$listUrl = url($route, ['tab' => $tab]);
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$form = array_fill_keys($meta['kolom'] ?? [], '');
$rows = [];
$dosenKelas = [];
$error = '';
$flash = $jadwalTab ? 'jadwal_pesan' : 'akademik_pesan';
$ok = form_dialog_request() ? '' : ($_SESSION[$flash] ?? '');
if (!form_dialog_request()) unset($_SESSION[$flash]);

// Aksi POST
if (is_post()) {
    try {
        $aksi = post_str('aksi');

        if (in_array($mode, ['tambah', 'edit'], true)) {
            foreach ($meta['kolom'] as $kolom) {
                $form[$kolom] = trim(post_str($kolom));
            }
            if ($tab === 'matkul') {
                $form['nama_dosen'] = post_str('nama_dosen');
            }
        }
        if (!csrf_verify()) {
            throw new DomainException('Sesi form kedaluwarsa. Muat ulang lalu coba lagi.');
        }

        $aksiForm = $mode === 'daftar' ? 'hapus' : $mode;
        if ($aksi !== $aksiForm) {
            throw new DomainException('Aksi tidak sesuai dengan formulir.');
        }
        if ($aksi === 'hapus' && $mode === 'daftar') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        }

        akademik_simpan($tab, $aksi, $idUser, $kelasId, $id ?: null, $form);
        $hasil = ['tambah' => 'ditambahkan', 'edit' => 'diperbarui', 'hapus' => 'dihapus'];
        $_SESSION['akademik_pesan'] = $meta['label'] . ' berhasil ' . $hasil[$aksi] . '.';
        form_dialog_redirect($listUrl);
    } catch (DomainException $e) {
        $error = $e->getMessage();
    } catch (Throwable $e) {
        error_log('[admin/akademik] ' . $e->getMessage());
        $error = match ((string) $e->getCode()) {
            '23503' => 'Data masih dipakai oleh jadwal atau tugas sehingga belum bisa dihapus.',
            '23505' => 'Data dengan kombinasi nilai tersebut sudah terdaftar.',
            default => 'Perubahan gagal disimpan. Silakan coba lagi.',
        };
    }
}

// Muat data. Saat validasi POST gagal, form mempertahankan isian pengguna.
try {
    if (($mode === 'edit' && !is_post()) || $mode === 'hapus') {
        $record = $id ? (akademik_data($tab, $kelasId, $id)[0] ?? null) : null;
        if ($record) {
            $form = $record;
        } else {
            $mode = 'daftar';
            $error = 'Data yang ingin diedit tidak ditemukan.';
        }
    }
    if ($tab === 'matkul' && in_array($mode, ['tambah', 'edit'], true)) {
        $dosenKelas = db_all('SELECT id_dosen, nama_dosen FROM dosen WHERE id_kelas = :kelas ORDER BY nama_dosen, id_dosen', ['kelas' => $kelasId]);
    }
    if ($mode === 'daftar') {
        $rows = $jadwalTab ? jadwal_admin_daftar($kelasId) : akademik_data($tab, $kelasId);
    }
} catch (Throwable $e) {
    error_log('[admin/akademik/muat] ' . $e->getMessage());
    $mode = 'daftar';
    $error = trim($error . ' Data gagal dimuat. Silakan muat ulang halaman.');
}

$kelompokDaftar = $rows === [] ? [] : [$rows];
$namaHari = [1 => 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
if ($jadwalTab) {
    $kelompokDaftar = [];
    // jadwal_admin_daftar() sudah mengurutkan jadwal berdasarkan hari dan jam mulai.
    foreach ($rows as $row) {
        $kelompokDaftar[(int) $row['hari']][] = $row;
    }
}
$tagNama = $jadwalTab ? 'h3' : 'h2';

$judul = $mode === 'daftar' ? tr($title) : tr(ucfirst($mode)) . ' ' . tr($label);
$judulHapus = $judul;
$detailHapus = $mode === 'hapus' ? sprintf(tr('Hapus %s dari data kelasmu?'), $form[$meta['nama']]) : '';
$formComponent = $mode === 'hapus' ? '/hapus-dialog.php' : '/akademik-form-dialog.php';
$components = __DIR__ . '/../../components';
$tanggal = jadwal_tanggal($_GET['tanggal'] ?? null)?->format('Y-m-d');
$addUrl = $jadwalTab
    ? url('admin/jadwal', array_filter(['kembali' => 'admin', 'tanggal' => $tanggal]))
    : url($route, ['tab' => $tab, 'mode' => 'tambah']);
$formUrl = url($route, array_filter(['tab' => $tab, 'mode' => $mode, 'id' => $id ?: null]));
if (form_dialog_request() && $mode !== 'daftar') {
    header('Cache-Control: no-store');
    require $components . $formComponent;
    return;
}
?>
<!DOCTYPE html>
<html lang="<?= app_lang() ?>">
<head><?php require $components . '/head.php'; ?></head>
<body data-academic-theme class="bg-[#F5F5F4] font-sans text-[#1C1917] antialiased [color-scheme:light] dark:bg-stone-950 dark:text-stone-100 dark:[color-scheme:dark]">
    <?php require $components . '/sidebar.php'; ?>
    <div class="lg:ml-68">
        <?php require $components . '/navbar.php'; ?>
        <main id="konten" class="workspace-content mx-auto max-w-7xl px-5 py-6 sm:px-8 lg:px-10 lg:py-10">
            <?php if ($mode !== 'daftar'): ?>
                <a href="<?= e($listUrl) ?>" class="mb-3 inline-flex min-h-11 items-center gap-2 text-sm text-[#57534E] dark:text-stone-400">
                    <?= icon('back', 'size-4') ?> <?= e(tr($meta['label'])) ?>
                </a>
            <?php endif; ?>

            <header class="mb-6 flex flex-wrap items-center justify-between gap-3 sm:mb-8">
                <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">
                    <?= e($judul) ?><span class="text-[#4F8A00] dark:text-lime-300">.</span>
                </h1>
                <?php if ($mode === 'daftar' && $user['class_active']): ?>
                    <a href="<?= e($addUrl) ?>" data-putu-dialog
                       <?= $jadwalTab && ($_GET['buka'] ?? '') === 'tambah' ? 'data-dialog-auto-open' : '' ?>
                       class="button page-add ml-auto" aria-label="<?= e(tr('Tambah ') . $label) ?>">
                        <?= icon('plus', 'page-add-icon') ?>
                        <span class="page-add-label"><?= e(tr('Tambah')) ?> <?= e(tr($label)) ?></span>
                    </a>
                <?php endif; ?>
            </header>

            <nav aria-label="<?= e(tr('Jenis data akademik')) ?>" class="mb-4 flex flex-wrap gap-2 sm:gap-4">
                <?php foreach ($tabs as $key => $item): ?>
                    <a href="<?= e(url($route, ['tab' => $key])) ?>"
                       <?= $tab === $key ? 'aria-current="page"' : '' ?>
                       class="filter-tab rounded-xl! px-2! sm:px-4!">
                        <?= e(tr($item['label'])) ?>
                    </a>
                <?php endforeach; ?>
            </nav>

            <div class="mb-6 flex flex-wrap items-baseline justify-between gap-x-3 text-sm leading-6 text-[#57534E] dark:text-stone-400">
                <p><?= $jadwalTab ? tr('Jadwal rutin mingguan kelasmu.') : tr('Data akademik kelasmu.') ?></p>
                <?php if ($mode === 'daftar' && !$jadwalTab && $error === ''): ?>
                    <p><?= count($rows) ?> <?= e(tr($label)) ?> </p>
                <?php endif; ?>
            </div>
            <?php if ($error !== ''): ?>
                <p role="alert" class="mb-4 rounded-xl bg-[#FEF2F2] dark:bg-red-300/10 p-3 text-sm text-[#B91C1C] dark:text-red-300"><?= e(tr($error)) ?></p>
            <?php endif; ?>
            <?php if ($ok !== ''): ?>
                <p role="status" class="mb-4 rounded-xl bg-[#ECFCCB] dark:bg-lime-300/10 p-3 text-sm text-[#365314] dark:text-lime-200"><?= e(tr($ok)) ?></p>
            <?php endif; ?>

            <?php if ($mode !== 'daftar'): ?>
                <div class="panel max-w-2xl p-5"><?php require $components . $formComponent; ?></div>
            <?php else: ?>
                <section aria-label="<?= e('Daftar ' . $label) ?>" class="grid <?= $jadwalTab ? 'gap-5' : 'gap-3' ?>">
                    <?php if ($rows === [] && $error === ''): ?>
                        <p class="panel p-5 text-sm text-[#57534E] dark:text-stone-400"><?= e(tr('Belum ada data')) ?> <?= e(tr($label)) ?>.</p>
                    <?php endif; ?>

                    <?php foreach ($kelompokDaftar as $hari => $daftar): ?>
                        <div class="grid gap-3">
                            <?php if ($jadwalTab): ?>
                                <div class="flex items-baseline justify-between gap-3">
                                    <h2 class="text-sm font-semibold sm:text-base"><?= e($namaHari[$hari]) ?></h2>
                                    <p class="text-sm text-[#57534E] dark:text-stone-400"><?= count($daftar) ?> <?= e(tr('pertemuan')) ?></p>
                                </div>
                            <?php endif; ?>
                            <?php foreach ($daftar as $row): ?>
                                <article class="panel grid grid-cols-[minmax(0,1fr)_auto] items-center gap-2 p-4 sm:gap-4 lg:p-5">
                                    <div class="min-w-0">
                                        <<?= $tagNama ?> class="break-words font-semibold"><?= e($row[$meta['nama']]) ?></<?= $tagNama ?>>
                                        <?php if ($tab === 'matkul'): ?>
                                            <p class="mt-1 text-sm text-[#57534E] dark:text-stone-400">
                                                <?= (int) $row['sks'] ?> <?= e(tr('SKS · Semester')) ?> <?= (int) $row['semester'] ?>
                                                · <?= e($row['nama_dosen'] ?? tr('Pengampu belum ditentukan')) ?>
                                            </p>
                                        <?php elseif ($jadwalTab): ?>
                                            <p class="mt-1 break-words text-sm text-[#57534E] dark:text-stone-400">
                                                <?= e($row['mulai'] . '–' . $row['selesai'] . ' WIB') ?>
                                                · <?= e($row['nama_dosen'] ?? tr('Pengampu belum ditentukan')) ?> · <?= e(ucfirst($row['mode_pertemuan'])) ?>
                                                <?php if ($row['nama_ruangan'] !== null): ?> · <?= e($row['nama_ruangan']) ?><?php endif; ?>
                                            </p>
                                        <?php elseif ($tab === 'ruang'): ?>
                                            <p class="mt-1 break-words text-sm text-[#57534E] dark:text-stone-400">
                                                <?= e($row['gedung']) ?>
                                                <?php if ($row['kapasitas'] !== null): ?> · <?= (int) $row['kapasitas'] ?> <?= e(tr('orang')) ?><?php endif; ?>
                                            </p>
                                        <?php endif; ?>
                                    </div>

                                    <?php if ($user['class_active']): ?>
                                        <?php $editUrl = $jadwalTab ? url('admin/jadwal', ['id' => $row[$meta['id']], 'kembali' => 'admin'])
                                            : url($route, ['tab' => $tab, 'mode' => 'edit', 'id' => $row[$meta['id']]]); ?>
                                        <div class="flex shrink-0 gap-1 sm:gap-2">
                                            <a href="<?= e($editUrl) ?>" data-putu-dialog
                                               class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl border border-[#D6D3D1] dark:border-stone-700 px-3 text-xs font-semibold text-[#44403C] dark:text-stone-300 hover:bg-[#EEECE9] dark:hover:bg-stone-800">
                                                <?= icon('edit', 'size-4') ?> Edit
                                            </a>
                                            <?php $hapusUrl = $jadwalTab ? url('admin/jadwal', ['id' => $row[$meta['id']], 'kembali' => 'admin', 'hapus' => '1'])
                                                : url($route, ['tab' => $tab, 'mode' => 'hapus', 'id' => $row[$meta['id']]]); ?>
                                            <a href="<?= e($hapusUrl) ?>" data-putu-dialog
                                               class="inline-flex min-h-11 items-center justify-center gap-1 rounded-xl border border-[#FCA5A5] dark:border-red-400/40 px-2 text-xs font-semibold text-[#B91C1C] dark:text-red-400 hover:bg-[#FEF2F2] dark:hover:bg-red-400/10 sm:px-3">
                                                <?= icon('trash', 'size-4') ?> <?= e(tr('Hapus')) ?>
                                            </a>
                                        </div>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>
        </main>
    </div>
    <?php require $components . '/dock.php'; ?>
    <?php require $components . '/dialog-shell.php'; ?>
</body>
</html>
