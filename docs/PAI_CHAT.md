# putuAI di chat pribadi

## Perilaku yang tersedia

Telegram dan WhatsApp memakai akun tertaut dan Plus aktif. Riwayat tiap kanal terpisah. Gunakan `/clear` untuk menghapus konteks dan membatalkan perubahan di kanal itu. Preset Profesional tetap memakai nilai `formal` agar preferensi lama berlaku. Bestie memakai gaya sahabat dekat. Sweet lebih mesra dan memberi ruang untuk bercerita. Topik umum serta curhat diterima. Larangan ajakan kebencian SARA diberikan melalui instruksi model, tanpa jaminan penyaringan sempurna.

Di Pengaturan → Personalisasi Putu AI, pengguna bisa memilih gender atau mengembalikannya ke “Tidak ditentukan”. Pilihan perempuan memberi Bestie suara sahabat cewek dan Sweet gaya pacar cowok. Pilihan laki-laki memberi Bestie suara sahabat cowok dan Sweet gaya pacar cewek. Tanpa pilihan, keduanya netral. Sapaan khusus didahulukan. Empat preset lain tetap sama. Preferensi ini berlaku per akun di kedua kanal. Instalasi lama perlu [migrasi gender](PAI_GENDER.sql) setelah migrasi personalisasi.

Untuk instalasi lama yang belum memiliki tabel tugas pribadi, gunakan [migrasi tim](TUGAS_PRIBADI.sql) sesudah migrasi PAI. Tanpa tabel itu, PAI hanya melihat tugas kelas. Tugas pribadi tanpa mata kuliah mengikuti pemilik akun. Jika terkait mata kuliah, mata kuliah harus berada di kelas aktifnya. Di sesi internal, ID tugas pribadi bernilai negatif supaya tidak bertabrakan dengan ID tugas kelas. Model tidak menerima ID tersebut sebagai argumen tool.

- “List tugas yg belum” menampilkan maksimum tujuh tugas. “List tugas pribadi” atau “list tugas kelas” membatasi sumber. “Tugas apa yang diarsipkan?” membuka daftar terpisah. Data yang dimuat per sumber dibatasi hingga 30 tenggat mendatang, 30 tunggakan, 15 tanpa tenggat, 15 selesai dan 15 arsip. Rekap umum dihitung langsung di SQL.
- “Yang kedua udah selesai” dan “tandai semua sudah selesai” membuat pratinjau untuk nomor dalam daftar terakhir saja. Periksa judul, mata kuliah, sumber, tenggat, dan perubahan. Judul mirip bisa menghasilkan beberapa pilihan. Ulangi dengan nomor jika perlu.
- “Konfirmasi status” menyimpan progres sendiri setelah pemeriksaan ulang. “Konfirmasi statis” meminta koreksi tanpa memperpanjang lima menit. “Batal status” membatalkan. Perubahan data selama menunggu membatalkan seluruh kelompok. Status selesai di PUTU tidak membuktikan pengumpulan di platform lain.
- Chat bisa membaca arsip. Pemulihan arsip serta penerbitan tugas dan pengumuman kelas tetap melalui web.

## Foto dan emoji

Di chat pribadi yang terhubung, kirim satu foto biasa lewat Telegram atau WhatsApp. Contoh keterangan foto adalah “Bantu jelasin error di screenshot ini”. Tanpa keterangan, putuAI merangkum isi yang terlihat. Kirim perintah perubahan tugas lewat pesan teks tersendiri. Dokumen, grup, dan foto sekali lihat WhatsApp tidak diproses. Batas unduhan 4 MiB, 16 megapiksel dan panjang sisi 8192 piksel. Format yang diterima JPEG, PNG dan WebP. Telegram memilih ukuran terbesar yang memenuhi batas.

Setelah pemeriksaan akun, paket, pesan duplikat dan kredit, PHP mengambil foto untuk satu permintaan ke JuanRouter. Gunakan `PAI_VISION_MODEL` untuk memilih model pendukung `image_url` dan JSON, atau kosongkan agar memakai `PAI_MODEL`. Atur `PAI_VISION_ENABLED=0` untuk mematikan foto. Waktu tunggu model gambar maksimal 18 detik. Pemakaian mengikuti token yang dilaporkan provider. Permintaan foto tidak menyertakan data kelas, riwayat, atau tool. Berkas foto tidak masuk sesi PUTU. Teks keterangan dan ringkasan jawaban dapat dipakai sebagai konteks lanjutan. Kirim ulang fotonya untuk memeriksa bagian yang belum dibahas. Hindari mengirim data sensitif.

