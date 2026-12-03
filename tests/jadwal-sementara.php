<?php
// Unit test tanpa database: fixture hasil SELECT, bukan integrasi PostgreSQL.
require __DIR__.'/../app/jadwal.php';
function db_one(string $sql, array $params = []): ?array {
    if (str_contains($sql, 'pg_attribute')) return ['exists' => 1];
    throw new RuntimeException('Unexpected query');
}
function db_all(string $sql, array $params): array {
    if (str_contains($sql, 'FROM jadwal_kuliah AS j')) return $GLOBALS['rutin'];
    if (str_contains($sql, 'FROM jadwal_sementara')) return array_values(array_filter($GLOBALS['fixtures'], static function ($row) use ($params) {
        foreach (['tanggal', 'tanggal_asal'] as $key) {
            if ($row[$key] !== null && $row[$key] >= $params['awal'] && $row[$key] <= $params['akhir']) return true;
        }
        return false;
    }));
    throw new RuntimeException('Unexpected query');
}
function cek(bool $value, string $message): void { if (!$value) throw new RuntimeException($message); }
function minggu(string $awal): array { $d = jadwal_tanggal($awal); return jadwal_agenda(1, $d, $d->modify('+6 days')); }
$rutin = [
    ['id_jadwal'=>1,'hari'=>1,'jam_mulai'=>'08:00','jam_selesai'=>'09:00','nama_matkul'=>'Basis Data'],
    ['id_jadwal'=>2,'hari'=>3,'jam_mulai'=>'10:00','jam_selesai'=>'11:00','nama_matkul'=>'UI/UX'],
];
foreach ($rutin as &$r) $r += ['mode_pertemuan'=>'luring','tautan_pertemuan'=>null,'nama_dosen'=>'Contoh','nama_ruangan'=>'R1','gedung'=>'A'];
unset($r);
$fixtures = [['id_sementara'=>8,'id_jadwal_asal'=>1,'tanggal_asal'=>'2026-11-30','tanggal'=>'2026-12-02','mulai'=>'08:00','selesai'=>'09:00','nama_matkul'=>'Basis Data','nama_dosen'=>'Contoh','nama_ruangan'=>'R1','gedung'=>'A','status'=>'dipindah','mode_pertemuan'=>'luring','tautan_pertemuan'=>null]];
$hasil = minggu('2026-11-30');
cek(count($hasil)===3 && !empty($hasil[0]['asal']) && $hasil[0]['status']==='dipindah', 'Tanggal asal harus ditandai');
cek($hasil[1]['id_sementara']===8 && $hasil[1]['day']===2, 'Pertemuan pindah harus muncul pada tanggal baru');
$hasil = minggu('2026-12-07');
cek(count($hasil)===2 && $hasil[0]['status']==='rutin', 'Minggu berikutnya kembali rutin');
$fixtures[0]['tanggal']='2026-12-09';
$hasil=minggu('2026-11-30');
cek(count($hasil)===2 && !empty($hasil[0]['asal']), 'Pindah lintas minggu menandai asal');
$hasil=minggu('2026-12-07');
cek(count($hasil)===3 && $hasil[1]['id_sementara']===8, 'Pindah lintas minggu menambah tujuan');
$fixtures[0]['id_jadwal_asal']=null; $fixtures[0]['tanggal_asal']=null; $fixtures[0]['status']='tambahan';
$hasil=minggu('2026-12-07');
cek(count($hasil)===3 && $hasil[1]['status']==='tambahan', 'Tambahan tidak menghapus rutin');
$fixtures[0]['id_jadwal_asal']=1; $fixtures[0]['tanggal_asal']='2026-11-30'; $fixtures[0]['tanggal']=null; $fixtures[0]['status']='ditiadakan';
$hasil=minggu('2026-11-30');
cek(count($hasil)===2 && $hasil[0]['status']==='ditiadakan' && !empty($hasil[0]['asal']), 'Pembatalan menandai pertemuan asal');
cek(jadwal_tanggal('2026-02-30')===null, 'Tanggal invalid harus ditolak');
echo "PASS: agenda rutin, pindah, lintas minggu, tambahan, pembatalan, tanggal invalid.\n";
