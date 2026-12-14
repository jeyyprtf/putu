# PUTU

[Bahasa Indonesia](#bahasa-indonesia) · [English](#english) · [AI Coding Agents](AGENTS.md) · [MIT License](LICENSE)

## Bahasa Indonesia

PUTU adalah ruang kerja akademik untuk mencatat tugas, melihat jadwal kuliah, dan mengikuti pengumuman kelas. Mahasiswa bisa membuat atau bergabung ke kelas, mencatat progres tugas pribadi, dan memperbarui profil. Admin mengelola anggota, mata kuliah, dosen, ruangan, jadwal, tugas, dan pengumuman kelasnya. Pengingat browser tersedia saat kelas aktif. putu. Plus menyediakan pengingat Telegram, WhatsApp, dan PAI.

### Navigasi dan pengaturan

Lainnya membuka menu akun di desktop dan Pengaturan layar penuh di ponsel. Di Umum, pilih bahasa Indonesia atau Inggris dan tampilan Terang, Gelap, atau Ikuti sistem. Bahasa disimpan di cookie dan tampilan disimpan di browser. Penggunaan AI menampilkan kuota bersama kelas. Owner mengelola pembayaran melalui paket kelas.

Halaman pengaturan memakai endpoint lama dengan parameter `panel`. Pusat Bantuan, Kebijakan Privasi, dan Ketentuan Layanan memakai `/index.php?page=bantuan` dengan parameter `topik`. Konfigurasi Nginx yang sudah meneruskan `/index.php` beserta query string tidak memerlukan rute tambahan. Tinjau isi kebijakan dan alamat tujuan laporan bug sebelum deployment.

### Jalankan di komputer lokal

**Prasyarat.** Git, PHP 8.3+ dengan ekstensi `pdo_pgsql`, `curl`, dan `mbstring`, klien `psql`, serta satu proyek Supabase baru. Tampilan memakai Tailwind Browser v4 dan Google Fonts melalui internet. Node.js 22.12+ dipakai gateway notifikasi dan PAI. npm diperlukan untuk dependensi gateway.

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

### Trial, putu. Plus, dan PAI

Trial memberi fitur kelas dasar selama 30 hari. Setelah paket habis ada tenggat 7 hari, lalu satu bulan hanya-baca. Sesudah itu aplikasi menandai akhir masa simpan. Demo tetap menyimpan data.

Pemilik kelas membuka **Profil & pengaturan → Paket kelas** untuk mengaktifkan Plus sekelas atau memperpanjangnya. Paket bulanan Rp39.000. Semester setara Rp34.000/bulan dan ditagih Rp204.000 sekaligus. Aktifkan transaksi demo dengan `PUTU_DEMO_BILLING=1` pada lingkungan demo. Aktivasi transfer yang diverifikasi operator masih tersedia melalui `php bin/putu-plus.php`.

Untuk database yang sudah terpasang, jalankan [migrasi arsip](docs/ARSIP.sql) jika belum ada, lalu [migrasi kepemilikan](docs/SUBSCRIPTION_V2.sql), lalu [migrasi PAI](docs/PAI.sql), dan [migrasi personalisasi](docs/PAI_PERSONALIZATION.sql). Jalankan [migrasi gender opsional](docs/PAI_GENDER.sql) sebelum memperbarui aplikasi. Migrasi memilih admin yang menjadi satu-satunya admin sebagai pemilik kelas lama. Kelas lama dengan beberapa admin perlu penetapan owner oleh operator setelah pemilik dikonfirmasi. Installer baru sudah mencakup semua migrasi.

Untuk mengaktifkan PAI, isi `PAI_ENABLED=1`, `PAI_BASE_URL` (URL API termasuk awalan seperti `/v1`), `PAI_API_KEY`, `PAI_MODEL`, dan bila perlu `PAI_NODE_BIN` (path Node 22.12+ yang dapat dijalankan worker). PAI menerima teks dan foto di chat pribadi yang sudah ditautkan. JuanRouter memproses pertanyaan beserta konteks yang diperlukan, atau foto beserta keterangannya. Untuk foto, pilih model multimodal lewat `PAI_VISION_MODEL` (bawaan `PAI_MODEL`) atau nonaktifkan dengan `PAI_VISION_ENABLED=0`. Riwayat sesi kanal disimpan sampai 72 jam sejak jawaban terakhir dan worker notifikasi membersihkan sesi kedaluwarsa secara berkala.

Lihat [panduan chat putuAI](docs/PAI_CHAT.md) untuk tugas pribadi, arsip, konfirmasi progres, dan pengujian tool native. Database lama memerlukan [migrasi tugas pribadi](docs/TUGAS_PRIBADI.sql) untuk menampilkan tugas pribadi.

Untuk fitur tulis admin Telegram, jalankan [migrasi draf](docs/PAI_DRAFTS.sql) setelah PAI sebelum memperbarui worker. Ketik `/draf` untuk panduan. `/stop` membatalkan aksi tertunda, `/compact` meringkas konteks, dan `/disconnect` memutus tautan. Kirim `/new` atau `/clear` di chat pribadi Telegram atau WhatsApp untuk menghapus konteks PAI dan membatalkan konfirmasi progres yang tertunda di kanal tersebut. Pesan yang terlihat di aplikasi chat tetap ada.

Anggota Plus bisa mengatur preset, sapaan, panjang jawaban, emoji, dan gaya pengingat di **Profil & pengaturan → Gaya PAI**. Preferensi disimpan per akun dan berlaku di Telegram serta WhatsApp. Pengingat memakai variasi bawaan sesuai gaya dan kedekatan tenggat, tanpa panggilan model saat pengiriman.

Opsional, operator dapat menjalankan `php bin/pai-reminder-copy.php` dengan konfigurasi JuanRouter yang sama untuk membuat variasi baru. Perintah ini hanya mengirim deskripsi preset ke provider dan menyimpan hasil secara atomik di direktori notifikasi privat. Biaya pembangkitan menjadi biaya operator. Jika provider gagal atau hasilnya tidak valid, cache sebelumnya atau variasi bawaan tetap digunakan. Jadwal, deadline dan tautan tetap berasal dari PUTU.

Saldo default adalah 2.000 kredit per kelas per bulan kalender WIB. 1 kredit = 1.000 token, termasuk klasifikasi dan jawaban. Penggunaan aktual dibaca dari `usage.total_tokens`. Jika provider gagal melaporkan pemakaian, PUTU menandainya untuk diagnosis dan hanya memotong token yang berhasil dikonfirmasi. Top-up demo hanya tersedia untuk owner Plus. Saldo bulanan digunakan sebelum top-up.


### Deploy dan notifikasi

Pada database yang sudah terpasang, jalankan [migrasi notifikasi tugas](docs/TASK_NOTIFICATIONS.sql) sebelum memperbarui kode dan memulai ulang worker. Tugas baru mengikuti pilihan notifikasi pengumuman. Tugas yang belum ditandai selesai mengikuti pilihan pengingat pada 24 dan 72 jam setelah deadline, masing-masing dengan jendela pengiriman 24 jam.

- Gunakan HTTPS dan server web dengan PHP-FPM. Jadikan `public/` document root dan teruskan request ke `public/index.php` dengan path, query string, metode, dan status HTTPS asli. Router melayani halaman dan aset yang terdaftar. Lihat [panduan frontend](docs/FRONTEND.md) untuk rute.
- Sesuaikan `APP_URL`, kedua callback Auth, **Site URL**, dan **Redirect URLs** ke domain deployment. Gunakan environment proses PHP atau `app/config/database.local.php` jika dibutuhkan. Urutan konfigurasi adalah environment proses → config PHP lokal → `.env`. Jika config PHP lokal berisi nilai, isi semua konfigurasi lokal di sana atau di environment proses.
- Untuk notifikasi, atur bot Telegram dan/atau gateway Node. Web Push dan WhatsApp memakai gateway, sedangkan worker PHP menjalankan pengingat dan pengumuman. Simpan direktori state notifikasi di volume privat yang persisten. Ikuti [panduan notifikasi](docs/NOTIFICATIONS.md) untuk menyalakan worker, Web Push, dan pairing WhatsApp.

### Pasang di Layar Utama

Di Safari iPhone atau iPad, buka PUTU, ketuk **Bagikan → Tambahkan ke Layar Utama**, lalu biarkan **Buka sebagai App Web** aktif jika muncul. Ikon PUTU akan membuka dashboard atau mengarahkan ke login jika belum masuk. Pada iOS/iPadOS 16.4 ke atas, aktifkan notifikasi browser dari pengaturan PUTU setelah membuka aplikasi dari Layar Utama.

Jika Nginx memakai allowlist tambahan, izinkan `/manifest.webmanifest`, `/public/assets/js/putu-plus.js`, dan tiga ikon PNG `putu-180.png`, `putu-192.png`, serta `putu-512.png` di `/public/assets/icons/`.

Untuk simulasi upgrade dan perpanjangan Plus, lihat [setup Midtrans Sandbox](docs/MIDTRANS_SANDBOX.md).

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

Untuk tes transaksi demo, isolasi kelas, dua kanal PAI, dan debit token, jalankan `node tests/pai-provider.cjs` dengan database kosong berakhiran `_test`. Provider dan bot disimulasikan. Jalankan `php tests/notification-style.php` untuk menguji variasi pengingat dan fallback cache.

Uji tampilan WebKit lokal mencakup form jadwal rutin, jadwal sementara, dan tenggat tugas pada lebar 320, 375, dan 390 px. Untuk verifikasi di iPhone, buka form tersebut di Safari, pilih tanggal dan jam, lalu simpan dan buka ulang untuk memastikan nilainya tersimpan.

Mulai kontribusi dari issue atau pull request yang fokus. Jelaskan perubahan dan cara mengujinya. Agen coding bisa mulai dari [AGENTS.md](AGENTS.md) untuk arsitektur, batas akses, dan perintah pengujian.

### Lisensi dan kredit

Kode dan dokumentasi asli PUTU tersedia dengan [lisensi MIT](LICENSE). Foto perpustakaan karya Austin mengikuti Unsplash License. Lihat [sumber dan kredit foto](public/assets/images/SOURCES.md).

## English

More opens the desktop account menu or full-screen mobile settings. Choose Indonesian or English and system, light or dark appearance in General. AI usage shows the shared class allowance. Help and policies use the existing front controller at `/index.php?page=bantuan`. Review the policy copy and bug report address before deployment.

PUTU is an academic workspace for tracking assignments, class schedules, and announcements. Students can create or join a class, track their own assignment progress, and update their profile. Class admins manage members, courses, lecturers, rooms, schedules, assignments, and announcements. Active classes can use browser reminders. putu. Plus adds Telegram and WhatsApp reminders and PAI.

### Run locally

**Requirements.** Git, PHP 8.3+ with `pdo_pgsql`, `curl`, and `mbstring`, the `psql` client, and a fresh Supabase project. The UI loads Tailwind Browser v4 and Google Fonts over the internet. Node.js 22.12+ runs the notification gateway and PAI. npm installs gateway dependencies.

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

### Trial, putu. Plus, and PAI

Trial includes basic class features for 30 days. Expired classes have seven days of grace, then one calendar month of read-only access. The demo retains class data after the retention window.

Class owners activate class-wide Plus in **Profil & pengaturan → Paket kelas**. The monthly plan is Rp39,000 and the semester plan is Rp204,000 upfront, equivalent to Rp34,000 per month. Set `PUTU_DEMO_BILLING=1` in the demo environment to enable checkout and credit top-ups. Operators can still record a verified transfer with `php bin/putu-plus.php`.

Existing installations apply [ARSIP.sql](docs/ARSIP.sql) if needed, then [SUBSCRIPTION_V2.sql](docs/SUBSCRIPTION_V2.sql), then [PAI.sql](docs/PAI.sql) and [PAI_PERSONALIZATION.sql](docs/PAI_PERSONALIZATION.sql). Apply [PAI_GENDER.sql](docs/PAI_GENDER.sql) before updating the application. An existing class with one admin gets that admin as its owner. Operators should confirm and assign owners of existing classes with multiple admins.

Enable PAI with `PAI_ENABLED=1` and configure `PAI_BASE_URL`, `PAI_API_KEY`, `PAI_MODEL`, and optionally `PAI_NODE_BIN` for Node.js 22.12+. PAI handles text and photos in linked private Telegram and WhatsApp chats. Set `PAI_VISION_MODEL` to a multimodal model (defaults to `PAI_MODEL`) or disable images with `PAI_VISION_ENABLED=0`. Photos and captions or necessary text context are sent to JuanRouter and channel sessions expire after 72 hours. The default class allowance is 2,000 credits per calendar month in WIB. One credit equals 1,000 tokens, including classification and the response. Monthly credits are used before top-ups.

Apply [PAI_DRAFTS.sql](docs/PAI_DRAFTS.sql) after PAI before upgrading the worker. Telegram admins can use `/draf` to start publishing. Use `/stop` to cancel pending actions, `/compact` to shorten context and `/disconnect` to unlink. Send `/new` or `/clear` in a private Telegram or WhatsApp chat to reset PAI context and cancel pending progress confirmations in that channel. Visible chat messages stay in the app.

Plus members can choose a tone preset, optional nickname, reply length, emoji, and reminder style under **Gaya PAI**. Reminder copy comes from reusable built-in variants, or an optional private pack refreshed by `php bin/pai-reminder-copy.php`. The refresh sends only preset descriptions to the provider. Failed refreshes retain the previous suitable pack, and delivery does not make per-recipient AI calls.


### Deployment and notifications

- Use HTTPS and a web server with PHP-FPM. Set the document root to `public/` and send requests to `public/index.php`, preserving the original path, query string, HTTP method, and HTTPS state. The router serves allowlisted pages and assets. See the [frontend guide](docs/FRONTEND.md) for routes.
- Set `APP_URL`, both Auth callback variables, **Site URL**, and **Redirect URLs** for your deployment domain. Use the PHP process environment or `app/config/database.local.php` if needed. Config precedence is process environment → local PHP config → `.env`. When a non-empty local PHP config is present, put all local settings there or in the process environment.
- For notifications, configure a Telegram bot and/or the Node gateway. Web Push and WhatsApp use the gateway, and the PHP worker handles scheduled reminders and announcements. Store notification state on a persistent private volume. See the [notification guide](docs/NOTIFICATIONS.md) for the worker, Web Push, and WhatsApp pairing.

### Add to Home Screen

In Safari on iPhone or iPad, open PUTU and tap **Share → Add to Home Screen**. Keep **Open as Web App** enabled if shown. The icon opens the dashboard or takes signed-out users to login. Open the app from the Home Screen before enabling browser notifications in PUTU settings.

If Nginx uses an additional allowlist, include `/manifest.webmanifest`, `/public/assets/js/putu-plus.js`, and the three PNG icons `putu-180.png`, `putu-192.png`, and `putu-512.png` under `/public/assets/icons/`.

For simulated upgrades and renewals, see the [Midtrans Sandbox setup](docs/MIDTRANS_SANDBOX.md).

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

For demo billing, class isolation, both PAI channels, and token accounting, run `node tests/pai-provider.cjs` against a fresh database ending in `_test`. The provider and messaging channels are simulated. Run `php tests/notification-style.php` to test reminder variations and cache fallback.

Local WebKit checks covered recurring schedules, temporary schedules, and assignment deadlines at widths of 320, 375, and 390 px. To verify on iPhone, open these forms in Safari, choose a date and time, save, and reopen each record to confirm the values were saved.

Start with a focused issue or pull request. Describe the change and how you tested it. Coding agents should read [AGENTS.md](AGENTS.md) for the project layout, access boundaries, and test commands.

### License and credits

PUTU's original code and documentation are available under the [MIT License](LICENSE). The library photograph by Austin is covered by the Unsplash License. See the [photo source and credits](public/assets/images/SOURCES.md).
