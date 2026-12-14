BEGIN;
SET LOCAL lock_timeout = '5s';

ALTER TABLE putu_bot.pai_preferences
    ADD COLUMN IF NOT EXISTS user_gender TEXT NOT NULL DEFAULT 'neutral'
    CHECK (user_gender IN ('neutral', 'female', 'male'));

COMMIT;
