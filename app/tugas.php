<?php
/**
 * Operasi tugas dan progres pribadi mahasiswa.
 *
 * Semua SQL tugas ada di file ini, jadi halaman cukup memanggil fungsinya.
 * Aturan keamanan:
 *   - daftar tugas dibatasi id_kelas dari sesi;
 *   - mengubah progres hanya untuk tugas yang memang ada di kelas user;
 *   - status hanya boleh todo / doing / done.
 */

/**
 * Daftar tugas satu kelas, lengkap dengan status progres user yang sedang login.
 *
 * Hasilnya sengaja dibentuk sama dengan data contoh di app/demo.php
 * (id, title, course, code, type, description, deadline, status) supaya
 * komponen task-card.php dan app.js tidak perlu diubah bentuk datanya.
 *
 * deadline adalah tanggal kalender WIB untuk ringkasan, sedangkan deadline_at
 * adalah waktu tenggat ISO 8601 untuk perbandingan dan tampilan hingga jam.
 */
function tugas_daftar(int $idUser, int $kelasId): array
{
    $baris = db_all(
        "SELECT t.id_tugas, t.judul_tugas, t.deskripsi, t.jenis_tugas,
                to_char(t.deadline AT TIME ZONE 'Asia/Jakarta', 'YYYY-MM-DD') AS deadline,
                to_char(t.deadline AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS.MS\"Z\"') AS deadline_at,
                m.nama_matkul,
                COALESCE(p.status, 'todo') AS status
         FROM tugas AS t
         JOIN mata_kuliah AS m ON m.id_matkul = t.id_matkul
         LEFT JOIN progres_tugas AS p
                ON p.id_tugas = t.id_tugas AND p.id_user = :user
         WHERE m.id_kelas = :kelas
             AND t.aktif = TRUE
             AND p.diarsipkan_at IS NULL
         ORDER BY t.deadline ASC, t.id_tugas ASC",
        ['user' => $idUser, 'kelas' => $kelasId]
    );

    return array_map(fn (array $b): array => [
        'id'          => (int) $b['id_tugas'],
        'sumber'      => 'kelas',
        'title'       => $b['judul_tugas'],
        'course'      => $b['nama_matkul'],
        'code'        => '',
        'type'        => tugas_label_jenis($b['jenis_tugas']),
        'description' => $b['deskripsi'],
        'deadline'    => $b['deadline'],
        'deadline_at' => $b['deadline_at'],
        'status'      => $b['status'],
    ], $baris);
}

function tugas_label_jenis(?string $jenis): ?string
{
    $labels = ['tugas' => 'Tugas', 'praktikum' => 'Praktikum', 'proyek' => 'Proyek'];
    return $jenis === null ? null : ($labels[$jenis] ?? $jenis);
}

/**
 * Hitung tugas kelas dan pribadi yang aktif untuk pengguna yang sedang login.
 *
 * Tugas aktif adalah tugas berstatus todo atau doing.
 * Jika belum ada progres, status dianggap todo.
 */
function tugas_jumlah_aktif(int $idUser, int $kelasId): int
{
    $tambahan = '';
    $params = ['user' => $idUser, 'kelas' => $kelasId];
    if (tugas_pribadi_tersedia()) {
        $tambahan = " + (SELECT COUNT(*) FROM tugas_pribadi
            WHERE id_user = :pemilik AND diarsipkan_at IS NULL AND status IN ('todo', 'doing'))";
        $params['pemilik'] = $idUser;
    }

    $hasil = db_one(
        "SELECT COUNT(*) $tambahan AS jumlah
         FROM tugas AS t
         JOIN mata_kuliah AS m ON m.id_matkul = t.id_matkul
         LEFT JOIN progres_tugas AS p
                ON p.id_tugas = t.id_tugas AND p.id_user = :user
         WHERE m.id_kelas = :kelas
           AND t.aktif = TRUE
           AND p.diarsipkan_at IS NULL
           AND COALESCE(p.status, 'todo') IN ('todo', 'doing')",
        $params
    );

    return (int) ($hasil['jumlah'] ?? 0);
}

/**
 * Hitung ringkasan tugas (total, aktif, mendesak, santai, per status).
 * Dipakai halaman tugas dan nanti dashboard, supaya angkanya selalu sama
 * dengan daftar yang ditampilkan.
 */
