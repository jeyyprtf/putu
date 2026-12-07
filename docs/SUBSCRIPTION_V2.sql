BEGIN;
SET LOCAL lock_timeout = '5s';

ALTER TABLE public.kelas
    ADD COLUMN owner_id BIGINT REFERENCES public.users (id_user) ON DELETE SET NULL,
    ADD COLUMN owner_contact_public BOOLEAN NOT NULL DEFAULT FALSE,
    ADD COLUMN closed_at TIMESTAMPTZ;

-- The original schema did not record the creator. Ambiguous classes need an operator assignment.
UPDATE public.kelas k SET owner_id = a.owner_id
FROM (
    SELECT id_kelas, MIN(id_user) AS owner_id
    FROM public.users WHERE role = 'admin' AND id_kelas IS NOT NULL
    GROUP BY id_kelas HAVING COUNT(*) = 1
) a WHERE a.id_kelas = k.id_kelas;

ALTER TABLE putu_bot.class_payments
    ADD COLUMN purchased_by BIGINT REFERENCES public.users (id_user) ON DELETE SET NULL,
    ADD COLUMN payment_method TEXT NOT NULL DEFAULT 'manual'
        CHECK (payment_method IN ('manual', 'demo'));

COMMIT;
