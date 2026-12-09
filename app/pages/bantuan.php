<?php
require_once __DIR__ . '/../bootstrap.php';
$page = 'bantuan';
$topics = [
    'pusat' => ['Pusat Bantuan', [
        ['Tugas dan jadwal', 'Buka Daftar Tugas untuk melihat tenggat dan memperbarui progres pribadi. Buka Jadwal untuk melihat pertemuan kelas.'],
        ['Pengingat', 'Di Pengaturan → Notifikasi, pilih waktu pengingat dan hubungkan kanal yang tersedia untuk paket kelasmu.'],
        ['Paket kelas', 'Buka Lainnya untuk melihat paket. Pemilik kelas mengelola pembayaran dan seluruh anggota berbagi manfaat Plus.'],
    ]],
    'privasi' => ['Kebijakan Privasi', [
        ['Akun dan kelas', 'PUTU menggunakan informasi profil dan keanggotaan untuk menyediakan akses ke ruang kelas.'],
        ['Kanal terhubung', 'Saat kamu menghubungkan kanal, PUTU menggunakan informasi koneksi untuk mengirim pengingat. Kamu dapat memutuskan koneksi di Pengaturan → Notifikasi.'],
        ['Preferensi perangkat', 'PUTU menyimpan pilihan bahasa dalam cookie dan pilihan tampilan pada browser ini.'],
    ]],
    'ketentuan' => ['Ketentuan Layanan', [
        ['Ruang kelas', 'Gunakan ruang kelas sesuai peranmu. Pilih kelas yang benar sebelum membagikan materi atau mengubah jadwal.'],
        ['Tugas', 'Penanda selesai mencatat progres pribadi. Ikuti petunjuk pengumpulan dari dosen.'],
        ['Simulasi pembayaran', 'Checkout berlabel Midtrans Sandbox adalah simulasi pembayaran untuk paket kelas.'],
    ]],
];
$key = $_GET['topik'] ?? 'pusat';
if ($key === 'panduan') {
    $user = require_login();
    require_once __DIR__ . '/../components/guide-topics.php';
    $guideTopics = guide_topics($user);
    $title = 'Panduan singkat';
} elseif (is_string($key) && isset($topics[$key])) {
    [$title, $sections] = $topics[$key];
} else {
    require __DIR__ . '/not-found.php';
    return;
}
?>
<!DOCTYPE html>
<html lang="<?= app_lang() ?>"><head><?php require __DIR__ . '/../components/head.php'; ?></head>
<body class="settings-layout"><header class="settings-header">
    <a class="settings-back" aria-label="<?= e(tr('Kembali')) ?>" href="<?= e($currentUser ? url('pengaturan') : url()) ?>"><?= icon('back') ?></a>
    <h1><?= e(tr($title)) ?></h1>
</header><main class="mx-auto max-w-2xl space-y-6 p-6">
    <?php if ($key === 'panduan'): ?>
        <h2 class="text-lg font-semibold"><?= e(tr('Pilih topik')) ?></h2>
        <ol class="putu-guide-panel">
            <?php foreach ($guideTopics as $guideIndex => $guideTopic): ?>
                <li>
                    <a class="settings-row" href="<?= e(url($guideTopic['route'], ['panduan' => $guideTopic['id']])) ?>">
                        <b class="putu-guide-index"><?= $guideIndex + 1 ?></b>
                        <span><?= e(tr($guideTopic['title'])) ?></span>
                        <?= icon('chevron', 'size-4') ?>
                    </a>
                    <noscript><p class="px-3 pb-3 text-sm"><?= e(tr($guideTopic['text'])) ?></p></noscript>
                </li>
            <?php endforeach; ?>
        </ol>
    <?php else: ?>
        <?php foreach ($sections as [$heading,$body]): ?>
            <section><h2 class="mb-2 text-lg font-semibold"><?= e(tr($heading)) ?></h2><p><?= e(tr($body)) ?></p></section>
        <?php endforeach; ?>
        <a class="underline" href="mailto:business@juanrouter.com"><?= e(tr('Kontak')) ?> PUTU</a>
    <?php endif; ?>
</main></body></html>
