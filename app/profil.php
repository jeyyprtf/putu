<?php
/** ID pengguna harus berasal dari sesi login, bukan dari input form. */
require_once __DIR__ . '/pai-preferences.php';

function profil_ambil(int $idUser): ?array
{
    return db_one(
        "SELECT u.no_hp, COALESCE(p.user_gender, 'neutral') AS user_gender
         FROM users u LEFT JOIN putu_bot.pai_preferences p USING (id_user)
         WHERE u.id_user = :id",
        ['id' => $idUser]
    );
}

/** Simpan profil dalam satu pernyataan tanpa mengubah pengaturan Plus lainnya. */
function profil_ubah(int $idUser, string $nama, ?string $noHp, string $gender): bool
{
    if (!isset(PAI_GENDERS[$gender])) throw new DomainException('Pilih gender yang tersedia.');

    return db_exec(
        'WITH profil AS (
            UPDATE users SET nama = :nama, no_hp = :no_hp
            WHERE id_user = :id RETURNING id_user
         )
         INSERT INTO putu_bot.pai_preferences (id_user, user_gender)
         SELECT id_user, :gender FROM profil
         ON CONFLICT (id_user) DO UPDATE SET user_gender = EXCLUDED.user_gender',
        ['id' => $idUser, 'nama' => $nama, 'no_hp' => $noHp, 'gender' => $gender]
    ) === 1;
}
