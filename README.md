# PUTU

[Bahasa Indonesia](#bahasa-indonesia) · [English](#english) · [AI Coding Agents](AGENTS.md) · [MIT License](LICENSE)

## Bahasa Indonesia

PUTU adalah ruang kerja akademik untuk mencatat tugas, melihat jadwal kuliah, dan mengikuti pengumuman kelas. Mahasiswa bisa membuat atau bergabung ke kelas, mencatat progres tugas pribadi, dan memperbarui profil. Admin mengelola anggota, mata kuliah, dosen, ruangan, jadwal, tugas, dan pengumuman kelasnya. Pengingat tersedia lewat Telegram dan browser selama paket aktif. putu. Plus menambahkan WhatsApp.

### Jalankan di komputer lokal

**Prasyarat.** Git, PHP 8.3+ dengan ekstensi `pdo_pgsql`, `curl`, dan `mbstring`, klien `psql`, serta satu proyek Supabase baru. Tampilan memakai Tailwind Browser v4 dan Google Fonts melalui internet. Node.js 22.12+ dan npm hanya diperlukan untuk gateway notifikasi dan tesnya.

1. **Clone dan siapkan konfigurasi.**

   ```bash
   git clone https://github.com/jeyyprtf/putu.git
   cd putu
   cp .env.example .env
   chmod 600 .env
   ```

   Dari tombol **Connect** di Supabase, pilih **Session pooler** pada port `5432`. Isi `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, dan `DB_PASS` di `.env`. Isi `SUPABASE_URL` dan `SUPABASE_PUBLISHABLE_KEY` dengan URL proyek dan kunci **Publishable**. Kunci Publishable dipakai halaman verifikasi di browser. Simpan password database dan kunci privat hanya di server. [Koneksi PostgreSQL Supabase](https://supabase.com/docs/guides/database/connecting-to-postgres)

2. **Pasang schema.** Jalankan [installer](docs/INSTALL.sql) sekali di proyek Supabase yang belum berisi tabel PUTU. Ganti placeholder host dan user dengan nilai dari langkah pertama. `psql` akan meminta password. Installer menyiapkan schema kelas, profil Auth, dan notifikasi. Jika instalasi pertama terhenti di tengah jalan, cek error dan ulangi pada proyek pengujian baru. Untuk database yang sudah berisi data, buat backup dan tinjau perubahan skema yang berlaku sebelum upgrade.

   ```bash
   psql -W "host=POOLER_HOST port=5432 dbname=postgres user=postgres.PROJECT_REF sslmode=require" -f docs/INSTALL.sql
   ```

3. **Siapkan email Auth.** Aktifkan pendaftaran dengan email/password dan **Confirm email** di Supabase Auth. Di **URL Configuration**, isi **Site URL** dengan `http://127.0.0.1:8000` dan masukkan dua URL berikut ke **Redirect URLs**. Samakan dengan nilai `PUTU_EMAIL_VERIFY_URL` dan `PUTU_PASSWORD_RESET_URL` di `.env`.

   - `http://127.0.0.1:8000/app/pages/verifikasi-email.php`
   - `http://127.0.0.1:8000/app/pages/reset-password.php`

   Template **Confirm signup** memakai `{{ .ConfirmationURL }}`. Untuk template **Reset password**, gunakan tautan `{{ .RedirectTo }}?token_hash={{ .TokenHash }}`. SMTP bawaan Supabase terbatas pada alamat anggota tim proyek. Siapkan SMTP sendiri untuk pengguna umum. [URL Auth](https://supabase.com/docs/guides/auth/redirect-urls) · [Template email](https://supabase.com/docs/guides/auth/auth-email-templates) · [SMTP](https://supabase.com/docs/guides/auth/auth-smtp)

4. **Nyalakan aplikasi.** Buka [http://127.0.0.1:8000](http://127.0.0.1:8000), daftar, konfirmasi email, lalu masuk. Buat kelas pertama untuk mendapat peran admin. Pilih atau buat dosen pengampu saat menambah mata kuliah. Tambah ruangan jika ada pertemuan Luring. Salin kode gabung di **Profil & pengaturan** untuk mengajak anggota.

   ```bash
   php tests/db.php
   php -S 127.0.0.1:8000 -t public public/index.php
   ```

### Upgrade jadwal pada database yang sudah dipakai

Jalankan [JADWAL_SEMENTARA.sql](docs/JADWAL_SEMENTARA.sql) jika tabel jadwal sementara belum terpasang, lalu jalankan [JADWAL_DARING_LURING.sql](docs/JADWAL_DARING_LURING.sql) sebelum memakai kode terbaru. Jika tabel jadwal sementara sudah memiliki kolom `status`, langsung jalankan migrasi Daring/Luring. Jika tabel versi awal belum memiliki kolom tersebut, periksa skema dan cadangkan datanya sebelum melanjutkan.

Jadwal lama akan berstatus Luring. Mata kuliah yang riwayatnya memakai satu dosen mendapat pengampu tersebut secara otomatis. Untuk mata kuliah dengan beberapa dosen di riwayat atau tanpa riwayat, pilih pengampu di **Admin → Mata kuliah**.

### Paket putu. dan putu. Plus

| Paket | Harga per kelas | Akses |
| --- | --- | --- |
| putu. | Rp0 selama 30 hari pertama | Tugas, jadwal, pengumuman, serta notifikasi Telegram dan browser |
| putu. Plus | Rp24.000 untuk 1 bulan atau Rp120.000 untuk 6 bulan | Semua fitur putu. dan notifikasi WhatsApp |

Kelas baru mendapat 30 hari gratis sejak dibuat. Setelah masa aktif habis, data akademik masih bisa dibaca. Aktifkan Plus untuk melanjutkan perubahan akademik dan pengiriman notifikasi. Pengaturan profil dan keanggotaan tetap dapat digunakan.

Untuk database yang sudah dipakai, jalankan [PAKET_KELAS.sql](docs/PAKET_KELAS.sql) sekali sebelum memperbarui aplikasi web dan worker. Kelas lama mendapat 30 hari gratis sejak migrasi. Instalasi baru sudah memasang migrasi ini.

Isi `PUTU_BILLING_WHATSAPP` dengan nomor pembayaran pengelola dalam format internasional tanpa `+`. Admin kelas memilih periode di **Profil & pengaturan → Paket kelas** untuk meminta instruksi transfer. Setelah memeriksa transfer di rekening penerima, pengelola PUTU mencatat referensi pembayaran yang unik dari terminal server.

```bash
php bin/putu-plus.php ID_KELAS 1 24000 REFERENSI_TRANSFER
php bin/putu-plus.php ID_KELAS 6 120000 REFERENSI_TRANSFER
```

Jalankan satu perintah sesuai transfer yang diterima. Referensi transfer hanya bisa digunakan sekali. Plus langsung membuka WhatsApp. Durasi yang dibeli ditambahkan ke akhir paket yang masih aktif, atau dihitung dari waktu konfirmasi jika paket sudah habis.

### Deploy dan notifikasi

- Gunakan HTTPS dan server web dengan PHP-FPM. Jadikan `public/` document root dan teruskan request ke `public/index.php` dengan path, query string, metode, dan status HTTPS asli. Router melayani halaman dan aset yang terdaftar. Lihat [panduan frontend](docs/FRONTEND.md) untuk rute.
- Sesuaikan `APP_URL`, kedua callback Auth, **Site URL**, dan **Redirect URLs** ke domain deployment. Gunakan environment proses PHP atau `app/config/database.local.php` jika dibutuhkan. Urutan konfigurasi adalah environment proses → config PHP lokal → `.env`. Jika config PHP lokal berisi nilai, isi semua konfigurasi lokal di sana atau di environment proses.
- Untuk notifikasi, atur bot Telegram dan/atau gateway Node. Web Push dan WhatsApp memakai gateway, sedangkan worker PHP menjalankan pengingat dan pengumuman. Simpan direktori state notifikasi di volume privat yang persisten. Ikuti [panduan notifikasi](docs/NOTIFICATIONS.md) untuk menyalakan worker, Web Push, dan pairing WhatsApp.

### Pasang di Layar Utama

Di Safari iPhone atau iPad, buka PUTU, ketuk **Bagikan → Tambahkan ke Layar Utama**, lalu biarkan **Buka sebagai App Web** aktif jika muncul. Ikon PUTU akan membuka dashboard atau mengarahkan ke login jika belum masuk. Pada iOS/iPadOS 16.4 ke atas, aktifkan notifikasi browser dari pengaturan PUTU setelah membuka aplikasi dari Layar Utama.

Jika Nginx memakai allowlist tambahan, izinkan `/manifest.webmanifest` dan tiga ikon PNG `putu-180.png`, `putu-192.png`, serta `putu-512.png` di `/public/assets/icons/`.

### Uji dan kontribusi

Dengan server pengembangan berjalan, jalankan tes ini dari terminal lain. `python3` diperlukan untuk tes HTTP.

```bash
php tests/paths.php
php tests/jadwal-sementara.php
php tests/telegram-api.php
python3 tests/public-router.py http://127.0.0.1:8000
python3 tests/notification-developer.py
```

Jalankan `php tests/telegram.php` hanya pada database kosong berakhiran `_test` dengan schema PUTU. Tes mencakup masa aktif paket, transfer duplikat, batas akses WhatsApp, dan isolasi kelas tanpa mengirim notifikasi sungguhan. Untuk menguji gateway, pasang dependensi dengan `PUPPETEER_SKIP_DOWNLOAD=true npm --prefix notification-gateway ci`, lalu jalankan `node --test notification-gateway/gateway.test.cjs`.

Uji tampilan WebKit lokal mencakup form jadwal rutin, jadwal sementara, dan tenggat tugas pada lebar 320, 375, dan 390 px. Untuk verifikasi di iPhone, buka form tersebut di Safari, pilih tanggal dan jam, lalu simpan dan buka ulang untuk memastikan nilainya tersimpan.

Mulai kontribusi dari issue atau pull request yang fokus. Jelaskan perubahan dan cara mengujinya. Agen coding bisa mulai dari [AGENTS.md](AGENTS.md) untuk arsitektur, batas akses, dan perintah pengujian.

### Lisensi dan kredit

Kode dan dokumentasi asli PUTU tersedia dengan [lisensi MIT](LICENSE). Foto perpustakaan karya Austin mengikuti Unsplash License. Lihat [sumber dan kredit foto](public/assets/images/SOURCES.md).

## English

PUTU is an academic workspace for tracking assignments, class schedules, and announcements. Students can create or join a class, track their own assignment progress, and update their profile. Class admins manage members, courses, lecturers, rooms, schedules, assignments, and announcements. Active plans include Telegram and browser notifications. putu. Plus adds WhatsApp.

### Run locally

**Requirements.** Git, PHP 8.3+ with `pdo_pgsql`, `curl`, and `mbstring`, the `psql` client, and a fresh Supabase project. The UI loads Tailwind Browser v4 and Google Fonts over the internet. Node.js 22.12+ and npm are needed for the notification gateway and its tests.

1. **Clone and configure.**

   ```bash
   git clone https://github.com/jeyyprtf/putu.git
   cd putu
   cp .env.example .env
   chmod 600 .env
   ```

   From Supabase's **Connect** dialog, choose **Session pooler** on port `5432`. Set `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASS` in `.env`. Set `SUPABASE_URL` and `SUPABASE_PUBLISHABLE_KEY` to the project URL and its **Publishable** key. The email verification page uses that key in the browser. Keep database passwords and private keys on the server. [Supabase PostgreSQL connections](https://supabase.com/docs/guides/database/connecting-to-postgres)

2. **Install the schema.** Run the [installer](docs/INSTALL.sql) once against a new Supabase project with no PUTU tables. Replace the host and user placeholders with the values from step one. `psql` prompts for your database password. The installer sets up the class, Auth profile, and notification schema. If a first install stops halfway, check the error and retry in a fresh test project. For a database with existing data, take a backup and review the applicable schema changes before upgrading.

   ```bash
   psql -W "host=POOLER_HOST port=5432 dbname=postgres user=postgres.PROJECT_REF sslmode=require" -f docs/INSTALL.sql
   ```

3. **Configure Auth email.** Enable email/password signups and **Confirm email** in Supabase Auth. Under **URL Configuration**, set the **Site URL** to `http://127.0.0.1:8000` and add these two **Redirect URLs**. Match them to `PUTU_EMAIL_VERIFY_URL` and `PUTU_PASSWORD_RESET_URL` in `.env`.

   - `http://127.0.0.1:8000/app/pages/verifikasi-email.php`
   - `http://127.0.0.1:8000/app/pages/reset-password.php`

   Use `{{ .ConfirmationURL }}` in the **Confirm signup** template. Use `{{ .RedirectTo }}?token_hash={{ .TokenHash }}` for the link in the **Reset password** template. Supabase's built-in SMTP only sends to project team members. Configure your own SMTP service for general signups. [Auth URLs](https://supabase.com/docs/guides/auth/redirect-urls) · [Email templates](https://supabase.com/docs/guides/auth/auth-email-templates) · [SMTP](https://supabase.com/docs/guides/auth/auth-smtp)

4. **Start the app.** Open [http://127.0.0.1:8000](http://127.0.0.1:8000), register, confirm your email, and log in. Create a class to become its admin. Select or create a lecturer when adding a course. Add a room for in-person meetings. Copy the join code from **Profil & pengaturan** to invite other members.

   ```bash
   php tests/db.php
   php -S 127.0.0.1:8000 -t public public/index.php
   ```

### Upgrade scheduling on an existing database

Run [JADWAL_SEMENTARA.sql](docs/JADWAL_SEMENTARA.sql) if the temporary schedule table is missing, then run [JADWAL_DARING_LURING.sql](docs/JADWAL_DARING_LURING.sql) before using the updated app. If the temporary schedule table already has a `status` column, run the online/in-person migration directly. If an early version of the table lacks that column, inspect its schema and back up its data before continuing.

Existing meetings become in-person. Courses with one lecturer in their schedule history receive that lecturer automatically. For courses with multiple historical lecturers or no schedule history, select a lecturer in **Admin → Mata kuliah**.

### Class plans

| Plan | Price per class | Access |
| --- | --- | --- |
| putu. | Free for the first 30 days | Assignments, schedules, announcements, and Telegram and browser notifications |
| putu. Plus | Rp24,000 for 1 month or Rp120,000 for 6 months | All putu. features and WhatsApp notifications |

New classes get 30 free days from creation. Academic data stays readable after expiration, and profile and membership settings stay available. Activate Plus to resume academic changes and notification delivery.

On an existing database, run [PAKET_KELAS.sql](docs/PAKET_KELAS.sql) once before updating the web app and worker. Existing classes get 30 free days from migration. Fresh installs include this migration.

Set `PUTU_BILLING_WHATSAPP` to the operator's payment contact in international format without `+`. Class admins request transfer instructions from **Profil & pengaturan → Paket kelas**. After confirming receipt, run the command that matches the transfer on the server.

```bash
php bin/putu-plus.php CLASS_ID 1 24000 TRANSFER_REFERENCE
php bin/putu-plus.php CLASS_ID 6 120000 TRANSFER_REFERENCE
```

Each transfer reference can be used once. Plus unlocks WhatsApp immediately. The purchased term extends any remaining class access or starts at confirmation if the plan has expired.

### Deployment and notifications

- Use HTTPS and a web server with PHP-FPM. Set the document root to `public/` and send requests to `public/index.php`, preserving the original path, query string, HTTP method, and HTTPS state. The router serves allowlisted pages and assets. See the [frontend guide](docs/FRONTEND.md) for routes.
- Set `APP_URL`, both Auth callback variables, **Site URL**, and **Redirect URLs** for your deployment domain. Use the PHP process environment or `app/config/database.local.php` if needed. Config precedence is process environment → local PHP config → `.env`. When a non-empty local PHP config is present, put all local settings there or in the process environment.
- For notifications, configure a Telegram bot and/or the Node gateway. Web Push and WhatsApp use the gateway, and the PHP worker handles scheduled reminders and announcements. Store notification state on a persistent private volume. See the [notification guide](docs/NOTIFICATIONS.md) for the worker, Web Push, and WhatsApp pairing.

### Add to Home Screen

In Safari on iPhone or iPad, open PUTU and tap **Share → Add to Home Screen**. Keep **Open as Web App** enabled if shown. The icon opens the dashboard or takes signed-out users to login. Open the app from the Home Screen before enabling browser notifications in PUTU settings.

If Nginx uses an additional allowlist, include `/manifest.webmanifest` and the three PNG icons `putu-180.png`, `putu-192.png`, and `putu-512.png` under `/public/assets/icons/`.

### Checks and contributions

With the development server running, run these in another terminal. The HTTP tests require `python3`.

```bash
php tests/paths.php
php tests/jadwal-sementara.php
php tests/telegram-api.php
python3 tests/public-router.py http://127.0.0.1:8000
python3 tests/notification-developer.py
```

Run `php tests/telegram.php` only against an empty database ending in `_test` with the PUTU schema installed. The test covers plan expiration, duplicate transfers, WhatsApp access, and class isolation without sending real notifications. To check the gateway, install its dependencies with `PUPPETEER_SKIP_DOWNLOAD=true npm --prefix notification-gateway ci`, then run `node --test notification-gateway/gateway.test.cjs`.

Local WebKit checks covered recurring schedules, temporary schedules, and assignment deadlines at widths of 320, 375, and 390 px. To verify on iPhone, open these forms in Safari, choose a date and time, save, and reopen each record to confirm the values were saved.

Start with a focused issue or pull request. Describe the change and how you tested it. Coding agents should read [AGENTS.md](AGENTS.md) for the project layout, access boundaries, and test commands.

### License and credits

PUTU's original code and documentation are available under the [MIT License](LICENSE). The library photograph by Austin is covered by the Unsplash License. See the [photo source and credits](public/assets/images/SOURCES.md).
