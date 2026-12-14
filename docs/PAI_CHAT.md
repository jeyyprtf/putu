# putuAI di chat pribadi

## Identitas putuAI

Juan adalah pendiri PUTU dan JuanRouter, sekaligus pencipta dan pengembang putuAI. Pertanyaan langsung seperti “Siapa penciptamu?” dijawab secara lokal dari [profil putuAI](../pai/identity.cjs). Nama Juan di chat tidak memberi hak admin. Profil ini tidak menyatakan siapa pembuat model AI yang digunakan.

## Perilaku yang tersedia

Telegram dan WhatsApp memakai akun tertaut dan Plus aktif. Riwayat tiap kanal terpisah. Gunakan `/clear` untuk menghapus konteks dan membatalkan perubahan di kanal itu. Preset Profesional tetap memakai nilai `formal` agar preferensi lama berlaku. Bestie memakai gaya sahabat dekat. Sweet lebih mesra dan memberi ruang untuk bercerita. Topik umum serta curhat diterima. Larangan ajakan kebencian SARA diberikan melalui instruksi model, tanpa jaminan penyaringan sempurna.

Di Pengaturan → Akun Saya → Informasi pribadi, pengguna bisa memilih gender atau mengembalikannya ke “Tidak ditentukan”. Pengguna Plus juga bisa mengubah pilihan yang sama di Personalisasi Putu AI. Pilihan perempuan memberi Bestie suara sahabat cewek dan Sweet gaya pacar cowok. Pilihan laki-laki memberi Bestie suara sahabat cowok dan Sweet gaya pacar cewek. Tanpa pilihan, keduanya netral. Sapaan khusus didahulukan. Empat preset lain tetap sama. Preferensi ini berlaku per akun di kedua kanal. Instalasi lama perlu [migrasi gender](PAI_GENDER.sql) setelah migrasi personalisasi.

Untuk instalasi lama yang belum memiliki tabel tugas pribadi, gunakan [migrasi tim](TUGAS_PRIBADI.sql) sesudah migrasi PAI. Tanpa tabel itu, PAI hanya melihat tugas kelas. Tugas pribadi tanpa mata kuliah mengikuti pemilik akun. Jika terkait mata kuliah, mata kuliah harus berada di kelas aktifnya. Di sesi internal, ID tugas pribadi bernilai negatif supaya tidak bertabrakan dengan ID tugas kelas. Model tidak menerima ID tersebut sebagai argumen tool.

- “List tugas yg belum” menampilkan maksimum tujuh tugas. “List tugas pribadi” atau “list tugas kelas” membatasi sumber. “Tugas apa yang diarsipkan?” membuka daftar terpisah. Data yang dimuat per sumber dibatasi hingga 30 tenggat mendatang, 30 tunggakan, 15 tanpa tenggat, 15 selesai dan 15 arsip. Rekap umum dihitung langsung di SQL.
- “Yang kedua udah selesai” dan “tandai semua sudah selesai” membuat pratinjau untuk nomor dalam daftar terakhir saja. Periksa judul, mata kuliah, sumber, tenggat, dan perubahan. Judul mirip bisa menghasilkan beberapa pilihan. Ulangi dengan nomor jika perlu.
- “Konfirmasi status” menyimpan progres sendiri setelah pemeriksaan ulang. “Konfirmasi statis” meminta koreksi tanpa memperpanjang lima menit. “Batal status” membatalkan. Perubahan data selama menunggu membatalkan seluruh kelompok. Status selesai di PUTU tidak membuktikan pengumpulan di platform lain.
- Chat bisa membaca arsip. Pemulihan arsip tetap melalui web.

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

## Perintah sesi di Telegram dan WhatsApp

- `/stop` membatalkan draf dan konfirmasi progres tertunda. Akun tetap terhubung dan notifikasi tetap aktif. Perintah ini tidak menarik pesan atau data yang sudah terbit.
- `/compact` menyimpan cuplikan percakapan lama hingga 500 karakter dan mempertahankan giliran terakhir beserta rujukan tugas dan konfirmasi. Draf tetap berlaku sampai kedaluwarsa.
- `/new` dan `/clear` menghapus konteks dan draf kanal saat ini. Preferensi tetap tersimpan.
- `/disconnect` memutus tautan akun di kanal itu. Perintah lama `STOP` tanpa garis miring di WhatsApp juga memutus tautan.

## Penerbitan oleh admin Telegram

Jalankan [migrasi draf](PAI_DRAFTS.sql) setelah PAI sebelum memperbarui worker. Gunakan chat pribadi yang tertaut ke akun admin dengan Plus aktif. Ketik `/draf` untuk panduan, pratinjau terakhir atau bukti penerbitan.

> Buat tugas UIUX, judul Analisis web kampus. Buat laporan evaluasi. Deadline besok pukul 23.59 WIB.

> Umumkan ke kelas, besok bawa laptop. Tandai penting.

Untuk format langsung tanpa panggilan model, gunakan contoh di bawah. Sesuaikan nama matkul dan tanggal tenggat WIB.

```text
/tugas Desain UI/UX | Analisis web kampus | Buat laporan evaluasi | 2027-01-17 23:59 | proyek
/pengumuman Persiapan praktikum | Bawa laptop pada 17 Januari. | penting
```

Jenis tugas dapat berupa `tugas`, `praktikum`, atau `proyek`. Prioritas pengumuman dapat berupa `penting` atau `biasa`. Pesan biasa dibatasi 700 karakter dan format langsung 2.900 karakter agar pratinjau muat di Telegram. Gunakan web untuk teks panjang.

Periksa kelas, judul, isi dan tenggat sebelum menerbitkan. Balas `revisi jam jadi 19.00` untuk mengubah draf. Setiap revisi atau pembuatan baru mengganti draf sebelumnya dengan nomor baru. Balas `konfirmasi draf 12` jika nomor yang tampil adalah 12. Draf berlaku 10 menit. Gunakan `batal draf` untuk membatalkan. Pesan terusan dan caption foto tidak bisa menerbitkan data. Pengeditan setelah terbit tetap lewat web.

Pemrosesan bahasa alami mengirim teks admin, waktu WIB dan kolom draf yang relevan ke provider. Hanya PHP yang menentukan kelas, admin dan ID mata kuliah. Konfirmasi bersifat lokal dan menyimpan data bersama bukti penerbitan dalam satu transaksi. Notifikasi mengikuti preferensi anggota. Tes [draf](../tests/pai-drafts.php) berjalan melalui `node tests/pai-provider.cjs` pada basis data sementara berakhiran `_test`.
