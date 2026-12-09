<?php
$page = 'tugas';
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../admin_tugas.php';

$user = require_login();
if (!$user['class_active']) {
    redirect(url('pengaturan', ['panel' => 'paket']) . '#paket');
}
if (!tugas_pribadi_tersedia()) {
    http_response_code(503);
    exit('Tugas pribadi belum tersedia.');
}
$idUser = (int) $user['id_user'];
$kelasId = (int) $user['id_kelas'];
$edit = array_key_exists('edit', $_GET);
$id = $edit ? filter_var($_GET['edit'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : null;
if ($id === false) {
    http_response_code(404);
    exit('Tugas pribadi tidak ditemukan.');
}

$title = $edit ? 'Edit tugas pribadi' : 'Tambah tugas pribadi';
$formUrl = url('tugas-pribadi', $edit ? ['edit' => $id] : []);
$form = array_fill_keys(['judul', 'id_matkul', 'deskripsi', 'deadline', 'jenis'], '');
$matkul = [];
$error = '';
$galatMuat = false;

try {
    if (is_post()) {
        foreach ($form as $nama => $nilai) {
            $form[$nama] = post_str($nama);
        }
        if (!csrf_verify()) {
            http_response_code(403);
            $error = 'Sesi form kedaluwarsa. Muat ulang halaman lalu coba lagi.';
        } elseif (tugas_pribadi_simpan($idUser, $kelasId, $id, $form)) {
            redirect(url('tugas', ['ok' => $edit ? 'pribadi-edit' : 'pribadi-baru']));
        } else {
            $error = 'Tugas tidak dapat disimpan. Periksa kembali pilihan mata kuliah atau buka ulang tugas.';
        }
    } elseif ($edit) {
        $record = tugas_pribadi_ambil($idUser, $kelasId, $id);
        if ($record === null) {
            http_response_code(404);
            exit('Tugas pribadi tidak ditemukan.');
        }
        $form = array_map(static fn ($value): string => (string) $value, $record);
    }
} catch (InvalidArgumentException $e) {
    http_response_code(422);
    $error = $e->getMessage();
} catch (Throwable $e) {
    error_log('[tugas pribadi] ' . $e->getMessage());
    $error = 'Tugas pribadi belum bisa diproses. Coba lagi nanti.';
    $galatMuat = !is_post();
}

try {
    $matkul = admin_tugas_matkul($kelasId);
} catch (Throwable $e) {
    error_log('[tugas pribadi:matkul] ' . $e->getMessage());
    $error = 'Daftar mata kuliah belum bisa dimuat. Muat ulang halaman.';
    $galatMuat = true;
}

$fieldClass = 'min-h-11 w-full rounded-2xl border border-[#D6D3D1] bg-[#F5F5F4] px-4 py-3 text-sm text-[#1C1917]'
    . ' dark:border-stone-700 dark:bg-stone-950 dark:text-stone-100';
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
        <main id="konten" class="workspace-content mx-auto max-w-3xl px-5 py-8 pt-4 sm:px-8 sm:pt-8 lg:py-10">
            <h1 class="mb-5 text-3xl font-semibold tracking-tight"><?= e(tr($title)) ?><span class="text-[#4F8A00] dark:text-lime-300">.</span></h1>
            <?php if ($error !== ''): ?>
                <p role="alert" class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm text-red-800 dark:bg-red-300/10 dark:text-red-300"><?= e(tr($error)) ?></p>
            <?php endif; ?>
            <form action="<?= e($formUrl) ?>" method="POST" class="panel space-y-5 p-5 sm:p-7">
                <?= csrf_field() ?>
                <div>
                    <label for="judul" class="mb-2 block text-sm font-medium"><?= e(tr('Judul')) ?></label>
                    <input id="judul" name="judul" type="text" required maxlength="200" value="<?= e($form['judul']) ?>" class="<?= e($fieldClass) ?>">
                </div>
                <div>
                    <label for="id_matkul" class="mb-2 block text-sm font-medium"><?= e(tr('Mata kuliah')) ?></label>
                    <select id="id_matkul" name="id_matkul" class="<?= e($fieldClass) ?>">
                        <option value=""><?= e(tr('Pilih mata kuliah')) ?></option>
                        <?php foreach ($matkul as $m): ?>
                            <option value="<?= e($m['id_matkul']) ?>" <?= $form['id_matkul'] === (string) $m['id_matkul'] ? 'selected' : '' ?>><?= e($m['nama_matkul']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="deskripsi" class="mb-2 block text-sm font-medium"><?= e(tr('Petunjuk tugas')) ?></label>
                    <textarea id="deskripsi" name="deskripsi" rows="4" class="<?= e($fieldClass) ?> resize-y"><?= e($form['deskripsi']) ?></textarea>
                </div>
                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="deadline" class="mb-2 block text-sm font-medium">Deadline (WIB)</label>
                        <input id="deadline" name="deadline" type="datetime-local" value="<?= e($form['deadline']) ?>" class="<?= e($fieldClass) ?>">
                    </div>
                    <div>
                        <label for="jenis" class="mb-2 block text-sm font-medium"><?= e(tr('Jenis tugas')) ?></label>
                        <select id="jenis" name="jenis" class="<?= e($fieldClass) ?>">
                            <option value=""><?= e(tr('Pilih jenis tugas')) ?></option>
                            <?php foreach (['tugas', 'praktikum', 'proyek'] as $jenis): ?>
                                <option value="<?= e($jenis) ?>" <?= $form['jenis'] === $jenis ? 'selected' : '' ?>><?= e(tugas_label_jenis($jenis)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="flex flex-wrap justify-end gap-2">
                    <a href="<?= e(url('tugas')) ?>" class="button button-secondary"><?= e(tr('Batal')) ?></a>
                    <button type="submit" class="button" <?= $galatMuat ? 'disabled' : '' ?>><?= e(tr('Simpan')) ?></button>
                </div>
            </form>
        </main>
    </div>
    <?php require __DIR__ . '/../components/dock.php'; ?>
</body>
</html>