Pengaturan emoji berlaku untuk balasan model, daftar lokal, pratinjau dan hasil perubahan status. Jika model tidak memberi emoji, aplikasi memilih emoji sesuai topik atau preset. Aplikasi tidak menambahkan emoji untuk penyalinan persis. Balasan tanpa emoji bisa diminta lewat chat. Uji dengan `node --test tests/pai-core.test.cjs notification-gateway/gateway.test.cjs`, `php tests/telegram-api.php` dan `node tests/pai-provider.cjs` pada database kosong berakhiran `_test`.

## Bukti lokal pada 12 Desember 2026

Acuan awal `604d245`. Dua cuplikan yang diberikan pengguna menunjukkan empat pola di bawah. Tidak ada transkrip lokal tambahan untuk menghitung frekuensi. “Yang kedua udah selesai” adalah skenario tambahan dari panduan. Pengujian awal 24/24 lulus, tiga tes regresi baru gagal sebelum perbaikan. Pemeriksaan PHP awal melewatkan keempat bentuk perintah termasuk ordinal.

| Maksud | Respons lama dan penyebab | Hasil yang diuji |
|---|---|---|
| Menandai seluruh daftar | Daftar selesai muncul karena kata aksi berada di tengah pesan | Pratinjau ID yang ditampilkan, tanpa perubahan sebelum konfirmasi |
| Mengoreksi status dengan “uabh” | Model menyangkal akses karena parser hanya mengenal kata kerja baku | PHP mengenali typo dan menampilkan target sebelum menyimpan |
| Mengoreksi “konfirmasi statis” | Riwayat bergeser dan draf hanya dicari pada giliran terakhir | Draf tetap tersedia dengan waktu kedaluwarsa semula |
| Membuka arsip atau satu judul | Arsip tidak dimuat dan hasil satu judul dilampiri daftar umum | Filter arsip dan judul spesifik, dengan label mata kuliah |

Lihat [tes percakapan](../tests/pai-core.test.cjs) dan [tes integrasi](../tests/pai.php). Pengujian menggunakan PostgreSQL sementara berakhiran `_test`, tabel Auth tiruan, provider HTTP lokal dan adapter bot simulasi. Tidak ada pengiriman nyata. Tes persona memeriksa instruksi, riwayat, dan kalimat lokal. Penilaian pengguna atas kualitas bahasa model masih diperlukan.

### Pemilihan tool

`PAI_NATIVE_TOOLS=0` mempertahankan jalur JSON. Aktifkan dengan `1` setelah menguji model dan JuanRouter yang dituju memakai data sintetis. Belum ada verifikasi provider asli. Adapter menawarkan `list_tasks`, `get_schedule`, `list_announcements` dan `get_progress` untuk membaca data yang sudah dibatasi PHP. Model hanya memilih rentang dan, untuk tugas, status. Satu panggilan valid dapat dilanjutkan dengan pesan tool yang memiliki ID sama dan hasil minimal. Aturan lokal dapat langsung menjawab. Beberapa panggilan sekaligus, nama atau argumen salah dan penolakan format 400/404/422 kembali ke klasifikasi JSON sekali. Maksimal tiga permintaan HTTP, masing-masing 6,5 detik. Tidak ada pengulangan mutasi oleh model. PHP menangani persiapan dan penyimpanan progres. ID pesan dideduplikasi di pai_usage.

Pada pertanyaan uji yang sama, JSON dan native memilih tugas yang sama, masing-masing dua panggilan dengan 85 + 155 token simulasi (0,24 kredit). Penolakan HTTP 400 lalu JSON memerlukan tiga panggilan dan dua laporan token. Angka ini ditentukan fixture. Median 100 putaran fungsi Node dengan satu tugas dan provider dalam memori setelah 10 pemanasan sekitar 0,022 ms untuk JSON dan 0,016 ms untuk native. Angka ini tidak mencakup PHP, basis data, jaringan atau inferensi dan tidak memprediksi kecepatan maupun biaya nyata.

## Rancangan penerbitan lewat chat admin

**Belum diimplementasikan.** Prioritas pertama adalah membuat data baru. Pengeditan setelah terbit dan perubahan jadwal sementara menyusul terpisah.

