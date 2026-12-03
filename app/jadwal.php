<?php
/** Ambil jadwal satu kelas, urut berdasarkan hari dan jam mulai. */
function jadwal_daftar(int $kelasId): array
{
    $baris = db_all(
        "SELECT j.id_jadwal, j.hari, j.mode_pertemuan, j.tautan_pertemuan,
                to_char(j.jam_mulai, 'HH24:MI') AS jam_mulai,
                to_char(j.jam_selesai, 'HH24:MI') AS jam_selesai,
                m.nama_matkul, d.nama_dosen, r.nama_ruangan, r.gedung
         FROM jadwal_kuliah AS j
         JOIN mata_kuliah AS m ON m.id_matkul = j.id_matkul AND m.id_kelas = j.id_kelas
         LEFT JOIN dosen AS d ON d.id_dosen = COALESCE(m.id_dosen, j.id_dosen) AND d.id_kelas = j.id_kelas
         LEFT JOIN ruangan AS r ON r.id_ruangan = j.id_ruangan AND r.id_kelas = j.id_kelas
         WHERE j.id_kelas = :kelas
         ORDER BY j.hari, j.jam_mulai, j.id_jadwal",
        ['kelas' => $kelasId]
    );

    return array_map(static fn(array $item): array => [
        'id'       => (int) $item['id_jadwal'],
        'day'      => (int) $item['hari'] - 1, // Database 1–7, tampilan 0–6.
        'start'    => $item['jam_mulai'],
        'end'      => $item['jam_selesai'],
        'course'   => $item['nama_matkul'],
        'code'     => '',
        'room'     => $item['nama_ruangan'] !== null ? $item['nama_ruangan'] . ' · ' . $item['gedung'] : null,
        'lecturer' => $item['nama_dosen'] ?? 'Pengampu belum ditentukan',
        'type'     => ucfirst($item['mode_pertemuan']),
        'link'     => $item['tautan_pertemuan'],
    ], $baris);
}

/** Kelompokkan jadwal dari indeks 0 (Senin) sampai 6 (Minggu). */
function jadwal_per_hari(array $jadwal): array
{
    $perHari = array_fill(0, 7, []);
    foreach ($jadwal as $kuliah) {
        $hari = (int) $kuliah['day'];
        if ($hari >= 0 && $hari <= 6) {
            $perHari[$hari][] = $kuliah;
        }
    }
    return $perHari;
}

function jadwal_opsi(int $kelasId): array
{
    return [
        'matkul' => db_all('SELECT id_matkul, nama_matkul FROM mata_kuliah WHERE id_kelas = :kelas ORDER BY nama_matkul', ['kelas' => $kelasId]),
        'ruangan' => db_all('SELECT id_ruangan, gedung, nama_ruangan FROM ruangan WHERE id_kelas = :kelas ORDER BY gedung, nama_ruangan', ['kelas' => $kelasId]),
    ];
}

/** Ambil nilai asli untuk form edit, termasuk ID pada setiap dropdown. */
function jadwal_ambil(int $kelasId, int $id): ?array
{
    $baris = db_all(
        "SELECT j.id_matkul, j.id_ruangan, j.hari, j.mode_pertemuan, j.tautan_pertemuan, m.nama_matkul,
                to_char(j.jam_mulai, 'HH24:MI') AS jam_mulai,
                to_char(j.jam_selesai, 'HH24:MI') AS jam_selesai
         FROM jadwal_kuliah AS j
         JOIN mata_kuliah m ON (m.id_kelas, m.id_matkul) = (j.id_kelas, j.id_matkul)
         WHERE j.id_kelas = :kelas AND j.id_jadwal = :id",
        ['kelas' => $kelasId, 'id' => $id]
    );
    return $baris[0] ?? null;
}

