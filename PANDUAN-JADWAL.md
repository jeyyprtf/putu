# PUTU — Implementasi demo jadwal

Paket perubahan ini berasal dari ZIP `putu (2).zip`. Ekstrak ke root PUTU (folder yang berisi `app`, `docs`, `public`, `resources`). Backup perubahan lokal terlebih dahulu. Tidak berisi `.git`, `.env`, konfigurasi privat, atau vendor.

1. Backup database dan uji migrasi pada database pengujian. Pastikan `docs/FILE_MIGRATIONS.sql` telah diterapkan sebelumnya (jangan jalankan ulang migrasi lama pada database yang sudah dimigrasi).
2. Jalankan seluruh `docs/JADWAL_SEMENTARA.sql` **sekali** melalui Supabase SQL Editor. Ini menambah tabel, constraint, index, RLS dan mencabut akses API publik. Backend PDO tetap memerlukan akses pemilik/role yang sesuai seperti tabel PUTU lainnya. Untuk instalasi baru, `docs/INSTALL.sql` sudah menyertakan migrasi ini.
3. Terapkan file paket ke root PUTU. Jalankan aplikasi seperti biasa. Tidak perlu menambah route publik atau dependensi Composer.
4. Jalankan `php tests/jadwal-sementara.php`, `php tests/paths.php`, dan `node --check public/assets/js/app.js`.

## Perilaku
- Agenda admin: tambah sementara (tambahan atau pindah), pilih jadwal asal dan tanggal untuk pindah, tanggal tujuan, mata kuliah, dosen, ruangan, jam, jenis dan detail. Hari rutin tetap berlaku pada minggu lain. Hapus perubahan memulihkan jadwal asal jika tidak bentrok.
- Admin akademik: Dosen, Mata kuliah, Ruangan, Jadwal; formulir tambah/edit modal. Jadwal rutin dikelola di tab Jadwal. Mobile memakai FAB yang sudah tersedia di PUTU.
- Mahasiswa: melihat agenda efektif dan dashboard hari ini; tidak dapat menyimpan/menghapus perubahan jadwal.
- Keputusan: tanggal lampau tidak dapat ditambahkan; pengeditan/penghapusan jadwal rutin yang memiliki referensi perubahan sementara diblokir untuk menjaga konsistensi. Tidak ada fitur edit sementara langsung (hapus lalu tambah ulang). Pengecekan bentrok hanya dalam kelas, seperti kode asli. Notifikasi tidak diubah.

## Pemeriksaan sebelum produksi
Uji login admin dan mahasiswa dari dua kelas berbeda; tambah rutin, tambahan, pindah pada minggu sama dan lintas minggu; cek jadwal dashboard; coba bentrok dan ID lintas kelas; hapus perubahan; cek modal, FAB, dan layout pada HP dan desktop. Unit test hanya memeriksa penggabungan agenda menggunakan fixture; migrasi, transaksi PostgreSQL, dan tampilan browser belum diuji langsung. Referensi demo tersedia sebagai struktur HTML dan label; kesamaan visual piksel tidak diverifikasi.
