-- Jalankan setelah JADWAL_SEMENTARA.sql. Tidak ada tabel atau data yang dihapus.
BEGIN;
SET LOCAL lock_timeout = '5s';

ALTER TABLE public.mata_kuliah ADD COLUMN IF NOT EXISTS id_dosen bigint;
ALTER TABLE public.mata_kuliah
    DROP CONSTRAINT IF EXISTS fk_matkul_dosen_kelas,
    ADD CONSTRAINT fk_matkul_dosen_kelas FOREIGN KEY (id_kelas, id_dosen)
        REFERENCES public.dosen (id_kelas, id_dosen);

CREATE INDEX IF NOT EXISTS idx_matkul_dosen_kelas ON public.mata_kuliah (id_kelas, id_dosen);

-- Isi hanya bila seluruh jadwal lama menunjuk dosen yang sama.
-- Mata kuliah tanpa riwayat atau dengan beberapa dosen perlu dilengkapi lewat halaman admin.
WITH dosen_lama AS (
    SELECT id_kelas, id_matkul, id_dosen FROM public.jadwal_kuliah
    UNION
    SELECT id_kelas, id_matkul, id_dosen FROM public.jadwal_sementara
), pengampu AS (
    SELECT id_kelas, id_matkul, min(id_dosen) AS id_dosen
    FROM dosen_lama
    WHERE id_dosen IS NOT NULL
    GROUP BY id_kelas, id_matkul
    HAVING count(*) = 1
)
UPDATE public.mata_kuliah m SET id_dosen = p.id_dosen
FROM pengampu p
WHERE (m.id_kelas, m.id_matkul) = (p.id_kelas, p.id_matkul) AND m.id_dosen IS NULL;

-- Kolom teori/praktikum dan dosen per jadwal tetap menyimpan data lama.
ALTER TABLE public.jadwal_kuliah
    ALTER COLUMN id_dosen DROP NOT NULL,
    ALTER COLUMN id_ruangan DROP NOT NULL,
    ALTER COLUMN jenis_pertemuan DROP NOT NULL,
    ADD COLUMN IF NOT EXISTS mode_pertemuan text,
    ADD COLUMN IF NOT EXISTS tautan_pertemuan text;

UPDATE public.jadwal_kuliah SET mode_pertemuan = 'luring' WHERE mode_pertemuan IS NULL;

ALTER TABLE public.jadwal_kuliah
    ALTER COLUMN mode_pertemuan SET NOT NULL,
    DROP CONSTRAINT IF EXISTS ck_jadwal_mode_pertemuan,
    ADD CONSTRAINT ck_jadwal_mode_pertemuan CHECK (
        (mode_pertemuan = 'luring' AND id_ruangan IS NOT NULL AND tautan_pertemuan IS NULL)
        OR (mode_pertemuan = 'daring' AND id_ruangan IS NULL
            AND (tautan_pertemuan IS NULL OR (length(tautan_pertemuan) <= 2048 AND tautan_pertemuan ~* '^https?://[^[:space:]]+$')))
    );

ALTER TABLE public.jadwal_sementara
    ADD COLUMN IF NOT EXISTS mode_pertemuan text,
    ADD COLUMN IF NOT EXISTS tautan_pertemuan text;

UPDATE public.jadwal_sementara SET mode_pertemuan = 'luring'
WHERE status IN ('tambahan', 'dipindah') AND mode_pertemuan IS NULL;

ALTER TABLE public.jadwal_sementara
    DROP CONSTRAINT IF EXISTS ck_jadwal_sementara_isi,
    DROP CONSTRAINT IF EXISTS ck_jadwal_sementara_mode_pertemuan,
    ADD CONSTRAINT ck_jadwal_sementara_mode_pertemuan CHECK (
        (status = 'ditiadakan' AND tanggal IS NULL AND id_matkul IS NULL AND id_dosen IS NULL
            AND id_ruangan IS NULL AND jenis_pertemuan IS NULL AND jam_mulai IS NULL AND jam_selesai IS NULL
            AND mode_pertemuan IS NULL AND tautan_pertemuan IS NULL)
        OR (status IN ('tambahan', 'dipindah') AND tanggal IS NOT NULL AND id_matkul IS NOT NULL
            AND jam_mulai IS NOT NULL AND jam_selesai IS NOT NULL AND jam_mulai < jam_selesai
            AND mode_pertemuan IS NOT NULL AND (
                (mode_pertemuan = 'luring' AND id_ruangan IS NOT NULL AND tautan_pertemuan IS NULL)
                OR (mode_pertemuan = 'daring' AND id_ruangan IS NULL AND (tautan_pertemuan IS NULL
                    OR (length(tautan_pertemuan) <= 2048 AND tautan_pertemuan ~* '^https?://[^[:space:]]+$')))
            ))
    );

COMMIT;
