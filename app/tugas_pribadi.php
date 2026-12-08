<?php

function tugas_pribadi_tersedia(): bool
{
    static $tersedia;
    return $tersedia ??= db_one("SELECT 1
        WHERE to_regclass('public.tugas_pribadi') IS NOT NULL
          AND to_regclass('public.v_arsip_tugas_pribadi') IS NOT NULL") !== null;
}

/** Tugas dan arsip pribadi dibaca berdasarkan pemilik akun. */
function tugas_pribadi_daftar(int $idUser, int $kelasId, bool $arsip = false): array
{
    if (!tugas_pribadi_tersedia()) {
        return [];
    }

    $sumber = $arsip ? 'v_arsip_tugas_pribadi' : 'tugas_pribadi';
    $filter = $arsip ? '' : 'AND p.diarsipkan_at IS NULL';
    $rows = db_all(
        "SELECT p.id_tugas_pribadi AS id, 'pribadi' AS sumber, p.judul AS title, p.deskripsi AS description,
                m.nama_matkul AS course, p.jenis_tugas, p.status, p.diarsipkan_at,
                to_char(p.deadline AT TIME ZONE 'Asia/Jakarta', 'YYYY-MM-DD') AS deadline,
                to_char(p.deadline AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS.MS\"Z\"') AS deadline_at
         FROM $sumber AS p
         LEFT JOIN mata_kuliah AS m ON m.id_matkul = p.id_matkul AND m.id_kelas = :kelas
         WHERE p.id_user = :user $filter
         ORDER BY p.id_tugas_pribadi DESC",
        ['user' => $idUser, 'kelas' => $kelasId]
    );

    foreach ($rows as &$task) {
        $task['type'] = tugas_label_jenis($task['jenis_tugas']);
    }
    unset($task);
    return $rows;
}

function tugas_pribadi_ambil(int $idUser, int $kelasId, int $id): ?array
{
    return db_one(
        "SELECT p.judul, p.deskripsi, p.jenis_tugas AS jenis, m.id_matkul,
                to_char(p.deadline AT TIME ZONE 'Asia/Jakarta', 'YYYY-MM-DD\"T\"HH24:MI') AS deadline
         FROM tugas_pribadi AS p
         LEFT JOIN mata_kuliah AS m ON m.id_matkul = p.id_matkul AND m.id_kelas = :kelas
         WHERE p.id_user = :user AND p.id_tugas_pribadi = :id AND p.diarsipkan_at IS NULL",
        ['user' => $idUser, 'kelas' => $kelasId, 'id' => $id]
    );
}

function tugas_pribadi_simpan(int $idUser, int $kelasId, ?int $id, array $form): bool
{
    $judul = text_length($form['judul']);
    if ($judul === null || $judul < 1 || $judul > 200) {
        throw new InvalidArgumentException('Judul harus berisi 1–200 karakter.');
    }
    if (text_length($form['deskripsi'], true) === null) {
        throw new InvalidArgumentException('Petunjuk pengerjaan mengandung karakter yang tidak valid.');
    }

    $jenis = $form['jenis'] === '' ? null : $form['jenis'];
    if ($jenis !== null && !in_array($jenis, ['tugas', 'praktikum', 'proyek'], true)) {
        throw new InvalidArgumentException('Jenis tugas tidak valid.');
    }

    $idMatkul = $form['id_matkul'] === '' ? null : filter_var(
        $form['id_matkul'],
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
    if ($idMatkul === false) {
        throw new InvalidArgumentException('Pilih mata kuliah dari kelasmu.');
    }

    $deadline = null;
    if ($form['deadline'] !== '') {
        $tanggal = DateTimeImmutable::createFromFormat(
            '!Y-m-d\TH:i',
            $form['deadline'],
            new DateTimeZone('Asia/Jakarta')
        );
        if (!$tanggal || $tanggal->format('Y-m-d\TH:i') !== $form['deadline'] || (int) $tanggal->format('Y') < 1) {
            throw new InvalidArgumentException('Tanggal atau jam deadline tidak valid.');
        }
        $deadline = $tanggal->format(DateTimeInterface::ATOM);
    }

    $input = 'WITH input AS (
        SELECT u.id_user, m.id_matkul, CAST(:judul AS varchar) AS judul, CAST(:deskripsi AS text) AS deskripsi,
               CAST(:deadline AS timestamptz) AS deadline, CAST(:jenis AS varchar) AS jenis_tugas
        FROM users AS u
        CROSS JOIN (SELECT CAST(:matkul AS bigint) AS id_matkul) AS pilihan
        LEFT JOIN mata_kuliah AS m ON m.id_matkul = pilihan.id_matkul AND m.id_kelas = u.id_kelas
        WHERE u.id_user = :user AND u.id_kelas = :kelas
          AND (pilihan.id_matkul IS NULL OR m.id_matkul IS NOT NULL)
    ) ';
    $params = [
        'user' => $idUser, 'kelas' => $kelasId, 'matkul' => $idMatkul,
        'judul' => $form['judul'], 'deskripsi' => $form['deskripsi'] === '' ? null : $form['deskripsi'],
        'deadline' => $deadline, 'jenis' => $jenis,
    ];
    if ($id === null) {
        return db_exec(
            $input . 'INSERT INTO tugas_pribadi (id_user, id_matkul, judul, deskripsi, deadline, jenis_tugas)
                      SELECT id_user, id_matkul, judul, deskripsi, deadline, jenis_tugas FROM input',
            $params
        ) === 1;
    }

    return db_exec(
        $input . 'UPDATE tugas_pribadi AS p
                  SET id_matkul = input.id_matkul, judul = input.judul, deskripsi = input.deskripsi,
                      deadline = input.deadline, jenis_tugas = input.jenis_tugas
                  FROM input WHERE p.id_user = input.id_user AND p.id_tugas_pribadi = :id AND p.diarsipkan_at IS NULL',
        $params + ['id' => $id]
    ) === 1;
}

function tugas_pribadi_set_status(int $idUser, int $id, string $status): bool
{
    return db_exec(
        'UPDATE tugas_pribadi SET status = :status
         WHERE id_user = :user AND id_tugas_pribadi = :id AND diarsipkan_at IS NULL',
        ['status' => $status, 'user' => $idUser, 'id' => $id]
    ) === 1;
}

function tugas_pribadi_set_arsip(int $idUser, int $id, bool $arsip): bool
{
    return db_exec(
        "UPDATE tugas_pribadi
         SET diarsipkan_at = CASE WHEN CAST(:arsip AS boolean) THEN COALESCE(diarsipkan_at, CURRENT_TIMESTAMP) END
         WHERE id_user = :user AND id_tugas_pribadi = :id AND status = 'done'",
        ['arsip' => $arsip ? 'true' : 'false', 'user' => $idUser, 'id' => $id]
    ) === 1;
}

function tugas_pribadi_hapus(int $idUser, int $id): bool
{
    return db_exec(
        'DELETE FROM tugas_pribadi WHERE id_user = :user AND id_tugas_pribadi = :id AND diarsipkan_at IS NULL',
        ['user' => $idUser, 'id' => $id]
    ) === 1;
}