1. **Validasi bersama.** Pertahankan pemeriksaan login, POST, CSRF dan izin di `app/pages/admin/tugas.php` dan `app/pages/admin/pengumuman.php`. Pindahkan validasi isi pengumuman ke fungsi bersama di `app/pengumuman.php`. Pakai ulang pemeriksaan `admin_tugas_simpan` di `app/admin_tugas.php`. Kembalikan ID lewat SQL RETURNING. Di `app/pai.php`, periksa tautan akun, kelas aktif, Plus, hak tulis dan role admin saat mulai serta saat menyimpan. Jabatan informal tidak memberi akses.
2. **Persiapan.** Tambahkan kontrak di `pai/tools.cjs`. Usulan `prepare_task(course, title, description, kind, dueDate, dueTime, url?)` dan `prepare_announcement(title, body, important, referencedDate?)` hanya menyiapkan draf. Tolak properti lain. Argumen yang belum ada menghasilkan satu pertanyaan klarifikasi. Resolusi mata kuliah hanya di kelas aktif. Judul tugas maksimal 200 karakter, deskripsi wajib, jenis tugas/praktikum/proyek, tenggat WIB valid di masa depan. Tautan HTTP(S) tervalidasi masuk deskripsi karena belum ada kolom khusus. Judul pengumuman 3–200 karakter, isi 1–5000 tanpa karakter kontrol terlarang. Terjemahkan tanggal relatif saat menyusun draf. Teks terusan adalah isi saja.
3. **Simpan draf.** Gunakan tabel privat baru `putu_bot.pai_drafts` dengan kunci kelas, akun, kanal, serta kolom versi, jenis, isi tervalidasi, kedaluwarsa, status, ID hasil dan ID pesan konfirmasi unik. Aktifkan RLS dan cabut akses klien. Memakai ulang pendingProgress lebih pendek tetapi terikat pada pemotongan riwayat dan sulit melacak revisi serta hasil transaksi. Batasi satu draf aktif per kanal pengguna. Revisi menaikkan versi dan mengganti pratinjau. Tampilkan kelas tujuan, versi dan seluruh isi. Batal, /clear dan kedaluwarsa menonaktifkan draf. Hapus isi sensitif setelah selesai.
4. **Konfirmasi.** Tangani “konfirmasi draf 2” di PHP, tanpa tool penerbitan untuk model. Kunci baris draf, periksa versi, waktu, peran dan kelas lagi. Jalankan insert dan pencatatan hasil dalam satu transaksi bersama deduplikasi pesan. Jika respons putus, baca ID hasil sebelum mencoba lagi. Tampilkan sukses hanya setelah commit. Pengumuman mengikuti distribusi penerima aktif, pengingat tugas mengikuti preferensi, progres dan tenggat. Jangan menjanjikan semua anggota langsung menerima pesan.

### Contoh percakapan

> Admin — Tambah tugas UIUX, Analisis web kampus. Buat laporan evaluasi. Deadline 16 Desember. Kumpulkan di https://example.com/tugas.
>
> PAI — Saya menemukan Desain UI/UX. Tenggatnya pukul berapa WIB?
>
> Admin — 23.59, ganti tanggal 17.
>
> PAI — Draf 2 untuk SIB 2A, Desain UI/UX. Tugas “Analisis web kampus”. Buat laporan evaluasi. Kumpulkan di https://example.com/tugas. Tenggat 17 Desember 2026 pukul 23.59 WIB. Balas “konfirmasi draf 2”, revisi, atau batal.
>
> Admin — Konfirmasi draf 2.
>
> PAI setelah commit — Tugas “Analisis web kampus” sudah ditambahkan ke SIB 2A.

> Admin pada 12 Desember — Umumkan ke kelas, besok bawa laptop.
>
> PAI — Draf 1 untuk SIB 2A. Judul “Bawa laptop”. Isi “Harap membawa laptop pada 13 Desember 2026.” Prioritas biasa. Balas “konfirmasi draf 1”, revisi, atau batal.

### Kriteria penerimaan admin yang belum dijalankan

Uji admin dan anggota di dua kelas serta dua kanal. Tolak akun tak tertaut, role dicabut, paket habis, perpindahan kelas, versi lama, konfirmasi lintas kanal, draf kedaluwarsa dan input terusan yang meminta lewati konfirmasi. Uji tanggal ambigu, mata kuliah ganda, revisi, batal, /clear, dua konfirmasi bersamaan, pesan duplikat, kegagalan transaksi, dan putus setelah commit. Pastikan hanya satu record muncul di web kelas yang tepat dan antrean notifikasi mengikuti preferensi tanpa duplikasi.
