<?php

const PUTU_PLUS_PRICES = [1 => 39000, 6 => 204000];

const PUTU_PLUS_RENEWAL_DAYS = 7;

function paket_renewal_available(?string $plusUntil, ?DateTimeImmutable $now = null): bool
{
    $now ??= new DateTimeImmutable();
    return $plusUntil === null
        || (new DateTimeImmutable($plusUntil))->getTimestamp()
            <= $now->getTimestamp() + PUTU_PLUS_RENEWAL_DAYS * 86400;
}

function paket_rupiah(int $amount): string
{
    return 'Rp' . number_format($amount, 0, ',', '.');
}

/** Catat transfer yang sudah diverifikasi oleh pengelola dan perpanjang kelas secara atomik. */
function paket_konfirmasi(int $kelas, int $months, int $amount, string $reference): ?string
{
    $reference = strtoupper(trim($reference));
    if ($kelas < 1 || (PUTU_PLUS_PRICES[$months] ?? null) !== $amount
        || !preg_match('/^[A-Z0-9][A-Z0-9._-]{5,99}$/D', $reference)) {
        throw new InvalidArgumentException('ID kelas, periode, nominal, atau referensi transfer tidak valid.');
    }

    $result = db_one(
        "WITH confirmed AS (
            INSERT INTO putu_bot.class_payments (reference, id_kelas, months, amount)
            SELECT :reference, id_kelas, :months, :amount
            FROM public.kelas WHERE id_kelas = :kelas AND closed_at IS NULL
            ON CONFLICT (reference) DO NOTHING
            RETURNING id_kelas, months
         )
         UPDATE public.kelas k
         SET plus_until = ((GREATEST(k.trial_until, k.plus_until, CURRENT_TIMESTAMP) AT TIME ZONE 'Asia/Jakarta')
                           + make_interval(months => confirmed.months)) AT TIME ZONE 'Asia/Jakarta'
         FROM confirmed WHERE k.id_kelas = confirmed.id_kelas
         RETURNING k.plus_until",
        ['reference' => $reference, 'kelas' => $kelas, 'months' => $months, 'amount' => $amount]
    );

    return $result['plus_until'] ?? null;
}

function paket_demo_upgrade(int $kelas, int $owner, int $months, string $nonce): bool
{
    if (!isset(PUTU_PLUS_PRICES[$months]) || !preg_match('/^[a-f0-9]{32}$/D', $nonce)) {
        throw new DomainException('Pilihan paket tidak valid.');
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $row = db_one("SELECT k.owner_id, k.plus_until FROM kelas k JOIN users u
            ON u.id_user = k.owner_id AND u.id_kelas = k.id_kelas AND u.role = 'admin'
            WHERE k.id_kelas = :kelas AND k.closed_at IS NULL FOR UPDATE OF k", ['kelas' => $kelas]);
        if ($row === null || (int) $row['owner_id'] !== $owner) {
            throw new DomainException('Hanya pemilik kelas yang dapat mengaktifkan Plus.');
        }
        $inserted = db_exec("INSERT INTO putu_bot.class_payments
            (reference, id_kelas, months, amount, payment_method, purchased_by)
            VALUES (:reference, :kelas, :months, :amount, 'demo', :owner) ON CONFLICT (reference) DO NOTHING",
            ['reference' => 'DEMO-' . $kelas . '-' . $nonce, 'kelas' => $kelas, 'months' => $months,
                'amount' => PUTU_PLUS_PRICES[$months], 'owner' => $owner]);
        if ($inserted === 1) {
            if (!paket_renewal_available($row['plus_until'])) {
                throw new DomainException('Perpanjangan Plus tersedia mulai H-7 sebelum masa aktif berakhir.');
            }
            db_exec("UPDATE kelas SET plus_until = ((GREATEST(plus_until, CURRENT_TIMESTAMP) AT TIME ZONE 'Asia/Jakarta')
                + make_interval(months => :months)) AT TIME ZONE 'Asia/Jakarta' WHERE id_kelas = :kelas",
                ['months' => $months, 'kelas' => $kelas]);
        }
        $pdo->commit();
        return $inserted === 1;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

// Dipanggil dalam transaksi yang sudah mengunci kelas dan order.
function paket_midtrans_activate(array $order): void
{
    $inserted = db_exec("INSERT INTO putu_bot.class_payments
        (reference, id_kelas, months, amount, payment_method, purchased_by)
        VALUES (:id, :class, :months, :amount, 'midtrans_sandbox', :buyer)
        ON CONFLICT (reference) DO NOTHING",
        ["id" => $order["order_id"], "class" => $order["id_kelas"], "months" => $order["months"],
            "amount" => $order["amount"], "buyer" => $order["purchased_by"]]);
    if ($inserted === 1) {
        db_exec("UPDATE kelas SET plus_until = ((GREATEST(trial_until, plus_until, CURRENT_TIMESTAMP)
            AT TIME ZONE 'Asia/Jakarta') + make_interval(months => :months)) AT TIME ZONE 'Asia/Jakarta'
            WHERE id_kelas = :class", ["months" => $order["months"], "class" => $order["id_kelas"]]);
    }
}
