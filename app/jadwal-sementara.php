<?php
/** Pertemuan efektif berdasarkan tanggal WIB; jadwal rutin tidak diubah. */
function jadwal_tanggal(string $nilai): DateTimeImmutable
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $nilai, new DateTimeZone('Asia/Jakarta'));
    if (!$d || $d->format('Y-m-d') !== $nilai) throw new InvalidArgumentException('Tanggal pertemuan tidak valid.');
    return $d;
}
function jadwal_minggu(int $kelasId, DateTimeImmutable $awal, ?array $rutin = null): array
{
    $akhir = $awal->modify('+6 days');
    $rutin ??= jadwal_daftar($kelasId);
    $rows = db_all("SELECT s.*, to_char(s.jam_mulai,'HH24:MI') AS mulai, to_char(s.jam_selesai,'HH24:MI') AS selesai,
        m.nama_matkul,d.nama_dosen,r.nama_ruangan,r.gedung FROM jadwal_sementara s
        JOIN mata_kuliah m ON (m.id_kelas,m.id_matkul)=(s.id_kelas,s.id_matkul)
        JOIN dosen d ON (d.id_kelas,d.id_dosen)=(s.id_kelas,s.id_dosen)
        JOIN ruangan r ON (r.id_kelas,r.id_ruangan)=(s.id_kelas,s.id_ruangan)
        WHERE s.id_kelas=:kelas AND (s.tanggal BETWEEN :a AND :b OR s.tanggal_asal BETWEEN :c AND :d)",
        ['kelas'=>$kelasId,'a'=>$awal->format('Y-m-d'),'b'=>$akhir->format('Y-m-d'),'c'=>$awal->format('Y-m-d'),'d'=>$akhir->format('Y-m-d')]);
    $hilang = [];
    foreach ($rows as $s) if ($s['id_jadwal_asal'] !== null) $hilang[$s['id_jadwal_asal'].'/'.$s['tanggal_asal']] = true;
    $hasil = [];
    foreach ($rutin as $r) {
        $r['date'] = $awal->modify('+'.$r['day'].' days')->format('Y-m-d');
        if (!isset($hilang[$r['id'].'/'.$r['date']])) $hasil[] = $r;
    }
    foreach ($rows as $s) {
        if ($s['tanggal'] < $awal->format('Y-m-d') || $s['tanggal'] > $akhir->format('Y-m-d')) continue;
        $hasil[] = ['id'=>(int)$s['id_sementara'],'temporary'=>true,'date'=>$s['tanggal'], 'day'=>(int)jadwal_tanggal($s['tanggal'])->format('N')-1,
            'start'=>$s['mulai'],'end'=>$s['selesai'],'course'=>$s['nama_matkul'],'code'=>'','room'=>$s['nama_ruangan'].' · '.$s['gedung'],
            'lecturer'=>$s['nama_dosen'],'type'=>$s['jenis_pertemuan']==='teori'?'Teori':'Praktikum','detail'=>$s['detail'],
            'origin'=>$s['tanggal_asal']];
    }
    usort($hasil, static fn($a,$b)=>[$a['day'],$a['start']] <=> [$b['day'],$b['start']]);
    return $hasil;
}
function jadwal_sementara_simpan(int $kelasId, array $data): void
{
    $tanggal = jadwal_tanggal($data['tanggal'] ?? '');
    $mode = $data['perubahan'] ?? '';
    if (!in_array($mode,['tambahan','pindah'],true)) throw new InvalidArgumentException('Jenis perubahan tidak valid.');
    $asal = $mode==='pindah' ? filter_var($data['id_jadwal_asal'] ?? '',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]) : null;
    $tglAsal = $mode==='pindah' ? jadwal_tanggal($data['tanggal_asal'] ?? '') : null;
    $today = new DateTimeImmutable('today',new DateTimeZone('Asia/Jakarta'));
    if ($tanggal < $today || ($tglAsal && $tglAsal < $today)) throw new InvalidArgumentException('Pilih tanggal hari ini atau setelahnya.');
    $p = ['kelas'=>$kelasId];
    foreach (['id_matkul','id_dosen','id_ruangan'] as $k) {
        $p[$k]=filter_var($data[$k]??'',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if (!$p[$k]) throw new InvalidArgumentException('Lengkapi pilihan pertemuan.');
    }
    $p['mulai']=$data['jam_mulai']??''; $p['selesai']=$data['jam_selesai']??'';
    foreach (['mulai','selesai'] as $k) if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$p[$k])) throw new InvalidArgumentException('Format jam tidak valid.');
    if ($p['mulai'] >= $p['selesai']) throw new InvalidArgumentException('Jam selesai harus setelah jam mulai.');
    $p['jenis']=$data['jenis_pertemuan']??''; $p['detail']=trim($data['detail']??'');
    $panjang = text_length($p['detail'], true);
    if (!in_array($p['jenis'],['teori','praktikum'],true) || $panjang === null || $panjang > 500) throw new InvalidArgumentException('Periksa jenis kelas dan detail (maksimal 500 karakter).');
    $pdo=db(); $pdo->beginTransaction();
    try {
        $pdo->query('SELECT pg_advisory_xact_lock(730021)');
        $q=$pdo->prepare('SELECT 1 FROM mata_kuliah m JOIN dosen d USING(id_kelas) JOIN ruangan r USING(id_kelas) WHERE m.id_kelas=:kelas AND m.id_matkul=:id_matkul AND d.id_dosen=:id_dosen AND r.id_ruangan=:id_ruangan');
        $q->execute(array_intersect_key($p,array_flip(['kelas','id_matkul','id_dosen','id_ruangan'])));
        if (!$q->fetchColumn()) throw new InvalidArgumentException('Data akademik bukan milik kelasmu.');
        if ($mode==='pindah') {
            $r=$asal ? jadwal_ambil($kelasId,$asal) : null;
            if (!$r || (int)$r['hari'] !== (int)$tglAsal->format('N') || (int)$r['id_matkul'] !== $p['id_matkul']) throw new InvalidArgumentException('Jadwal asal, mata kuliah, dan tanggal tidak cocok.');
            $q=$pdo->prepare('SELECT 1 FROM jadwal_sementara WHERE id_kelas=:kelas AND id_jadwal_asal=:asal AND tanggal_asal=:tgl');
            $q->execute(['kelas'=>$kelasId,'asal'=>$asal,'tgl'=>$tglAsal->format('Y-m-d')]);
            if ($q->fetchColumn()) throw new InvalidArgumentException('Pertemuan asal sudah dipindahkan.');
        }
        $week=$tanggal->modify('monday this week');
        foreach (jadwal_minggu($kelasId,$week) as $r) {
            if ($r['date']!==$tanggal->format('Y-m-d')) continue;
            if ($asal && empty($r['temporary']) && $r['id']===$asal && $r['date']===$tglAsal->format('Y-m-d')) continue;
            if ($r['start']<$p['selesai'] && $r['end']>$p['mulai']) throw new InvalidArgumentException('Jam bentrok dengan agenda kelas pada tanggal tersebut.');
        }
        $p['asal']=$asal; $p['tgl_asal']=$tglAsal?->format('Y-m-d'); $p['tanggal']=$tanggal->format('Y-m-d');
        $q=$pdo->prepare('INSERT INTO jadwal_sementara(id_kelas,id_jadwal_asal,tanggal_asal,tanggal,id_matkul,id_dosen,id_ruangan,jam_mulai,jam_selesai,jenis_pertemuan,detail) VALUES(:kelas,:asal,:tgl_asal,:tanggal,:id_matkul,:id_dosen,:id_ruangan,:mulai,:selesai,:jenis,:detail)');
        $q->execute($p); $pdo->commit();
    } catch(Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}
