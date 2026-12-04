-- Kelas yang sudah ada memulai 30 hari gratis saat migrasi ini dijalankan.
BEGIN;
SET LOCAL lock_timeout = '5s';

ALTER TABLE public.kelas
    ADD COLUMN trial_until TIMESTAMPTZ NOT NULL DEFAULT (CURRENT_TIMESTAMP + INTERVAL '720 hours'),
    ADD COLUMN plus_until TIMESTAMPTZ;

ALTER TABLE public.kelas ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON public.kelas FROM PUBLIC, anon, authenticated;

CREATE TABLE putu_bot.class_payments (
    reference TEXT PRIMARY KEY,
    id_kelas BIGINT NOT NULL REFERENCES public.kelas (id_kelas),
    months INTEGER NOT NULL CHECK (months IN (1, 6)),
    amount INTEGER NOT NULL CHECK (amount > 0),
    confirmed_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

ALTER TABLE putu_bot.class_payments ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON putu_bot.class_payments FROM PUBLIC, anon, authenticated;

COMMIT;
