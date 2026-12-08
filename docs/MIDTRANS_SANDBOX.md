# Pembayaran putu. Plus dengan Midtrans Sandbox

Pemilik kelas dapat menguji upgrade dan perpanjangan Plus lewat Snap. Bulanan Rp39.000 dan semester Rp204.000, setara Rp34.000 per bulan. Transaksi memakai uang simulasi. Semua kelas dapat ikut saat fitur diaktifkan dan kelas yang aktif dapat memakai kuota PAI melalui provider yang dikonfigurasi.

## Setup

1. Pada [Midtrans Dashboard](https://dashboard.midtrans.com/), pilih **Sandbox → Settings → Access Keys**. Salin Client Key dan Signature Secret Key Sandbox. Buat Server Key khusus PUTU dengan Snap Checkout **Write**, Core API **Read**, dan semua izin lain **None**. Signature Secret Key memverifikasi webhook. Merchant ID opsional untuk mencocokkan akun di dashboard.
2. Untuk database lama, backup lalu jalankan `docs/MIDTRANS_SANDBOX.sql` sesudah `docs/SUBSCRIPTION_V2.sql`. Installer database baru sudah menyertakan migrasi ini.
3. Di `.env` privat di luar document root, isi `APP_URL=https://putu.juan.web.id`, `MIDTRANS_SANDBOX_CLIENT_KEY`, `MIDTRANS_SANDBOX_SERVER_KEY`, `MIDTRANS_SANDBOX_SIGNATURE_SECRET_KEY`, dan `PUTU_MIDTRANS_SANDBOX=1`. Pakai origin HTTPS publik tanpa path. Variabel proses dan nilai dari `app/config/database.local.php` mengungguli nilai dengan nama sama di `.env`. Jangan commit key. `PUTU_DEMO_BILLING=1` bisa tetap dipakai untuk top-up PAI. Upgrade instan dinonaktifkan saat Midtrans dipilih.
4. Teruskan `POST /webhooks/midtrans/sandbox` ke `public/index.php` melalui Nginx, dengan body asli dan akses HTTPS publik. Biarkan Midtrans mengakses path itu tanpa login, challenge browser, atau redirect. PUTU mengirim `X-Override-Notification` per transaksi serta URL pengembalian pengguna untuk checkout, sehingga konfigurasi callback global JuanRouter tidak perlu diubah. [Panduan webhook Midtrans](https://docs.midtrans.com/docs/https-notification-webhooks).

## Uji dan operasi

- Untuk fixture lokal, pasang schema dengan `docs/INSTALL.sql` pada PostgreSQL loopback kosong dengan nama berakhiran `_test`. Installer memerlukan stub `auth.users (id uuid PRIMARY KEY)` dan role `anon` dan `authenticated`. Set variabel koneksi DB lalu jalankan `php tests/midtrans.php`.
- Setelah setup, masuk sebagai owner, pilih **Pengaturan → Paket Kelas → Dapatkan putu. Plus** dan bayar dengan salah satu metode Sandbox yang tersedia. Gunakan [simulator resmi Midtrans](https://simulator.sandbox.midtrans.com/). Coba tutup popup sebelum bayar, buka ulang dari riwayat, cek transaksi berstatus pending, lalu selesaikan pembayaran. Uji kedua periode, cek radio dan popup di Safari iPhone serta Android, lalu konfirmasi semua anggota memperoleh benefit dan riwayat memuat status yang benar.
- Jika webhook terlambat, gunakan **Cek status**. Jika ada gangguan saat membuat token, cek kembali riwayat. Order yang belum terlihat di Midtrans akan kedaluwarsa setelah jendela pembayaran dan waktu tunggu tambahan. Status refund dan pembayaran untuk kelas yang ditutup tercatat untuk ditinjau manual.
- Saat demo berakhir, selesaikan atau biarkan order pending kedaluwarsa sebelum mematikan `PUTU_MIDTRANS_SANDBOX`. Menonaktifkan flag juga menghentikan pemrosesan webhook Sandbox. Hak Plus yang sudah aktif berakhir sesuai tanggal paketnya.
