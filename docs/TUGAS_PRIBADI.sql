BEGIN;

CREATE TABLE IF NOT EXISTS public.tugas_pribadi (
    id_tugas_pribadi bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_user bigint NOT NULL REFERENCES public.users (id_user) ON DELETE CASCADE,
    id_matkul bigint REFERENCES public.mata_kuliah (id_matkul) ON DELETE SET NULL,
    judul varchar(200) NOT NULL CHECK (btrim(judul) <> ''),
    deskripsi text,
    deadline timestamptz,
    jenis_tugas varchar(20) CHECK (jenis_tugas IN ('tugas', 'praktikum', 'proyek')),
    status varchar(10) NOT NULL DEFAULT 'todo' CHECK (status IN ('todo', 'doing', 'done')),
    diarsipkan_at timestamptz CHECK (diarsipkan_at IS NULL OR status = 'done')
);

CREATE INDEX IF NOT EXISTS idx_tugas_pribadi_pemilik ON public.tugas_pribadi (id_user);
CREATE INDEX IF NOT EXISTS idx_tugas_pribadi_matkul ON public.tugas_pribadi (id_matkul);
ALTER TABLE public.tugas_pribadi ENABLE ROW LEVEL SECURITY;

CREATE OR REPLACE VIEW public.v_arsip_tugas_pribadi
WITH (security_invoker = true) AS
SELECT id_tugas_pribadi, id_user, id_matkul, judul, deskripsi, deadline, jenis_tugas, status, diarsipkan_at
FROM public.tugas_pribadi
WHERE diarsipkan_at IS NOT NULL AND status = 'done';

REVOKE ALL ON public.tugas_pribadi, public.v_arsip_tugas_pribadi
FROM PUBLIC, anon, authenticated;

COMMIT;
