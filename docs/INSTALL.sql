-- Run with psql against a new Supabase project.
\set ON_ERROR_STOP on

DO $$
BEGIN
    IF to_regclass('auth.users') IS NULL THEN
        RAISE EXCEPTION 'PUTU requires the Supabase Auth schema.';
    END IF;
    IF to_regclass('public.users') IS NOT NULL OR to_regnamespace('putu_bot') IS NOT NULL THEN
        RAISE EXCEPTION 'Use a fresh database. This installer does not upgrade existing data.';
    END IF;
END;
$$;

\ir PUTU_PDM.sql

BEGIN;

ALTER TABLE public.users
    ALTER COLUMN password_hash DROP NOT NULL,
    ADD COLUMN auth_user_id uuid UNIQUE REFERENCES auth.users (id) ON DELETE SET NULL;

-- The class catalog creates lecturers by name. The historical PDM required a code.
ALTER TABLE public.dosen DROP COLUMN kode_dosen;

ALTER TABLE public.kelas ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.users ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.dosen ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.ruangan ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.mata_kuliah ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.tugas ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.jadwal_kuliah ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.pengumuman ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.progres_tugas ENABLE ROW LEVEL SECURITY;

-- The browser uses Supabase Auth. App data is accessed via PHP/PDO.
REVOKE ALL ON public.kelas, public.users, public.dosen, public.ruangan,
    public.mata_kuliah, public.tugas, public.jadwal_kuliah, public.pengumuman,
    public.progres_tugas, public.v_tugas_mahasiswa, public.mv_rekap_kelas
    FROM PUBLIC, anon, authenticated;

COMMIT;

\ir FILE_MIGRATIONS.sql
\ir TELEGRAM.sql
\ir NOTIFICATIONS.sql
\ir TASK_NOTIFICATIONS.sql
\ir JADWAL_SEMENTARA.sql
\ir JADWAL_DARING_LURING.sql
\ir PAKET_KELAS.sql
\ir ARSIP.sql
\ir SUBSCRIPTION_V2.sql
\ir MIDTRANS_SANDBOX.sql
\ir MIDTRANS_CHECKOUT_EXPIRY.sql
\ir PAI.sql
\ir PAI_PERSONALIZATION.sql
\ir PAI_GENDER.sql
\ir PAI_DRAFTS.sql
\ir TUGAS_PRIBADI.sql
