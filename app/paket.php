<?php

const PUTU_PLUS_PRICES = [1 => 24000, 6 => 120000];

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
            FROM public.kelas WHERE id_kelas = :kelas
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
