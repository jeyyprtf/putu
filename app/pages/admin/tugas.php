<?php
$page = 'admin-tugas';

require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/../../admin_tugas.php';

$user = require_login();

$idUser = (int) $user['id_user'];
$kelasId = (int) $user['id_kelas'];

if (($user['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Akses hanya untuk administrator kelas.');
}

// Mode edit melalui URL ?edit=ID
$editRaw = $_GET['edit'] ?? '';
$editId = is_string($editRaw) && ctype_digit($editRaw)
    ? (int) $editRaw
    : 0;

$isEdit = $editId > 0;

$title = $isEdit ? 'Edit tugas' : 'Tambah tugas';

$judul = '';
$matkulId = 0;
$deskripsi = '';
$deadline = '';
$jenis = 'tugas';

$jenisPilihan = ['tugas', 'praktikum', 'proyek'];

$error = '';
$galatMuat = '';

$okKey = $_GET['ok'] ?? '';
$ok = is_string($okKey) && $okKey === 'terbit';

$kelas = null;
$matkul = [];

// ------------------------------------------------ Aksi POST

if (is_post()) {
    $aksi = post_str('aksi');

    try {
        if (!csrf_verify()) {
            throw new InvalidArgumentException(
                'Sesi form kedaluwarsa. Muat ulang halaman.'
            );
        }

        if ($aksi === 'nonaktifkan') {
            $idRaw = post_str('id_tugas');

            $idTugas = ctype_digit($idRaw)
                ? (int) $idRaw
                : 0;

            if (!admin_tugas_nonaktifkan($kelasId, $idUser, $idTugas)) {
                throw new InvalidArgumentException(
                    'Tugas tidak ditemukan atau tidak dapat dinonaktifkan.'
                );
            }

            redirect(url('tugas', ['ok' => 'nonaktif']));

        } elseif ($aksi === 'simpan') {
            $judul = post_str('judul');

            $matkulRaw = post_str('id_matkul');
            $matkulId = ctype_digit($matkulRaw)
                ? (int) $matkulRaw
                : 0;

            $deskripsi = post_str('deskripsi');
            $deadline = post_str('deadline');
            $jenis = post_str('jenis');

            if ($isEdit) {
                $berhasil = admin_tugas_update(
                    $kelasId, $idUser, $editId, $matkulId, $judul, $deskripsi, $deadline, $jenis
                );

                if (!$berhasil) {
                    throw new InvalidArgumentException(
                        'Tugas tidak ditemukan atau tidak dapat diedit.'
                    );
                }

                redirect(url('tugas', ['ok' => 'edit']));
            }

            admin_tugas_simpan(
                $kelasId, $idUser, $matkulId, $judul, $deskripsi, $deadline, $jenis
            );

            redirect(url('admin/tugas', ['ok' => 'terbit']));

        } else {
            throw new InvalidArgumentException('Aksi tidak dikenal.');
        }

    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();

    } catch (Throwable $e) {
        error_log('[admin_tugas] ' . $e->getMessage());

        $error = 'Operasi tugas gagal. Silakan coba lagi.';
    }
}

// ------------------------------------------------ Muat data

try {
    $kelas = admin_tugas_kelas($kelasId);
    $matkul = admin_tugas_matkul($kelasId);
    if ($isEdit && !is_post()) {
        $tugasEdit = admin_tugas_detail(
            $kelasId, $idUser, $editId
        );
        if (!$tugasEdit) {
            http_response_code(404);
            exit('Tugas tidak ditemukan.');
        }
        $judul = (string) $tugasEdit['judul_tugas'];
        $matkulId = (int) $tugasEdit['id_matkul'];
        $deskripsi = (string) $tugasEdit['deskripsi'];
        $deadline = (string) $tugasEdit['deadline_form'];
        $jenis = (string) $tugasEdit['jenis_tugas'];
    }
} catch (Throwable $e) {
    error_log('[admin_tugas] muat: ' . $e->getMessage());
    $galatMuat = 'Data tugas belum bisa dimuat.';
}

$labelKelas = trim((string) ($kelas['nama_kelas'] ?? ''));

// ------------------------------------------------ Pesan status

$toast = null;

if ($ok) {
    $toast = [
        'type' => 'success',
        'message' => 'Tugas berhasil diterbitkan.',
    ];
} elseif ($error !== '') {
    $toast = [
        'type' => 'error',
        'message' => $error,
    ];
} elseif ($galatMuat !== '') {
    $toast = [
        'type' => 'error',
        'message' => $galatMuat,
    ];
}

?>
<?php
$adminTaskPanel = 'min-w-0 rounded-3xl border border-[#D6D3D1] bg-white dark:border-stone-800 dark:bg-stone-900';
$adminTaskField = 'block min-h-12 w-full min-w-0 rounded-2xl border border-[#D6D3D1] bg-white px-4 py-3 text-sm text-[#1C1917] placeholder:text-[#78716C]'
    . ' focus:border-[#4F8A00] focus:outline-2 focus:outline-offset-2 focus:outline-[#4F8A00]'
    . ' dark:border-stone-700 dark:bg-stone-900 dark:text-stone-100 dark:placeholder:text-stone-400 dark:focus:border-lime-300 dark:focus:outline-lime-300';
?>
<!DOCTYPE html>
<html lang="<?= app_lang() ?>">
<head>
    <?php require __DIR__ . '/../../components/head.php'; ?>
</head>
<body class="bg-[#F5F5F4] font-sans text-[#1C1917] antialiased [color-scheme:light] dark:bg-stone-950 dark:text-stone-100 dark:[color-scheme:dark]">
    <?php require __DIR__ . '/../../components/sidebar.php'; ?>

    <div class="lg:ml-68">
        <?php require __DIR__ . '/../../components/navbar.php'; ?>

        <main id="konten" class="workspace-content mx-auto max-w-7xl px-5 py-8 pt-4 sm:px-8 sm:pt-8 lg:px-10 lg:py-10 lg:pt-10">
            <a href="<?= e(url('tugas')) ?>" class="mb-8 inline-flex min-h-11 items-center gap-2 text-sm font-medium text-[#57534E] transition hover:text-[#365314] dark:text-stone-400 dark:hover:text-stone-100">
                <span aria-hidden="true">←</span> <?= e(tr('Daftar tugas')) ?>
            </a>

            <section class="mb-8">
                <p class="mb-3 text-xs font-bold uppercase tracking-wide text-[#365314] dark:text-lime-300">
                    Administrator
                </p>
                <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">
                    <?= $isEdit ? tr('Edit tugas') : tr('Tambah tugas') ?><span class="text-[#4F8A00] dark:text-lime-300">.</span>
                </h1>
                <p class="mt-3 text-sm text-[#57534E] dark:text-stone-400">
                    <?= e(tr('Berikan petunjuk yang jelas untuk kelas')) ?> <?= e($labelKelas !== '' ? $labelKelas : 'Anda') ?>.
                </p>
            </section>

            <?php if ($toast !== null): ?>
                <div id="toast" role="<?= $toast['type'] === 'success' ? 'status' : 'alert' ?>"
                     class="mb-5 rounded-2xl border px-4 py-3 text-sm
                         <?= $toast['type'] === 'success'
                             ? 'border-[#4F8A00]/30 bg-[#ECFCCB] text-[#166534] dark:border-lime-300/30 dark:bg-lime-300/10 dark:text-lime-200'
                             : 'border-[#B91C1C]/30 bg-red-50 text-[#B91C1C] dark:border-red-300/30 dark:bg-red-300/10 dark:text-red-300' ?>">
                    <?= e($toast['message']) ?>
                </div>
            <?php endif; ?>

            <form action="<?= e($isEdit ? url('admin/tugas', ['edit' => $editId]) : url('admin/tugas')) ?>"
                  method="POST" id="form-tugas" class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_21rem]">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="simpan">

                <section class="<?= e($adminTaskPanel) ?> p-5 sm:p-7">
                    <h2 class="mb-6 text-xl font-semibold"><?= e(tr('Informasi tugas')) ?></h2>
                    <div class="space-y-6">
                        <div>
                            <label for="judul" class="mb-2 block text-sm font-medium">
                                <?= e(tr('Judul')) ?> <span class="text-[#B91C1C] dark:text-red-400">*</span>
                            </label>
                            <input id="judul" name="judul" type="text" required maxlength="200"
                                   value="<?= e($judul) ?>" placeholder="<?= e(tr('Masukkan judul tugas')) ?>"
                                   class="<?= e($adminTaskField) ?>">
                        </div>

                        <div>
                            <label for="id_matkul" class="mb-2 block text-sm font-medium">
                                <?= e(tr('Mata kuliah')) ?> <span class="text-[#B91C1C] dark:text-red-400">*</span>
                            </label>
                            <select id="id_matkul" name="id_matkul" required class="<?= e($adminTaskField) ?>">
                                <option value=""><?= e(tr('Pilih mata kuliah')) ?></option>
                                <?php foreach ($matkul as $m): ?>
                                    <option value="<?= (int) $m['id_matkul'] ?>" <?= $matkulId === (int) $m['id_matkul'] ? 'selected' : '' ?>>
                                        <?= e($m['nama_matkul']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label for="deskripsi" class="mb-2 block text-sm font-medium">
                                <?= e(tr('Petunjuk pengerjaan')) ?> <span class="text-[#B91C1C] dark:text-red-400">*</span>
                            </label>
                            <textarea id="deskripsi" name="deskripsi" rows="10" required
                                      placeholder="<?= e(tr('Tuliskan petunjuk pengerjaan tugas...')) ?>"
                                      class="<?= e($adminTaskField) ?> resize-y leading-relaxed"><?= e($deskripsi) ?></textarea>
                        </div>
                    </div>
                </section>

                <div class="min-w-0 space-y-5">
                    <section class="<?= e($adminTaskPanel) ?> p-5 sm:p-6">
                        <h2 class="mb-6 text-xl font-semibold"><?= e(tr('Tenggat dan jenis')) ?></h2>
                        <div class="space-y-6">
                            <div>
                                <label for="deadline" class="mb-2 block text-sm font-medium">
                                    <?= e(tr('Deadline · tanggal')) ?> &amp; <?= e(tr('waktu')) ?> <span class="text-[#B91C1C] dark:text-red-400">*</span>
                                </label>
                                <input id="deadline" name="deadline" type="datetime-local" required
                                       value="<?= e($deadline) ?>" class="<?= e($adminTaskField) ?>">
                                <p class="mt-3 text-xs leading-relaxed text-[#57534E] dark:text-stone-500">
                                    <?= e(tr('Zona waktu WIB · tentukan tenggat sebelum diterbitkan.')) ?>
                                </p>
                            </div>

                            <div>
                                <label for="jenis" class="mb-2 block text-sm font-medium">
                                    <?= e(tr('Jenis tugas')) ?> <span class="text-[#B91C1C] dark:text-red-400">*</span>
                                </label>
                                <select id="jenis" name="jenis" required class="<?= e($adminTaskField) ?>">
                                    <?php foreach ($jenisPilihan as $pilihan): ?>
                                        <option value="<?= e($pilihan) ?>" <?= $jenis === $pilihan ? 'selected' : '' ?>>
                                            <?= e(tr(ucfirst($pilihan))) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>

                                <div class="mt-4 flex flex-wrap gap-2" role="group" aria-label="<?= e(tr('Pilih jenis tugas')) ?>">
                                    <?php foreach ($jenisPilihan as $pilihan): ?>
                                        <button type="button" data-jenis="<?= e($pilihan) ?>" aria-pressed="false"
                                                class="rounded-xl border border-[#D6D3D1] px-3 py-2 text-xs font-medium text-[#57534E] transition hover:border-[#4F8A00] hover:text-[#365314]
                                                       aria-[pressed=true]:border-[#4F8A00] aria-[pressed=true]:bg-[#ECFCCB] aria-[pressed=true]:text-[#365314]
                                                       dark:border-stone-700 dark:text-stone-400 dark:hover:border-stone-500 dark:hover:text-white
                                                       dark:aria-[pressed=true]:border-lime-300 dark:aria-[pressed=true]:bg-lime-300/10 dark:aria-[pressed=true]:text-lime-200">
                                            <?= e(tr(ucfirst($pilihan))) ?>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </section>

                    <section class="<?= e($adminTaskPanel) ?> p-5 sm:p-6">
                        <h2 class="mb-4 text-xl font-semibold"><?= e(tr('Terbitkan ke kelas')) ?></h2>
                        <p class="mb-5 text-xs leading-relaxed text-[#57534E] dark:text-stone-400">
                            <span class="text-[#B91C1C] dark:text-red-400">*</span> <?= e(tr('Wajib diisi. Tugas yang diterbitkan akan muncul di daftar tugas mahasiswa.')) ?>
                        </p>
                        <div class="space-y-3">
                            <button type="submit" <?= $galatMuat !== '' || $matkul === [] ? 'disabled' : '' ?>
                                    class="inline-flex min-h-11 w-full items-center justify-center rounded-2xl bg-[#7CCF00] px-5 py-3 text-sm font-bold text-[#1E240E] transition hover:bg-[#BBF451] disabled:cursor-not-allowed disabled:opacity-50 dark:bg-lime-500 dark:text-lime-950 dark:hover:bg-lime-400">
                                <?= e(tr('Simpan')) ?>
                            </button>
                            <a href="<?= e(url('tugas')) ?>"
                               class="inline-flex min-h-11 w-full items-center justify-center rounded-2xl bg-[#EEECE9] px-5 py-3 text-sm font-bold text-[#1C1917] transition hover:bg-[#D6D3D1] dark:bg-stone-800 dark:text-stone-200 dark:hover:bg-stone-700">
                                <?= e(tr('Batal')) ?>
                            </a>
                        </div>
                    </section>
                </div>
            </form>
        </main>
    </div>
    <?php require __DIR__ . '/../../components/dock.php'; ?>
</body>
</html>