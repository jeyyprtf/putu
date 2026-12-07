BEGIN;

ALTER TABLE public.progres_tugas
    ADD COLUMN IF NOT EXISTS diarsipkan_at timestamptz
        CONSTRAINT ck_progres_tugas_arsip CHECK (diarsipkan_at IS NULL OR status = 'done');

ALTER TABLE public.pengumuman
    ADD COLUMN IF NOT EXISTS diarsipkan_at timestamptz,
    ADD COLUMN IF NOT EXISTS arsip_otomatis_dikecualikan boolean NOT NULL DEFAULT false;

CREATE OR REPLACE VIEW public.v_arsip_tugas
WITH (security_invoker = true) AS
SELECT p.id_user, m.id_kelas, p.diarsipkan_at,
       t.id_tugas, t.judul_tugas, t.deskripsi, t.deadline, m.nama_matkul
FROM public.progres_tugas AS p
JOIN public.tugas AS t ON t.id_tugas = p.id_tugas AND t.aktif
JOIN public.mata_kuliah AS m ON m.id_matkul = t.id_matkul
JOIN public.users AS u ON u.id_user = p.id_user AND u.id_kelas = m.id_kelas
WHERE p.diarsipkan_at IS NOT NULL AND p.status = 'done';

-- 720 jam adalah 30 hari sejak waktu terbit, dalam zona waktu sesi apa pun.
CREATE OR REPLACE VIEW public.v_pengumuman_status_arsip
WITH (security_invoker = true) AS
SELECT p.id_pengumuman, p.id_kelas, p.dibuat_oleh, p.judul, p.isi_pengumuman,
       p.is_penting, p.created_at,
       COALESCE(p.diarsipkan_at, CASE
           WHEN NOT p.arsip_otomatis_dikecualikan
                AND p.created_at + INTERVAL '720 hours' <= CURRENT_TIMESTAMP
           THEN p.created_at + INTERVAL '720 hours'
       END) AS arsip_at
FROM public.pengumuman AS p;

-- Aplikasi mengakses data via PHP/PDO. View ini tidak untuk klien Supabase.
REVOKE ALL ON public.v_arsip_tugas, public.v_pengumuman_status_arsip
FROM PUBLIC, anon, authenticated;

COMMIT;
