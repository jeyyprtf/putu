<?php
function keluar_kelas_proses(array $user): string
{
    if (!is_post() || post_str('aksi') !== 'keluar_kelas') {
        return '';
    }

    if (!csrf_verify()) {
        return 'Sesi formulir kedaluwarsa. Muat ulang halaman lalu coba lagi.';
    }

    $pdo = null;

    try {
        $kelasForm = filter_input(INPUT_POST, 'id_kelas', FILTER_VALIDATE_INT);
        $kelasUser = (int) ($user['id_kelas'] ?? 0);
        $idUser = (int) ($user['id_user'] ?? 0);

        if (!$kelasForm || $kelasForm !== $kelasUser || $idUser < 1) {
            throw new DomainException('Kelas sudah berubah. Muat ulang halaman.');
        }

        $pdo = db();
        $pdo->beginTransaction();

        $kelas = db_one('SELECT owner_id FROM kelas WHERE id_kelas = :id FOR UPDATE', ['id' => $kelasForm]);
        // Kunci anggota kelas secara berurutan selama proses keluar.
        $stmt = $pdo->prepare(
            'SELECT id_user, role
             FROM users
             WHERE id_kelas = :kelas
             ORDER BY id_user
             FOR UPDATE'
        );

        $stmt->execute(['kelas' => $kelasForm]);
        $anggotaKelas = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $akun = null;
        $jumlahAdmin = 0;

        foreach ($anggotaKelas as $anggota) {
            if ((int) $anggota['id_user'] === $idUser) {
                $akun = $anggota;
            }

            if ($anggota['role'] === 'admin') {
                $jumlahAdmin++;
            }
        }

        if ($akun === null) {
            throw new DomainException('Kamu sudah tidak tergabung dalam kelas ini.');
        }

        if ((int) ($kelas['owner_id'] ?? 0) === $idUser) {
            if (count($anggotaKelas) > 1) {
                throw new DomainException('Pindahkan kepemilikan lewat halaman Anggota sebelum keluar.');
            }
            db_exec('UPDATE kelas SET closed_at = CURRENT_TIMESTAMP, owner_id = NULL, owner_contact_public = FALSE
                WHERE id_kelas = :id', ['id' => $kelasForm]);
        } elseif ($akun['role'] === 'admin' && $jumlahAdmin <= 1) {
            throw new DomainException(
                'Kamu adalah satu-satunya admin kelas. Jadikan anggota lain sebagai admin sebelum keluar.'
            );
        }

        $stmt = $pdo->prepare(
            "UPDATE users
             SET id_kelas = NULL, role = 'mahasiswa'
             WHERE id_user = :id AND id_kelas = :kelas"
        );

        $stmt->execute([
            'id' => $idUser,
            'kelas' => $kelasForm,
        ]);

        if ($stmt->rowCount() !== 1) {
            throw new DomainException(
                'Keanggotaan kelas sudah berubah. Muat ulang halaman.'
            );
        }

        db_exec('DELETE FROM putu_bot.pai_sessions WHERE id_kelas = :class AND id_user = :user',
            ['class' => $kelasForm, 'user' => $idUser]);
        $pdo->commit();

        // Akun tetap login; pengguna dapat bergabung atau membuat kelas baru.
        redirect(url('gabung'));
    } catch (DomainException $e) {
        if ($pdo !== null && $pdo->inTransaction()) {
            $pdo->rollBack();
        }

        return $e->getMessage();
    } catch (Throwable $e) {
        if ($pdo !== null && $pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log('[keluar-kelas] ' . $e->getMessage());

        return 'Gagal keluar dari kelas. Silakan coba lagi.';
    }
}

/**
 * Tampilkan dialog konfirmasi dan JavaScript untuk membuka/menutup dialog.
 *
 * Tombol pembuka harus memiliki ID: buka-keluar-kelas.
 */
function keluar_kelas_dialog(array $user, string $namaKelas): void
{
    $kelasId = (int) ($user['id_kelas'] ?? 0);

    if ($kelasId < 1) {
        return;
    }
    $isOwner = (int) ($user['owner_id'] ?? 0) === (int) $user['id_user'];
    $alone = $isOwner && (int) db_one('SELECT COUNT(*) AS n FROM users WHERE id_kelas = :kelas', ['kelas' => $kelasId])['n'] === 1;
    ?>

    <dialog
        id="dialog-keluar-kelas"
        aria-labelledby="judul-keluar-kelas"
        aria-describedby="deskripsi-keluar-kelas"
        class="fixed inset-0 m-auto max-h-[85dvh] w-[calc(100%-2rem)] max-w-md overflow-y-auto
               rounded-3xl border border-[#D6D3D1] bg-white p-6 text-[#1C1917]
               shadow-2xl backdrop:bg-black/50 backdrop:backdrop-blur-sm
               dark:border-stone-800 dark:bg-stone-900 dark:text-stone-100 dark:backdrop:bg-black/70"
        style="width: min(28rem, calc(100% - 2rem))"
    >
        <h2 id="judul-keluar-kelas" class="text-2xl font-semibold tracking-tight">
            <?= e(tr('Keluar dari kelas?')) ?>
        </h2>

        <p id="deskripsi-keluar-kelas" class="mt-3 text-sm leading-6 text-[#57534E] dark:text-stone-400">
            <?php if ($alone): ?>
                <?= e(tr('Kelas ini akan ditutup karena kamu satu-satunya anggota. Akunmu tetap aktif.')) ?>
            <?php elseif ($isOwner): ?>
                <?= e(tr('Pindahkan kepemilikan di')) ?> <a class="underline" href="<?= e(url('anggota')) ?>"><?= e(tr('halaman Anggota')) ?></a> <?= e(tr('sebelum keluar.')) ?>
            <?php else: ?>
                <?= e(tr('Kamu tidak lagi dapat mengakses tugas, jadwal, dan pengumuman dari kelas ini.')) ?>
            <?php endif; ?>
        </p>

        <div class="mt-5 rounded-2xl border border-[#D6D3D1] bg-[#F5F5F4] p-4 dark:border-stone-800 dark:bg-stone-950">
            <p class="break-words text-lg font-semibold"><?= e($namaKelas) ?></p>
        </div>

        <div class="mt-5 flex items-start gap-3 rounded-2xl bg-[#ECFCCB] px-4 py-4 text-sm leading-6 text-[#365314] dark:bg-lime-300/10 dark:text-lime-200">
            <span class="mt-0.5 shrink-0">
                <?= icon('key', 'size-5') ?>
            </span>
            <div class="min-w-0 sm:flex sm:flex-wrap sm:gap-x-2">
                <p class="font-medium"><?= e(tr('Akun PUTU tetap aktif.')) ?></p>
                <p><?= e(tr('Ini bukan keluar akun.')) ?></p>
            </div>
        </div>

        <div class="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-2">
            <button
                type="button"
                id="batal-keluar-kelas"
                class="inline-flex min-h-11 w-full items-center justify-center rounded-2xl
                       bg-[#EEECE9] px-5 py-3 text-sm font-bold text-[#1C1917]
                       transition hover:bg-[#D6D3D1]
                       dark:bg-stone-800 dark:text-stone-200 dark:hover:bg-stone-700"
            >
                <?= e(tr('Tetap di kelas')) ?>
            </button>

            <form action="<?= e(url('pengaturan')) ?>" method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="keluar_kelas">
                <input type="hidden" name="id_kelas" value="<?= $kelasId ?>">

                <button
                    type="submit"
                    <?= $isOwner && !$alone ? 'disabled' : '' ?>
                    class="inline-flex min-h-11 w-full items-center justify-center rounded-2xl
                           disabled:cursor-not-allowed disabled:opacity-50 border border-[#B91C1C] bg-transparent px-5 py-3 text-sm font-bold
                           text-[#B91C1C] transition hover:bg-red-50
                           dark:border-red-400 dark:text-red-300 dark:hover:bg-red-400/10"
                >
                    <?= e(tr('Keluar kelas')) ?>
                </button>
            </form>
        </div>
    </dialog>

    <script>
        (() => {
            const dialog = document.getElementById('dialog-keluar-kelas');
            const buka = document.getElementById('buka-keluar-kelas');
            const batal = document.getElementById('batal-keluar-kelas');

            if (!dialog || !buka || !batal) return;

            buka.addEventListener('click', () => {
                dialog.showModal();
            });

            batal.addEventListener('click', () => {
                dialog.close();
            });
        })();
    </script>

    <?php
}