<?php
/**
 * Operasi pengumuman kelas.
 *
 * Semua SQL pengumuman ada di file ini, jadi halaman cukup memanggil fungsinya.
 * Aturan keamanan dipegang oleh pemanggil (app/pages/pengumuman.php):
 *   - id_kelas SELALU dari sesi, bukan dari URL/form;
 *   - menulis/menghapus hanya untuk admin, dan selalu dibatasi id_kelas.
 */

/**
 * Semua pengumuman milik satu kelas, terbaru di atas.
 * Sudah termasuk nama penulis supaya halaman tidak perlu JOIN sendiri.
 */
function pengumuman_daftar(int $kelasId, bool $arsip = false): array
{
    return db_all(
        "SELECT p.id_pengumuman, p.judul, p.isi_pengumuman, p.is_penting,
                to_char(p.created_at AT TIME ZONE 'Asia/Jakarta', 'YYYY-MM-DD') AS tanggal,
                u.nama AS penulis
         FROM v_pengumuman_status_arsip AS p
         JOIN users AS u ON u.id_user = p.dibuat_oleh
         WHERE p.id_kelas = :kelas AND (p.arsip_at IS NOT NULL) = CAST(:arsip AS boolean)
         ORDER BY COALESCE(p.arsip_at, p.created_at) DESC, p.id_pengumuman DESC",
        ['kelas' => $kelasId, 'arsip' => $arsip ? 'true' : 'false']
    );
}

/** Hanya admin dari kelas pemilik yang boleh mengarsipkan atau memulihkan. */
function pengumuman_set_arsip(int $idPengumuman, int $kelasId, int $idAdmin, bool $arsip): bool
{
    return db_exec(
        "UPDATE pengumuman AS p
         SET diarsipkan_at = CASE WHEN aksi.arsip THEN COALESCE(p.diarsipkan_at, CURRENT_TIMESTAMP) END,
             arsip_otomatis_dikecualikan = CASE
                 WHEN aksi.arsip THEN p.arsip_otomatis_dikecualikan
                 ELSE p.created_at + INTERVAL '720 hours' <= CURRENT_TIMESTAMP
             END
         FROM users AS u
         CROSS JOIN (SELECT CAST(:arsip AS boolean) AS arsip) AS aksi
         WHERE p.id_pengumuman = :id AND p.id_kelas = :kelas
           AND u.id_user = :admin AND u.id_kelas = p.id_kelas AND u.role = 'admin'",
        ['id' => $idPengumuman, 'kelas' => $kelasId, 'admin' => $idAdmin, 'arsip' => $arsip ? 'true' : 'false']
    ) === 1;
}

/**
 * Simpan pengumuman baru untuk satu kelas.
 *
 * Catatan soal $penting: nilainya dikirim sebagai teks 'true'/'false'.
 * PDO mengirim parameter lewat execute() sebagai string, dan PostgreSQL
 * tidak menerima string kosong untuk kolom boolean. Jadi jangan diganti
 * menjadi (bool) PHP mentah-mentah.
 */
function pengumuman_buat(int $kelasId, int $idAdmin, string $judul, string $isi, bool $penting): int
{
    $row = db_one(
        'INSERT INTO pengumuman (id_kelas, dibuat_oleh, judul, isi_pengumuman, is_penting)
         VALUES (:kelas, :admin, :judul, :isi, :penting) RETURNING id_pengumuman',
        [
            'kelas'   => $kelasId,
            'admin'   => $idAdmin,
            'judul'   => $judul,
            'isi'     => $isi,
            'penting' => $penting ? 'true' : 'false',
        ]
    );
    return (int) $row['id_pengumuman'];
}

/**
 * Hapus satu pengumuman. Filter id_kelas membuat admin kelas A
 * tidak bisa menghapus pengumuman kelas B walau tahu id-nya.
 *
 * @return bool true kalau memang ada satu baris yang terhapus
 */
function pengumuman_hapus(int $idPengumuman, int $kelasId): bool
{
    return db_exec(
        'DELETE FROM pengumuman WHERE id_pengumuman = :id AND id_kelas = :kelas',
        ['id' => $idPengumuman, 'kelas' => $kelasId]
    ) === 1;
}

/**
 * Ringkasan satu baris untuk kartu; isi lengkap tetap bisa dibuka.
 * Dipotong berdasarkan jumlah karakter, bukan byte, supaya aman untuk UTF-8.
 */
function pengumuman_ringkas(string $teks, int $maks = 160): string
{
    $satuBaris = preg_replace('/\s+/u', ' ', trim($teks)) ?? '';
    $jumlah = preg_match_all('/./su', $satuBaris);

    if ($jumlah === false || $jumlah <= $maks) {
        return $satuBaris;
    }

    preg_match('/^.{' . $maks . '}/su', $satuBaris, $cocok);

    return rtrim($cocok[0] ?? '') . '…';
}

/** Ambil satu pengumuman milik kelas admin untuk mengisi form edit. */
function pengumuman_ambil(int $idPengumuman, int $kelasId): ?array
{
    $baris = db_all(
        'SELECT judul, isi_pengumuman, is_penting
         FROM pengumuman WHERE id_pengumuman = :id AND id_kelas = :kelas',
        ['id' => $idPengumuman, 'kelas' => $kelasId]
    );
    return $baris[0] ?? null;
}

/** Perbarui isi pengumuman dengan tetap mempertahankan penulis dan tanggal terbit. */
function pengumuman_ubah(int $idPengumuman, int $kelasId, string $judul, string $isi, bool $penting): bool
{
    return db_exec(
        'UPDATE pengumuman SET judul = :judul, isi_pengumuman = :isi, is_penting = :penting
         WHERE id_pengumuman = :id AND id_kelas = :kelas',
        [
            'id' => $idPengumuman, 'kelas' => $kelasId, 'judul' => $judul,
            'isi' => $isi, 'penting' => $penting ? 'true' : 'false',
        ]
    ) === 1;
}
function pengumuman_validasi(string $judul, string $isi): ?string
{
    $panjangJudul = text_length($judul);
    $panjangIsi = text_length($isi, allowNewline: true);
    if ($panjangJudul === null || $panjangJudul < 3 || $panjangJudul > 200) return 'Judul harus 3–200 karakter.';
    if ($panjangIsi === null || $panjangIsi < 1 || $panjangIsi > 5000) return 'Isi pengumuman harus 1–5000 karakter (tanpa karakter kontrol).';
    return null;
}