function jadwal_sementara_hapus(int $kelasId,int $id): bool
{
    $pdo=db(); $pdo->beginTransaction();
    try {
        $pdo->query('SELECT pg_advisory_xact_lock(730021)');
        $q=$pdo->prepare('SELECT * FROM jadwal_sementara WHERE id_kelas=:kelas AND id_sementara=:id');
        $q->execute(['kelas'=>$kelasId,'id'=>$id]); $s=$q->fetch(PDO::FETCH_ASSOC);
        if (!$s) throw new InvalidArgumentException('Jadwal sementara tidak ditemukan.');
        if ($s['id_jadwal_asal']!==null) {
            $r=jadwal_ambil($kelasId,(int)$s['id_jadwal_asal']);
            foreach(jadwal_minggu($kelasId,jadwal_tanggal($s['tanggal_asal'])->modify('monday this week')) as $x) {
                if ($x['date']!==$s['tanggal_asal'] || (!empty($x['temporary']) && $x['id']===$id)) continue;
                if ($x['start']<$r['jam_selesai'] && $x['end']>$r['jam_mulai']) throw new InvalidArgumentException('Jadwal asal akan bentrok jika dipulihkan.');
            }
        }
        $q=$pdo->prepare('DELETE FROM jadwal_sementara WHERE id_kelas=:kelas AND id_sementara=:id');
        $q->execute(['kelas'=>$kelasId,'id'=>$id]); $pdo->commit(); return true;
    } catch(Throwable $e) { if($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}