function tugas_hitung(array $tasks): array
{
    $hitung = [
        'all'      => count($tasks),
        'active'   => 0,
        'priority' => 0,
        'calm'     => 0,
        'todo'     => 0,
        'doing'    => 0,
        'done'     => 0,
    ];

    // Mendesak = deadline dalam 2 hari atau sudah lewat.
    $batasMendesak = (new DateTimeImmutable('today'))->modify('+2 days')->format('Y-m-d');

    foreach ($tasks as $task) {
        $hitung[$task['status']]++;

        if ($task['status'] !== 'done') {
            $hitung['active']++;
            if (!empty($task['deadline']) && $task['deadline'] <= $batasMendesak) {
                $hitung['priority']++;
            }
        }
    }

    $hitung['calm'] = $hitung['active'] - $hitung['priority'];

    return $hitung;
}

/**
 * Simpan status progres satu tugas untuk satu user.
 *
 * Tabel progres_tugas punya constraint: status 'done' wajib punya selesai_at,
 * status lain wajib NULL. Karena itu selesai_at diisi dalam satu query yang sama.
 *
 * Unique (id_user, id_tugas) membuat kita memakai UPSERT: kalau baris progres
 * belum ada (masih default 'todo' dari view) maka dibuat, kalau sudah ada
 * maka diperbarui.
 *
 * @return bool false kalau tugas tidak ada di kelas user (mis. id dipalsukan)
 */
function progres_set(int $idUser, int $idTugas, string $status): bool
{
    if (!in_array($status, ['todo', 'doing', 'done'], true)) {
        throw new InvalidArgumentException('Status tugas tidak dikenal.');
    }

    $selesai = $status === 'done' ? (new DateTimeImmutable())->format('Y-m-d H:i:sP') : null;

    return db_exec(
        'INSERT INTO progres_tugas (id_user, id_tugas, status, selesai_at)
         SELECT u.id_user, t.id_tugas, :status, :selesai
         FROM tugas AS t
         JOIN mata_kuliah AS m ON m.id_matkul = t.id_matkul
         JOIN users AS u ON u.id_kelas = m.id_kelas
         WHERE u.id_user = :user AND t.id_tugas = :tugas AND t.aktif
         ON CONFLICT (id_user, id_tugas)
         DO UPDATE SET status = EXCLUDED.status, selesai_at = EXCLUDED.selesai_at
         WHERE progres_tugas.diarsipkan_at IS NULL',
        [
            'user'    => $idUser,
            'tugas'   => $idTugas,
            'status'  => $status,
            'selesai' => $selesai,
        ]
    ) === 1;
}

/** Daftar tugas yang diarsipkan oleh pengguna dan masih tersedia di kelasnya. */
function tugas_arsip_daftar(int $idUser, int $kelasId): array
{
    return db_all(
        "SELECT id_tugas AS id, 'kelas' AS sumber, judul_tugas AS title, deskripsi AS description,
                nama_matkul AS course, diarsipkan_at,
                to_char(deadline AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS.MS\"Z\"') AS deadline_at
         FROM v_arsip_tugas
         WHERE id_user = :user AND id_kelas = :kelas
         ORDER BY diarsipkan_at DESC, id_tugas DESC",
        ['user' => $idUser, 'kelas' => $kelasId]
    );
}

/** Ubah arsip pribadi tanpa mengubah status Selesai atau waktu penyelesaian. */
function tugas_set_arsip(int $idUser, int $kelasId, int $idTugas, bool $arsip): bool
{
    return db_exec(
        "UPDATE progres_tugas AS p
         SET diarsipkan_at = CASE WHEN aksi.arsip THEN COALESCE(p.diarsipkan_at, CURRENT_TIMESTAMP) END
         FROM tugas AS t
         JOIN mata_kuliah AS m ON m.id_matkul = t.id_matkul
         JOIN users AS u ON u.id_kelas = m.id_kelas
         CROSS JOIN (SELECT CAST(:arsip AS boolean) AS arsip) AS aksi
         WHERE p.id_user = u.id_user AND u.id_user = :user AND m.id_kelas = :kelas
           AND p.id_tugas = t.id_tugas AND t.id_tugas = :tugas
           AND t.aktif AND p.status = 'done'",
        ['arsip' => $arsip ? 'true' : 'false', 'user' => $idUser, 'kelas' => $kelasId, 'tugas' => $idTugas]
    ) === 1;
}

require_once __DIR__ . '/tugas_pribadi.php';
