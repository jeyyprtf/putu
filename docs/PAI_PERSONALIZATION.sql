BEGIN;
SET LOCAL lock_timeout = '5s';

CREATE TABLE putu_bot.pai_preferences (
    id_user BIGINT PRIMARY KEY REFERENCES public.users (id_user) ON DELETE CASCADE,
    preset TEXT NOT NULL DEFAULT 'default'
        CHECK (preset IN ('default', 'formal', 'semangat', 'gen_z', 'bestie', 'sweet')),
    nickname TEXT NOT NULL DEFAULT '' CHECK (char_length(nickname) <= 24),
    answer_length TEXT NOT NULL DEFAULT 'normal'
        CHECK (answer_length IN ('singkat', 'normal', 'detail')),
    emoji_enabled BOOLEAN NOT NULL DEFAULT TRUE,
    reminder_style BOOLEAN NOT NULL DEFAULT TRUE
);

ALTER TABLE putu_bot.pai_preferences ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON putu_bot.pai_preferences FROM PUBLIC, anon, authenticated;
COMMIT;
