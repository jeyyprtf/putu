BEGIN;
SET LOCAL lock_timeout = '5s';
ALTER TABLE putu_bot.payment_orders ADD COLUMN IF NOT EXISTS payment_expires_at TIMESTAMPTZ;
COMMIT;
