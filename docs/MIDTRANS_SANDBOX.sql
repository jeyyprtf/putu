BEGIN;
SET LOCAL lock_timeout = '5s';

ALTER TABLE putu_bot.class_payments DROP CONSTRAINT class_payments_payment_method_check,
    ADD CHECK (payment_method IN ('manual', 'demo', 'midtrans_sandbox'));

CREATE TABLE putu_bot.payment_orders (
    order_id TEXT PRIMARY KEY,
    id_kelas BIGINT NOT NULL REFERENCES public.kelas ON DELETE CASCADE,
    purchased_by BIGINT REFERENCES public.users ON DELETE SET NULL,
    months INTEGER NOT NULL CHECK (months IN (1, 6)),
    amount INTEGER NOT NULL CHECK (amount > 0),
    status TEXT NOT NULL DEFAULT 'creating' CHECK (status IN
        ('creating', 'pending', 'paid', 'denied', 'cancelled', 'expired', 'failed', 'refunded', 'review')),
    snap_token TEXT,
    provider_id TEXT,
    provider_method TEXT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at TIMESTAMPTZ NOT NULL
);

CREATE UNIQUE INDEX payment_orders_open_class ON putu_bot.payment_orders (id_kelas)
    WHERE status IN ('creating', 'pending');
CREATE INDEX payment_orders_history ON putu_bot.payment_orders (id_kelas, created_at DESC);

ALTER TABLE putu_bot.payment_orders ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON putu_bot.payment_orders FROM PUBLIC, anon, authenticated;
COMMIT;
