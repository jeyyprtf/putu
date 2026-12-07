BEGIN;
SET LOCAL lock_timeout = '5s';

CREATE TABLE putu_bot.pai_sessions (
    id_kelas BIGINT NOT NULL REFERENCES public.kelas (id_kelas) ON DELETE CASCADE,
    id_user BIGINT NOT NULL REFERENCES public.users (id_user) ON DELETE CASCADE,
    channel TEXT NOT NULL CHECK (channel IN ('telegram', 'whatsapp')),
    history JSONB NOT NULL CHECK (jsonb_typeof(history) = 'array'),
    summary TEXT NOT NULL DEFAULT '',
    expires_at TIMESTAMPTZ NOT NULL,
    PRIMARY KEY (id_kelas, id_user, channel)
);
CREATE INDEX pai_sessions_expires ON putu_bot.pai_sessions (expires_at);

CREATE TABLE putu_bot.pai_usage (
    request_id TEXT PRIMARY KEY,
    id_kelas BIGINT NOT NULL REFERENCES public.kelas (id_kelas) ON DELETE CASCADE,
    id_user BIGINT REFERENCES public.users (id_user) ON DELETE SET NULL,
    channel TEXT NOT NULL CHECK (channel IN ('telegram', 'whatsapp')),
    period DATE NOT NULL,
    monthly_tokens INTEGER NOT NULL CHECK (monthly_tokens >= 0),
    topup_tokens INTEGER NOT NULL CHECK (topup_tokens >= 0),
    billed_tokens INTEGER CHECK (billed_tokens >= 0),
    usage_unknown BOOLEAN NOT NULL DEFAULT FALSE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX pai_usage_class_period ON putu_bot.pai_usage (id_kelas, period);

CREATE TABLE putu_bot.pai_topups (
    id_kelas BIGINT NOT NULL REFERENCES public.kelas (id_kelas) ON DELETE CASCADE,
    reference TEXT NOT NULL,
    purchased_by BIGINT REFERENCES public.users (id_user) ON DELETE SET NULL,
    tokens INTEGER NOT NULL CHECK (tokens > 0),
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_kelas, reference)
);

ALTER TABLE putu_bot.pai_sessions ENABLE ROW LEVEL SECURITY;
ALTER TABLE putu_bot.pai_usage ENABLE ROW LEVEL SECURITY;
ALTER TABLE putu_bot.pai_topups ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON putu_bot.pai_sessions, putu_bot.pai_usage, putu_bot.pai_topups FROM PUBLIC, anon, authenticated;
COMMIT;
