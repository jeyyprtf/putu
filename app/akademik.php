<?php
/** Konfigurasi tab katalog akademik. */
function akademik_tabs(): array
{
    return [
        'matkul' => [
            'label' => 'Mata kuliah', 'tabel' => 'mata_kuliah', 'id' => 'id_matkul',
            'nama' => 'nama_matkul', 'kolom' => ['nama_matkul', 'sks', 'semester', 'id_dosen'],
        ],
        'ruang' => [
            'label' => 'Ruangan', 'tabel' => 'ruangan', 'id' => 'id_ruangan',
            'nama' => 'nama_ruangan', 'kolom' => ['nama_ruangan', 'gedung', 'kapasitas'],
        ],
    ];
}

/** Ambil daftar atau satu baris milik kelas untuk mode edit. */
function akademik_data(string $tab, int $kelasId, ?int $id = null): array
{
    $meta = akademik_tabs()[$tab];
    $kolom = implode(', ', array_merge([$meta['id']], $meta['kolom']));
    $sql = "SELECT $kolom FROM public.{$meta['tabel']} WHERE id_kelas = :kelas";
    if ($tab === 'matkul') {
        $sql = 'SELECT m.id_matkul, m.nama_matkul, m.sks, m.semester, m.id_dosen, d.nama_dosen
                FROM public.mata_kuliah m
                LEFT JOIN public.dosen d ON (d.id_kelas, d.id_dosen) = (m.id_kelas, m.id_dosen)
                WHERE m.id_kelas = :kelas';
    }
    $params = ['kelas' => $kelasId];
    if ($id !== null) {
        $sql .= " AND {$meta['id']} = :id";
        $params['id'] = $id;
    }

    $stmt = db()->prepare($sql . " ORDER BY {$meta['nama']}, {$meta['id']}");
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** Validasi kolom yang dipakai form aktif sebelum dikirim ke PostgreSQL. */
function akademik_validasi(string $tab, array $form): array
{
    $batasTeks = ['nama_matkul' => 150, 'nama_ruangan' => 50, 'gedung' => 100];
    $hasil = [];

    foreach (akademik_tabs()[$tab]['kolom'] as $kolom) {
        $nilai = trim((string) ($form[$kolom] ?? ''));
        $label = $kolom === 'sks' ? 'SKS' : ucfirst(str_replace('_', ' ', $kolom));

        if ($kolom === 'id_dosen') {
            continue;
        }
        if (isset($batasTeks[$kolom])) {
            $panjang = text_length($nilai);
            if ($panjang === null || $panjang < 1 || $panjang > $batasTeks[$kolom]) {
                throw new DomainException("$label wajib diisi, maksimal {$batasTeks[$kolom]} karakter.");
            }
            $hasil[$kolom] = $nilai;
        } elseif ($kolom === 'kapasitas' && $nilai === '') {
            $hasil[$kolom] = null;
        } else {
            if (!ctype_digit($nilai) || (int) $nilai < 1 || (int) $nilai > 32767) {
                throw new DomainException("$label harus berupa bilangan bulat antara 1 dan 32767.");
            }
            $hasil[$kolom] = (int) $nilai;
        }
    }
    return $hasil;
}

/** Tambah, edit, atau hapus satu data setelah memeriksa hak admin terbaru. */
function akademik_simpan(string $tab, string $aksi, int $idUser, int $kelasId, ?int $id, array $form): void
{
    if (!in_array($aksi, ['tambah', 'edit', 'hapus'], true)) {
        throw new DomainException('Aksi tidak dikenal.');
    }
    if ($aksi !== 'tambah' && ($id === null || $id <= 0)) {
        throw new DomainException('ID data tidak valid.');
    }

    $meta = akademik_tabs()[$tab];
    $tabel = 'public.' . $meta['tabel'];
    $params = $aksi === 'hapus' ? [] : akademik_validasi($tab, $form);
    $pdo = db();
    $pdo->beginTransaction();

    try {
        $cek = $pdo->prepare(
            "SELECT 1 FROM public.users
             WHERE id_user = :user AND id_kelas = :kelas AND role = 'admin'
             FOR SHARE"
        );
        $cek->execute(['user' => $idUser, 'kelas' => $kelasId]);
        if (!$cek->fetchColumn()) {
            throw new DomainException('Akses admin atau kelasmu sudah berubah. Muat ulang halaman.');
        }

        if ($tab === 'matkul' && $aksi !== 'hapus') {
            $pdo->query('SELECT pg_advisory_xact_lock(730021)');
            $params['id_dosen'] = akademik_pengampu($kelasId, $form);
        }

        if ($aksi === 'tambah') {
            $params['id_kelas'] = $kelasId;
            $kolom = array_keys($params);
            $namaKolom = implode(', ', $kolom);
            $placeholder = ':' . implode(', :', $kolom);
            $sql = "INSERT INTO $tabel ($namaKolom) VALUES ($placeholder)";
        } else {
            if ($aksi === 'edit') {
                $set = array_map(static fn($kolom) => "$kolom = :$kolom", $meta['kolom']);
                $sql = "UPDATE $tabel SET " . implode(', ', $set);
            } else {
                $sql = "DELETE FROM $tabel";
            }

            $sql .= " WHERE {$meta['id']} = :id AND id_kelas = :kelas";
            $params['id'] = $id;
            $params['kelas'] = $kelasId;
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('Data sudah dihapus atau tidak tersedia di kelasmu.');
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/** Pilih dosen kelas ini atau buat dosen baru bersama mata kuliahnya dalam satu transaksi. */
function akademik_pengampu(int $kelasId, array $form): int
{
    $pilihan = $form['id_dosen'] ?? '';
    if ($pilihan !== 'baru') {
        $id = filter_var($pilihan, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id || !db_one('SELECT 1 FROM dosen WHERE id_kelas = :kelas AND id_dosen = :id', ['kelas' => $kelasId, 'id' => $id])) {
            throw new DomainException('Pilih dosen pengampu dari kelasmu.');
        }
        return $id;
    }

    $nama = trim((string) ($form['nama_dosen'] ?? ''));
    $panjang = text_length($nama);
    if ($panjang === null || $panjang < 1 || $panjang > 100) {
        throw new DomainException('Nama dosen wajib diisi, maksimal 100 karakter.');
    }
    $params = ['kelas' => $kelasId, 'nama' => $nama];
    $dosen = db_all('SELECT id_dosen FROM dosen WHERE id_kelas = :kelas AND lower(nama_dosen) = lower(:nama) LIMIT 2', $params);
    if (count($dosen) > 1) {
        throw new DomainException('Ada beberapa dosen dengan nama ini. Pilih dosen dari daftar.');
    }
    $baris = $dosen[0] ?? db_one('INSERT INTO dosen (id_kelas, nama_dosen) VALUES (:kelas, :nama) RETURNING id_dosen', $params);
    return (int) $baris['id_dosen'];
}
