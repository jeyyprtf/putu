<?php
$page = 'jadwal';
require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/../../components/form-dialog.php';

$user = require_login();
$kelasId = (int) ($user['id_kelas'] ?? 0);
if (($user['role'] ?? '') !== 'admin' || $kelasId < 1) {
    http_response_code(403);
    exit('Halaman ini khusus admin kelas.');
}

$mode = $_GET['mode'] ?? 'rutin';
$id = filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
$idSementara = filter_var($_GET['id_sementara'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
$asal = jadwal_tanggal($_GET['asal'] ?? null);
$tanggal = jadwal_tanggal($_GET['tanggal'] ?? null) ?? new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta'));
if (!in_array($mode, ['rutin', 'sementara', 'ubah'], true) || $id === false || $idSementara === false
    || ($mode === 'ubah' && ($id > 0 ? (!$asal || $idSementara > 0) : $idSementara === 0))
    || ($mode !== 'ubah' && $idSementara > 0) || ($mode === 'sementara' && $id > 0)) {
    http_response_code(404);
    exit('Jadwal tidak ditemukan.');
}

$edit = $id > 0;
$rutin = $mode === 'rutin';
$ubah = $mode === 'ubah';
$hapus = $rutin && $edit && ($_GET['hapus'] ?? '') === '1';
$dariAdmin = $rutin && ($_GET['kembali'] ?? '') === 'admin';
$days = [1 => 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
$title = $hapus ? 'Hapus jadwal rutin' : ($ubah ? 'Ubah pertemuan' : ($rutin ? ($edit ? 'Edit jadwal rutin' : 'Tambah jadwal rutin') : 'Tambah jadwal sementara'));
$formUrl = url('admin/jadwal', array_filter([
    'mode' => $mode, 'id' => $id, 'id_sementara' => $idSementara, 'asal' => $asal?->format('Y-m-d'),
    'tanggal' => $tanggal->format('Y-m-d'), 'hapus' => $hapus ? '1' : '', 'kembali' => $dariAdmin ? 'admin' : '',
]));
$agendaUrl = url('jadwal', ['tanggal' => $tanggal->format('Y-m-d')]);
$adminUrl = url('admin/admin', ['tab' => 'jadwal']);
$listUrl = $dariAdmin ? $adminUrl : $agendaUrl;
$form = [
    'id_matkul' => '', 'id_ruangan' => '', 'hari' => $tanggal->format('N'),
    'mode_pertemuan' => '', 'tautan_pertemuan' => '', 'jam_mulai' => '', 'jam_selesai' => '',
    'tanggal' => $tanggal->format('Y-m-d'), 'status' => 'dipindah',
];
$error = '';
$konteks = '';
$asalLabel = '';
$opsi = ['matkul' => [], 'ruangan' => []];

$aktif = $rutin;
try {
    $aktif = $rutin || jadwal_sementara_tersedia();
    if (!$aktif) {
        throw new InvalidArgumentException('Jadwal sementara belum aktif. Jalankan migrasi jadwal di folder docs terlebih dahulu.');
    }
    $asalRutin = $edit ? jadwal_ambil($kelasId, $id) : null;
    $perubahan = $ubah ? jadwal_perubahan_ambil($kelasId, $id, $asal?->format('Y-m-d'), $idSementara) : null;
    if (($edit && !$asalRutin) || ($idSementara > 0 && !$perubahan)
        || ($ubah && $edit && !$perubahan && (int) $asalRutin['hari'] !== (int) $asal->format('N'))) {
        http_response_code(404);
        exit('Pertemuan tidak ditemukan di kelasmu.');
    }

    $form = array_replace($form, array_intersect_key($asalRutin ?? [], $form));
    if ($ubah) {
        $tanggalAsal = $asal ?? jadwal_tanggal($perubahan['tanggal']);
        $asalLabel = $days[(int) $tanggalAsal->format('N')] . ', ' . date_id($tanggalAsal->format('Y-m-d'), true);
        $form['tanggal'] = $tanggalAsal->format('Y-m-d');
        if ($perubahan && $perubahan['status'] !== 'ditiadakan') {
            $form = array_replace($form, array_intersect_key($perubahan, $form));
        }
        $form['status'] = ($_GET['jenis'] ?? '') === 'ditiadakan' && $edit ? 'ditiadakan' : 'dipindah';
        $konteks = $perubahan['nama_matkul'] ?? $asalRutin['nama_matkul'];
    }

    if (is_post()) {
        if (!csrf_verify()) {
            throw new InvalidArgumentException('Sesi form kedaluwarsa. Muat ulang halaman lalu coba lagi.');
        }
        $aksi = post_str('aksi');
        if ($rutin && $edit && $aksi === 'hapus') {
            if (!jadwal_hapus($kelasId, $id)) {
                throw new InvalidArgumentException('Jadwal sudah tidak tersedia di kelasmu.');
            }
            $_SESSION['jadwal_pesan'] = 'Jadwal rutin berhasil dihapus.';
            form_dialog_redirect($listUrl);
        }
        if ($aksi !== 'simpan' || $hapus) {
            throw new InvalidArgumentException('Aksi jadwal tidak dikenal.');
        }
        foreach (array_keys($form) as $key) {
            $form[$key] = post_str($key);
        }
        if ($rutin) {
            jadwal_simpan($kelasId, $id, $form);
            if ($edit) {
                $_SESSION['jadwal_pesan'] = 'Jadwal rutin berhasil diperbarui.';
                form_dialog_redirect($listUrl);
            }
            $dipilih = $tanggal->modify('monday this week')->modify('+' . ((int) $form['hari'] - 1) . ' days');
            $_SESSION['jadwal_popup'] = true;
            form_dialog_redirect(url('jadwal', ['tanggal' => $dipilih->format('Y-m-d')]));
        }
        $tujuan = jadwal_sementara_simpan($kelasId, $id, $asal, $idSementara, $form);
        $_SESSION['jadwal_pesan'] = $ubah ? 'Perubahan pertemuan berhasil disimpan.' : 'Jadwal sementara berhasil ditambahkan.';
        form_dialog_redirect(url('jadwal', ['tanggal' => $tujuan]));
    }
} catch (InvalidArgumentException $e) {
    $error = $e->getMessage();
} catch (Throwable $e) {
    error_log('[admin/jadwal] ' . $e->getMessage());
    $error = 'Perubahan jadwal belum bisa diproses. Coba lagi nanti.';
}

try {
    $opsi = jadwal_opsi($kelasId);
} catch (Throwable $e) {
    error_log('[admin/jadwal] muat pilihan: ' . $e->getMessage());
    $error = $error ?: 'Pilihan jadwal belum bisa dimuat.';
}
$lengkap = $opsi['matkul'] !== [];
$siap = $aktif && ($lengkap || ($ubah && $edit));
$components = __DIR__ . '/../../components';
$judulHapus = $title;
$detailHapus = 'Hapus jadwal rutin ' . ($asalRutin['nama_matkul'] ?? '') . '? Pertemuan terkait juga akan dihapus.';
$formComponent = $hapus ? '/hapus-dialog.php' : '/jadwal-form.php';
if (form_dialog_request()) {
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
        <main id="konten" class="workspace-content mx-auto max-w-3xl px-5 py-8 sm:px-8">
            <div class="panel p-5 sm:p-7"><?php require $components . $formComponent; ?></div>
        </main>
    </div>
    <?php require $components . '/dock.php'; ?>
</body>
</html>
