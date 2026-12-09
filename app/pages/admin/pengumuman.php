<?php
/** Form tambah dan edit pengumuman untuk admin kelas. */
$page = 'pengumuman';
require_once __DIR__ . '/../../bootstrap.php';

$user = require_login();
$kelasId = (int) ($user['id_kelas'] ?? 0);
if (($user['role'] ?? '') !== 'admin' || $kelasId < 1) {
    http_response_code(403);
    exit('Halaman ini khusus admin kelas.');
}

$edit = array_key_exists('id', $_GET);
$id = $edit ? filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : null;
if ($edit && $id === false) {
    http_response_code(404);
    exit('Pengumuman tidak ditemukan di kelasmu.');
}
$title = $edit ? 'Edit pengumuman' : 'Tambah pengumuman';
$formUrl = url('admin/pengumuman', $edit ? ['id' => $id] : []);
$form = ['judul' => '', 'isi' => '', 'penting' => false];
$error = '';

try {
    // Isi form saat admin membuka halaman edit.
    if ($edit && !is_post()) {
        $data = pengumuman_ambil($id, $kelasId);
        if ($data === null) {
            http_response_code(404);
            exit('Pengumuman tidak ditemukan di kelasmu.');
        }
        $form = [
            'judul' => $data['judul'],
            'isi' => $data['isi_pengumuman'],
            'penting' => in_array($data['is_penting'], [true, 1, '1', 't', 'true'], true),
        ];
    }

    // Pertahankan input pengguna jika validasi gagal.
    if (is_post()) {
        $form['judul'] = trim(preg_replace('/\s+/u', ' ', post_str('judul')) ?? '');
        $isiMentah = is_string($_POST['isi'] ?? null) ? $_POST['isi'] : '';
        $form['isi'] = trim(str_replace("\r\n", "\n", $isiMentah));
        $form['penting'] = ($_POST['is_penting'] ?? '') === '1';
        $panjangJudul = text_length($form['judul']);
        $panjangIsi = text_length($form['isi'], allowNewline: true);

        if (!csrf_verify()) {
            $error = 'Sesi form kedaluwarsa. Muat ulang halaman lalu coba lagi.';
        } elseif ($panjangJudul === null || $panjangJudul < 3 || $panjangJudul > 200) {
            $error = 'Judul harus 3–200 karakter.';
        } elseif ($panjangIsi === null || $panjangIsi < 1 || $panjangIsi > 5000) {
            $error = 'Isi pengumuman harus 1–5000 karakter (tanpa karakter kontrol).';
        } elseif ($edit) {
            if (pengumuman_ubah($id, $kelasId, $form['judul'], $form['isi'], $form['penting'])) {
                redirect(url('pengumuman', ['ok' => 'diubah', 'id' => $id]));
                exit;
            }
            http_response_code(404);
            $error = 'Pengumuman tidak ditemukan di kelasmu.';
        } else {
            pengumuman_buat($kelasId, (int) $user['id_user'], $form['judul'], $form['isi'], $form['penting']);
            redirect(url('pengumuman', ['ok' => 'dibuat']));
            exit;
        }
    }
} catch (Throwable $e) {
    error_log('[admin/pengumuman] ' . $e->getMessage());
    if (!is_post()) {
        http_response_code(500);
        exit('Pengumuman belum bisa dimuat. Coba muat ulang halaman.');
    }
    $error = 'Pengumuman gagal disimpan. Coba lagi nanti.';
}
?>
<?php
$announcementField = 'block min-h-12 w-full min-w-0 rounded-2xl border border-[#D6D3D1] bg-white px-4 py-3 text-sm text-[#1C1917] placeholder:text-[#78716C]'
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
        <main id="konten" class="workspace-content mx-auto max-w-7xl px-5 py-8 pt-4 sm:px-8 sm:pt-8 lg:px-10 lg:py-10">
            <h1 class="mb-6 text-3xl font-semibold tracking-tight sm:text-4xl">
                <?= e(tr($title)) ?><span class="text-[#4F8A00] dark:text-lime-300">.</span>
            </h1>

            <form action="<?= e($formUrl) ?>" method="POST"
                  class="max-w-4xl space-y-4 rounded-3xl border border-[#D6D3D1] bg-white p-5 sm:p-7 dark:border-stone-800 dark:bg-stone-900">
                <?= csrf_field() ?>

                <div>
                    <label for="p-judul" class="mb-2 block text-xs font-semibold"><?= e(tr('Judul')) ?></label>
                    <input id="p-judul" name="judul" type="text" required minlength="3" maxlength="200"
                           value="<?= e($form['judul']) ?>"
                           placeholder="<?= e(tr('Contoh: Perubahan ruang kelas Basis Data')) ?>"
                           class="<?= e($announcementField) ?>">
                </div>

                <div>
                    <label for="p-isi" class="mb-2 block text-xs font-semibold"><?= e(tr('Isi pengumuman')) ?></label>
                    <textarea id="p-isi" name="isi" rows="6" required maxlength="5000"
                              class="<?= e($announcementField) ?> resize-y"><?= e($form['isi']) ?></textarea>
                </div>

                <label class="flex min-h-11 items-center gap-3 text-sm text-[#57534E] dark:text-stone-300">
                    <input type="checkbox" name="is_penting" value="1"
                           <?= $form['penting'] ? 'checked' : '' ?> class="size-4 accent-lime-500">
                    <?= e(tr('Tandai sebagai penting')) ?>
                </label>

                <?php if ($error !== ''): ?>
                    <p role="alert" class="text-sm text-[#B91C1C] dark:text-red-300"><?= e(tr($error)) ?></p>
                <?php endif; ?>

                <div class="flex flex-wrap gap-2">
                    <button type="submit"
                            class="inline-flex min-h-11 items-center justify-center gap-2 rounded-2xl bg-[#7CCF00] px-5 py-3 text-sm font-bold text-[#1E240E] transition hover:bg-[#BBF451] dark:bg-lime-500 dark:text-lime-950 dark:hover:bg-lime-300">
                        <?= icon('check', 'size-4') ?> <?= $edit ? tr('Simpan perubahan') : tr('Terbitkan') ?>
                    </button>
                    <a href="<?= e(url('pengumuman')) ?>"
                       class="inline-flex min-h-11 items-center justify-center rounded-2xl bg-[#EEECE9] px-5 py-3 text-sm font-bold text-[#1C1917] transition hover:bg-[#D6D3D1] dark:bg-stone-800 dark:text-stone-200 dark:hover:bg-stone-700">
                        <?= e(tr('Batal')) ?>
                    </a>
                </div>
            </form>
        </main>
    </div>
    <?php require __DIR__ . '/../../components/dock.php'; ?>
</body>
</html>