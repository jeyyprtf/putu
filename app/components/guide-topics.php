<?php

function guide_topics(array $user): array
{
    $guideBasics = [
        [
            'id' => 'kenali-dashboard',
            'title' => 'Kenali Dashboard',
            'text' => 'Lihat progres tugas, tugas prioritas, dan agenda hari ini. Pilih Jadwal dari Ringkasan untuk membuka agenda lengkap.',
            'route' => 'dashboard', 'target' => '[aria-labelledby="today-agenda-title"]',
        ],
        [
            'id' => 'kelola-tugas',
            'title' => 'Kelola tugas',
            'text' => 'Gunakan Sumber, Matkul, dan Status untuk mencari tugas. Buka detail sebelum mengubah status. Progres tugas kelas dicatat per anggota.',
            'route' => 'tugas', 'target' => '#task-controls',
        ],
        [
            'id' => 'tugas-pribadi',
            'title' => 'Tambah tugas pribadi',
            'text' => 'Isi judul pada formulir ini, lalu tambahkan mata kuliah atau tenggat jika diperlukan. Tugas pribadi hanya bisa dilihat oleh pembuatnya.',
            'route' => 'tugas-pribadi', 'target' => '#judul',
        ],
        [
            'id' => 'jadwal-dan-kabar',
            'title' => 'Cek jadwal dan pengumuman',
            'text' => 'Pilih Harian atau Mingguan, lalu cek jam dan lokasi pertemuan. Setelah itu, buka Pengumuman untuk membaca kabar kelas.',
            'route' => 'jadwal', 'target' => '[data-schedule-view]',
            'secondaryRoute' => 'pengumuman', 'secondaryLabel' => 'Coba buka Pengumuman',
            'secondaryTarget' => '#news-result',
            'secondaryText' => 'Buka kartu untuk membaca kabar kelas. Pilih Penting untuk menyaring pengumuman yang ditandai admin.',
        ],
        [
            'id' => 'panel-dan-arsip',
            'title' => 'Buka panel aksi dan Arsip',
            'text' => 'Coba ubah status pada kartu contoh di bawah. Setelah Selesai, geser kartu ke kiri atau tekan panah, lalu pilih Arsipkan.',
            'route' => 'tugas', 'target' => '#task-list',
            'secondaryRoute' => 'arsip', 'secondaryLabel' => 'Coba buka Arsip',
            'secondaryTarget' => 'nav',
            'secondaryText' => 'Pilih tab Tugas atau Pengumuman. Geser kartu ke kiri atau tekan panah, lalu pilih Pulihkan jika akunmu memiliki izin.',
            'exercise' => true,
        ],
    ];

    $guideAdmin = [
        [
            'id' => 'tugas-kelas',
            'title' => 'Buat tugas kelas',
            'text' => 'Isi judul, pilih mata kuliah, lalu tentukan tenggat. Setelah diterbitkan, tugas terlihat oleh anggota kelas dan progres dicatat per orang.',
            'route' => 'admin/tugas', 'target' => '#judul',
        ],
        [
            'id' => 'jadwal-kelas',
            'title' => 'Kelola jadwal kelas',
            'text' => 'Buka panel aksi pada kartu pertemuan yang ingin diubah. Pindah jadwal dan Tiadakan pertemuan berlaku untuk satu pertemuan. Edit jadwal rutin mengubah jadwal berulang.',
            'route' => 'jadwal', 'target' => '[data-schedule-day]:not([hidden]) [data-swipe-toggle]',
        ],
        [
            'id' => 'kelola-pengumuman',
            'title' => 'Kelola pengumuman',
            'text' => 'Pilih Tambah pengumuman untuk membuka formulir. Dari panel aksi kartu, admin bisa mengedit, mengarsipkan, atau menghapus pengumuman kelas.',
            'route' => 'pengumuman', 'target' => '.page-add',
            'secondaryRoute' => 'admin/pengumuman', 'secondaryLabel' => 'Coba buka formulir',
            'secondaryTarget' => '#p-judul',
            'secondaryText' => 'Isi judul dan isi pengumuman. Tandai Penting bila perlu agar anggota bisa menemukannya melalui filter. Pengumuman terlihat oleh kelas setelah diterbitkan.',
        ],
    ];

    return ($user['role'] ?? '') === 'admin' ? array_merge($guideAdmin, $guideBasics) : $guideBasics;
}