/** ID 0 untuk tambah. ID positif untuk edit jadwal milik kelas. */
function jadwal_simpan(int $kelasId, int $id, array $data): void
{
    $angka = ['options' => ['min_range' => 1]];
    $matkul = filter_var($data['id_matkul'] ?? null, FILTER_VALIDATE_INT, $angka);
    $hari = filter_var($data['hari'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 7]]);
    $mulai = $data['jam_mulai'] ?? '';
    $selesai = $data['jam_selesai'] ?? '';
    $formatJam = '/^(?:[01]\d|2[0-3]):[0-5]\d$/D';

    if ($kelasId < 1 || $id < 0 || !$matkul || !$hari) {
        throw new InvalidArgumentException('Periksa pilihan mata kuliah dan hari.');
    }
    if (!is_string($mulai) || !is_string($selesai) || !preg_match($formatJam, $mulai) || !preg_match($formatJam, $selesai)) {
        throw new InvalidArgumentException('Jam mulai dan selesai harus menggunakan format HH:MM.');
    }
    if ($mulai >= $selesai) {
        throw new InvalidArgumentException('Jam selesai harus setelah jam mulai.');
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        // Pakai lock yang sama dengan implementasi sebelumnya agar dua penyimpanan
        // tidak sama-sama lolos pemeriksaan bentrok pada waktu yang bersamaan.
        $pdo->query('SELECT pg_advisory_xact_lock(730021)');

        $pertemuan = jadwal_validasi_pertemuan($kelasId, $matkul, $data);

        $cekBentrok = $pdo->prepare(
            'SELECT 1 FROM jadwal_kuliah AS j
             WHERE j.hari = :hari AND j.id_jadwal <> :id
               AND j.jam_mulai < CAST(:selesai AS time) AND j.jam_selesai > CAST(:mulai AS time)
               AND j.id_kelas = :kelas
             LIMIT 1'
        );
        $cekBentrok->execute([
            'hari' => $hari, 'id' => $id, 'mulai' => $mulai, 'selesai' => $selesai,
            'kelas' => $kelasId,
        ]);
        if ($cekBentrok->fetchColumn()) {
            throw new InvalidArgumentException('Jam tersebut bentrok dengan jadwal kelasmu.');
        }
        if (jadwal_sementara_tersedia() && db_one(
            "SELECT 1 FROM jadwal_sementara s
             WHERE s.id_kelas = :kelas AND s.tanggal >= :hari_ini
               AND EXTRACT(ISODOW FROM s.tanggal) = :hari
               AND s.jam_mulai < CAST(:selesai AS time) AND s.jam_selesai > CAST(:mulai AS time)
               AND NOT EXISTS (
                   SELECT 1 FROM jadwal_sementara a
                   WHERE a.id_kelas = s.id_kelas AND a.id_jadwal_asal = :id AND a.tanggal_asal = s.tanggal
               )
             LIMIT 1",
            ['kelas' => $kelasId, 'hari_ini' => (new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d'), 'hari' => $hari,
             'mulai' => $mulai, 'selesai' => $selesai, 'id' => $id]
        )) {
            throw new InvalidArgumentException('Jam tersebut bentrok dengan jadwal sementara kelasmu.');
        }

        $params = $pertemuan + ['kelas' => $kelasId, 'matkul' => $matkul, 'hari' => $hari,
                                  'mulai' => $mulai, 'selesai' => $selesai];
        if ($id === 0) {
            $sql = 'INSERT INTO jadwal_kuliah (id_kelas, id_matkul, id_ruangan, hari, jam_mulai, jam_selesai, mode_pertemuan, tautan_pertemuan)
                    VALUES (:kelas, :matkul, :ruang, :hari, :mulai, :selesai, :mode, :tautan)';
        } else {
            $sql = 'UPDATE jadwal_kuliah AS j
                    SET id_matkul = :matkul, id_ruangan = :ruang, hari = :hari,
                        jam_mulai = :mulai, jam_selesai = :selesai, mode_pertemuan = :mode, tautan_pertemuan = :tautan
                    WHERE j.id_kelas = :kelas AND j.id_jadwal = :id';
            $params['id'] = $id;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        if ($id > 0 && $stmt->rowCount() !== 1) {
            throw new InvalidArgumentException('Jadwal tidak ditemukan di kelasmu.');
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/** Validasi pertemuan rutin dan sementara dengan aturan yang sama. */
function jadwal_validasi_pertemuan(int $kelasId, int $matkul, array $data): array
{
    $mode = $data['mode_pertemuan'] ?? '';
    if (!in_array($mode, ['daring', 'luring'], true)) {
        throw new InvalidArgumentException('Pilih jenis pertemuan Daring atau Luring.');
    }
    $mataKuliah = db_one(
        'SELECT id_dosen FROM mata_kuliah WHERE id_kelas = :kelas AND id_matkul = :matkul FOR SHARE',
        ['kelas' => $kelasId, 'matkul' => $matkul]
    );
    if (!$mataKuliah) {
        throw new InvalidArgumentException('Mata kuliah tidak tersedia untuk kelasmu.');
    }
    if ($mataKuliah['id_dosen'] === null) {
        throw new InvalidArgumentException('Pilih dosen pengampu di halaman Mata kuliah sebelum menyimpan jadwal.');
    }

    if ($mode === 'daring') {
        $tautan = trim((string) ($data['tautan_pertemuan'] ?? ''));
        if ($tautan !== '' && (strlen($tautan) > 2048 || !filter_var($tautan, FILTER_VALIDATE_URL)
            || !in_array(strtolower(parse_url($tautan, PHP_URL_SCHEME) ?? ''), ['http', 'https'], true)
            || parse_url($tautan, PHP_URL_USER) !== null)) {
            throw new InvalidArgumentException('Tautan pertemuan harus berupa URL HTTP atau HTTPS yang valid.');
        }
        return ['mode' => $mode, 'ruang' => null, 'tautan' => $tautan === '' ? null : $tautan];
    }

    $ruang = filter_var($data['id_ruangan'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$ruang || !db_one('SELECT 1 FROM ruangan WHERE id_kelas = :kelas AND id_ruangan = :ruang',
        ['kelas' => $kelasId, 'ruang' => $ruang])) {
        throw new InvalidArgumentException('Pilih ruangan dari kelasmu untuk pertemuan luring.');
    }
    return ['mode' => $mode, 'ruang' => $ruang, 'tautan' => null];
}

function jadwal_hapus(int $kelasId, int $id): bool
{
    return db_exec(
        'DELETE FROM jadwal_kuliah WHERE id_kelas = :kelas AND id_jadwal = :id',
        ['kelas' => $kelasId, 'id' => $id]
    ) === 1;
}

require_once __DIR__ . '/jadwalSementara.php';
