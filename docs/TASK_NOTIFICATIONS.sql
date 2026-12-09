BEGIN;
SET LOCAL lock_timeout = '5s';
ALTER TABLE public.tugas ADD COLUMN created_at TIMESTAMPTZ;
ALTER TABLE public.tugas ALTER COLUMN created_at SET DEFAULT CURRENT_TIMESTAMP;
ALTER TABLE putu_bot.deliveries DROP CONSTRAINT deliveries_kind_check;
ALTER TABLE putu_bot.deliveries ADD CONSTRAINT deliveries_kind_check
    CHECK (kind IN ('deadline', 'pengumuman', 'tugas_baru', 'terlambat'));
COMMIT;
