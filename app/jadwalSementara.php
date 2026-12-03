<?php

function jadwal_tanggal(mixed $nilai): ?DateTimeImmutable
{
    if (!is_string($nilai) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $nilai)) {
        return null;
    }
    $tanggal = DateTimeImmutable::createFromFormat('!Y-m-d', $nilai, new DateTimeZone('Asia/Jakarta'));
    return $tanggal && $tanggal->format('Y-m-d') === $nilai && (int) $tanggal->format('Y') >= 2000
        && (int) $tanggal->format('Y') <= 2100 ? $tanggal : null;
}

function jadwal_sementara_tersedia(): bool
{
    static $ada;
    return $ada ??= db_one("SELECT 1 FROM pg_attribute
        WHERE attrelid = to_regclass('public.jadwal_sementara')
          AND attname = 'mode_pertemuan' AND NOT attisdropped") !== null;
}

/** Agenda dalam periode tanggal tertentu, termasuk penanda pada tanggal asal. */
function jadwal_agenda(int $kelasId, DateTimeImmutable $awal, DateTimeImmutable $akhir): array
{
    $rutin = jadwal_daftar($kelasId);
    $tanggal = [];
    for ($hari = $awal; $hari <= $akhir; $hari = $hari->modify('+1 day')) {
        $tanggal[(int) $hari->format('N') - 1] = $hari->format('Y-m-d');
    }
    $jadwal = [];
    foreach ($rutin as $kelas) {
        if (isset($tanggal[$kelas['day']])) {
            $jadwal[$kelas['id']] = $kelas + ['tanggal' => $tanggal[$kelas['day']], 'status' => 'rutin'];
        }
    }
    if (!jadwal_sementara_tersedia()) {
        return array_values($jadwal);
    }
    $perubahan = db_all(
        "SELECT s.*, m.nama_matkul, d.nama_dosen, r.nama_ruangan, r.gedung,
                to_char(s.jam_mulai, 'HH24:MI') AS mulai, to_char(s.jam_selesai, 'HH24:MI') AS selesai
         FROM jadwal_sementara s
         LEFT JOIN mata_kuliah m ON (m.id_kelas, m.id_matkul) = (s.id_kelas, s.id_matkul)
         LEFT JOIN dosen d ON (d.id_kelas, d.id_dosen) = (s.id_kelas, COALESCE(m.id_dosen, s.id_dosen))
         LEFT JOIN ruangan r ON (r.id_kelas, r.id_ruangan) = (s.id_kelas, s.id_ruangan)
         WHERE s.id_kelas = :kelas AND (s.tanggal BETWEEN :awal AND :akhir
            OR s.tanggal_asal BETWEEN :asal_awal AND :asal_akhir)",
        ['kelas' => $kelasId, 'awal' => $awal->format('Y-m-d'), 'akhir' => $akhir->format('Y-m-d'),
         'asal_awal' => $awal->format('Y-m-d'), 'asal_akhir' => $akhir->format('Y-m-d')]
    );
    $tambahan = [];
    foreach ($perubahan as $baris) {
        $asal = $baris['id_jadwal_asal'];
        if ($asal && ($jadwal[$asal]['tanggal'] ?? null) === $baris['tanggal_asal']) {
            $jadwal[$asal]['status'] = $baris['status'];
            $jadwal[$asal]['asal'] = true;
            $jadwal[$asal]['tujuan'] = $baris['tanggal'];
            $jadwal[$asal]['mulai_tujuan'] = $baris['mulai'];
        }
        if (!in_array($baris['tanggal'], $tanggal, true)) {
            continue;
        }
        $tambahan[] = [
            'id' => (int) $asal, 'id_sementara' => (int) $baris['id_sementara'],
            'tanggal' => $baris['tanggal'], 'tanggal_asal' => $baris['tanggal_asal'],
            'day' => array_search($baris['tanggal'], $tanggal, true), 'status' => $baris['status'],
            'start' => $baris['mulai'], 'end' => $baris['selesai'], 'course' => $baris['nama_matkul'],
            'room' => $baris['nama_ruangan'] !== null ? $baris['nama_ruangan'] . ' · ' . $baris['gedung'] : null,
            'lecturer' => $baris['nama_dosen'] ?? 'Pengampu belum ditentukan',
            'type' => ucfirst($baris['mode_pertemuan']), 'link' => $baris['tautan_pertemuan'],
        ];
    }
    $hasil = array_merge(array_values($jadwal), $tambahan);
    usort($hasil, static fn(array $a, array $b): int => [$a['day'], $a['start'], $a['course']] <=> [$b['day'], $b['start'], $b['course']]);
    return $hasil;
}

function jadwal_perubahan_ambil(int $kelas, int $idJadwal, ?string $asal, int $idSementara = 0): ?array
{
    $filter = $idSementara > 0 ? "s.id_sementara = :id AND s.status = 'tambahan'" : 's.id_jadwal_asal = :id AND s.tanggal_asal = :asal';
    $params = $idSementara > 0 ? ['id' => $idSementara] : ['id' => $idJadwal, 'asal' => $asal];
    return db_one("SELECT s.*, m.nama_matkul, to_char(s.jam_mulai, 'HH24:MI') AS jam_mulai,
                          to_char(s.jam_selesai, 'HH24:MI') AS jam_selesai
                   FROM jadwal_sementara s
                   LEFT JOIN mata_kuliah m ON (m.id_kelas, m.id_matkul) = (s.id_kelas, s.id_matkul)
                   WHERE s.id_kelas = :kelas AND " . $filter, ['kelas' => $kelas] + $params);
}

function jadwal_sementara_simpan(int $kelas, int $idJadwal, ?DateTimeImmutable $asal, int $idSementara, array $data): string
{
    $status = $idJadwal > 0 ? ($data['status'] ?? '') : 'tambahan';
    if ($kelas < 1 || ($idJadwal > 0 && (!$asal || $idSementara > 0 || !in_array($status, ['dipindah', 'ditiadakan'], true)))) {
        throw new InvalidArgumentException('Perubahan pertemuan tidak valid.');
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->query('SELECT pg_advisory_xact_lock(730021)');
        $rutin = $idJadwal > 0 ? jadwal_ambil($kelas, $idJadwal) : null;
        $lama = ($idJadwal > 0 || $idSementara > 0)
            ? jadwal_perubahan_ambil($kelas, $idJadwal, $asal?->format('Y-m-d'), $idSementara) : null;
        if ($idJadwal > 0 && (!$rutin || (!$lama && (int) $rutin['hari'] !== (int) $asal->format('N')))) {
            throw new InvalidArgumentException('Pertemuan asal tidak ditemukan di kelasmu.');
        }
        if ($idSementara > 0 && !$lama) {
            throw new InvalidArgumentException('Jadwal sementara tidak ditemukan di kelasmu.');
        }
        $params = [
            'kelas' => $kelas, 'jadwal' => $idJadwal ?: null, 'asal' => $asal?->format('Y-m-d'), 'status' => $status,
            'tanggal' => null, 'matkul' => null, 'ruang' => null, 'mode' => null, 'tautan' => null, 'mulai' => null, 'selesai' => null,
        ];
        if ($status !== 'ditiadakan') {
            $tanggal = jadwal_tanggal($data['tanggal'] ?? null);
            $mulai = $data['jam_mulai'] ?? '';
            $selesai = $data['jam_selesai'] ?? '';
            $angka = ['options' => ['min_range' => 1]];
            $matkul = filter_var($rutin['id_matkul'] ?? $lama['id_matkul'] ?? $data['id_matkul'] ?? null, FILTER_VALIDATE_INT, $angka);
            $jam = '/^(?:[01]\d|2[0-3]):[0-5]\d$/D';
            if (!$tanggal || !$matkul || !is_string($mulai) || !is_string($selesai)
                || !preg_match($jam, $mulai) || !preg_match($jam, $selesai) || $mulai >= $selesai) {
                throw new InvalidArgumentException('Periksa tanggal, jam, dan mata kuliah.');
            }
            $pertemuan = jadwal_validasi_pertemuan($kelas, $matkul, $data);
            $bentrok = jadwal_agenda($kelas, $tanggal, $tanggal);
            foreach ($bentrok as $item) {
                if (!empty($item['asal'])
                    || ($lama && ($item['id_sementara'] ?? 0) === (int) $lama['id_sementara'])
                    || ($item['status'] === 'rutin' && $item['id'] === $idJadwal && $tanggal == $asal)) {
                    continue;
                }
                if ($item['start'] < $selesai && $item['end'] > $mulai) {
                    throw new InvalidArgumentException('Jam tersebut bentrok dengan jadwal kelasmu pada tanggal pilihan.');
                }
            }
            $params = array_replace($params, [
                'tanggal' => $tanggal->format('Y-m-d'), 'matkul' => $matkul, 'mulai' => $mulai, 'selesai' => $selesai,
            ], $pertemuan);
        }
        $sql = 'INSERT INTO jadwal_sementara (id_kelas, id_jadwal_asal, tanggal_asal, status, tanggal,
                    id_matkul, id_ruangan, mode_pertemuan, tautan_pertemuan, jam_mulai, jam_selesai)
                VALUES (:kelas, :jadwal, :asal, :status, :tanggal, :matkul, :ruang, :mode, :tautan, :mulai, :selesai)
                ON CONFLICT (id_kelas, id_jadwal_asal, tanggal_asal) DO UPDATE
                SET status = EXCLUDED.status, tanggal = EXCLUDED.tanggal, id_matkul = EXCLUDED.id_matkul,
                    id_ruangan = EXCLUDED.id_ruangan, mode_pertemuan = EXCLUDED.mode_pertemuan,
                    tautan_pertemuan = EXCLUDED.tautan_pertemuan, jam_mulai = EXCLUDED.jam_mulai, jam_selesai = EXCLUDED.jam_selesai,
                    id_dosen = CASE WHEN EXCLUDED.status = \'ditiadakan\' THEN NULL ELSE jadwal_sementara.id_dosen END,
                    jenis_pertemuan = CASE WHEN EXCLUDED.status = \'ditiadakan\' THEN NULL ELSE jadwal_sementara.jenis_pertemuan END';
        if ($idSementara > 0) {
            $sql = "UPDATE jadwal_sementara SET tanggal = :tanggal, id_matkul = :matkul, id_ruangan = :ruang,
                    mode_pertemuan = :mode, tautan_pertemuan = :tautan, jam_mulai = :mulai, jam_selesai = :selesai
                    WHERE id_kelas = :kelas AND id_sementara = :id AND status = 'tambahan'";
            unset($params['jadwal'], $params['asal'], $params['status']);
            $params['id'] = $idSementara;
        }
        db_exec($sql, $params);
        $pdo->commit();
        return $params['tanggal'] ?? $params['asal'];
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}
