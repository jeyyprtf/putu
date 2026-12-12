<?php
/**
 * Operasi kelas: buat kelas baru dan gabung dengan kode.
 */

/**
 * Kode gabung acak 8 karakter tanpa karakter yang mirip (0/O, 1/I).
 */
function kelas_kode_baru(): string
{
    $alfabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $kode = '';
    for ($i = 0; $i < 8; $i++) {
        $kode .= $alfabet[random_int(0, strlen($alfabet) - 1)];
    }
    return $kode;
}

/**
 * Buat kelas dan jadikan user sebagai admin kelas tersebut (satu transaksi).
 *
 * @return string|null kode gabung kelas baru, atau null kalau user ternyata sudah punya kelas
 * @throws PDOException kalau gagal 5x membuat kode unik atau error DB lain
 */
function kelas_buat(int $idUser, string $nama): ?string
{
    $pdo = db();

    for ($percobaan = 0; $percobaan < 5; $percobaan++) {
        $kode = kelas_kode_baru();

        try {
            $pdo->beginTransaction();

            $kelas = db_one(
                'INSERT INTO kelas (nama_kelas, kode_gabung, owner_id) VALUES (:nama, :kode, :owner) RETURNING id_kelas',
                ['nama' => $nama, 'kode' => $kode, 'owner' => $idUser]
            );

            // "AND id_kelas IS NULL" mencegah user yang sudah punya kelas membuat kelas lagi.
            $diubah = db_exec(
                "UPDATE users SET id_kelas = :kelas, role = 'admin'
                 WHERE id_user = :user AND id_kelas IS NULL",
                ['kelas' => $kelas['id_kelas'], 'user' => $idUser]
            );

            if ($diubah === 0) {
                $pdo->rollBack();
                return null;
            }

            $pdo->commit();
            return $kode;
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            // 23505 = unique_violation: kode kebetulan sudah dipakai, coba kode lain.
            if ($e->getCode() !== '23505') {
                throw $e;
            }
        }
    }

    throw new RuntimeException('Gagal membuat kode kelas unik.');
}

/**
 * Gabungkan user (role tetap mahasiswa) ke kelas berdasarkan kode.
 *
 * @return bool false kalau kode tidak ditemukan atau user sudah punya kelas
 */
function kelas_gabung(int $idUser, string $kode): bool
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $kelas = db_one("SELECT id_kelas FROM kelas WHERE kode_gabung = :kode AND closed_at IS NULL
            AND COALESCE(plus_until, trial_until) + INTERVAL '168 hours' > CURRENT_TIMESTAMP FOR UPDATE", ['kode' => $kode]);
        $count = $kelas === null ? null : db_one('SELECT COUNT(*) AS total FROM users WHERE id_kelas = :kelas', ['kelas' => $kelas['id_kelas']]);
        $joined = $count !== null && (int) $count['total'] < 50 && db_exec(
            'UPDATE users SET id_kelas = :kelas WHERE id_user = :user AND id_kelas IS NULL',
            ['kelas' => $kelas['id_kelas'], 'user' => $idUser]
        ) === 1;
        $pdo->commit();
        return $joined;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** Ganti kode hanya jika admin masih di kelas ini dan kode belum berubah. */
function kelas_regenerasi_kode(int $idUser, int $idKelas, string $lama): bool
{
    for ($i = 0; $i < 5; $i++) {
        $baru = kelas_kode_baru();
        if ($baru === $lama) continue;

        try {
            return db_exec(
                "UPDATE kelas AS k SET kode_gabung = :baru
                 WHERE k.id_kelas = :kelas AND k.kode_gabung = :lama
                   AND k.closed_at IS NULL
                   AND COALESCE(k.plus_until, k.trial_until) + INTERVAL '168 hours' > CURRENT_TIMESTAMP
                   AND EXISTS (SELECT 1 FROM users u WHERE u.id_user = :uid
                               AND u.id_kelas = k.id_kelas AND u.role = 'admin')",
                ['baru' => $baru, 'kelas' => $idKelas, 'lama' => $lama, 'uid' => $idUser]
            ) === 1;
        } catch (PDOException $e) {
            if ($e->getCode() !== '23505') throw $e;
        }
    }
    throw new RuntimeException('Gagal membuat kode kelas unik.');
}
