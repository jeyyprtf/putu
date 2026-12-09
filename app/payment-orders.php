<?php

require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/paket.php";
require_once __DIR__ . "/midtrans.php";

function payment_find(string $id, int $class): ?array
{
    return db_one("SELECT * FROM putu_bot.payment_orders WHERE order_id = :id AND id_kelas = :class",
        ["id" => $id, "class" => $class]);
}

function payment_start(int $class, int $owner, int $months, string $nonce, ?callable $create = null): array
{
    if (!isset(PUTU_PLUS_PRICES[$months]) || !preg_match("/^[a-f0-9]{32}$/D", $nonce)) {
        throw new DomainException("Pilihan paket tidak valid.");
    }

    $open = db_one("SELECT * FROM putu_bot.payment_orders WHERE id_kelas = :class
        AND status IN ('creating', 'pending') AND expires_at + INTERVAL '5 minutes' < NOW()", ["class" => $class]);
    if ($open !== null) {
        payment_refresh($open);
    }

    $id = "PUTU-SB-" . $nonce;
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $locked = db_one("SELECT k.owner_id, k.plus_until FROM kelas k JOIN users u
            ON u.id_user = k.owner_id AND u.id_kelas = k.id_kelas AND u.role = 'admin'
            WHERE k.id_kelas = :class AND k.closed_at IS NULL FOR UPDATE OF k", ["class" => $class]);
        if ((int) ($locked["owner_id"] ?? 0) !== $owner || $locked === null) {
            throw new DomainException("Hanya pemilik kelas yang dapat membeli Plus.");
        }
        $order = payment_find($id, $class) ?? db_one("SELECT * FROM putu_bot.payment_orders
            WHERE id_kelas = :class AND status IN ('creating', 'pending')", ["class" => $class]);
        $new = $order === null;
        if ($new) {
            if (!paket_renewal_available($locked["plus_until"])) {
                throw new DomainException("Perpanjangan Plus tersedia mulai H-7 sebelum masa aktif berakhir.");
            }
            $order = db_one("INSERT INTO putu_bot.payment_orders (order_id, id_kelas, purchased_by, months, amount, expires_at)
                VALUES (:id, :class, :owner, :months, :amount, NOW() + INTERVAL '60 minutes') RETURNING *",
                ["id" => $id, "class" => $class, "owner" => $owner, "months" => $months, "amount" => PUTU_PLUS_PRICES[$months]]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    if ((int) $order["months"] !== $months) {
        throw new DomainException("Masih ada pembayaran untuk periode lain. Cek detail paket kelas.");
    }
    if ($new) {
        try {
            $token = ($create ?? "midtrans_create")($order);
        } catch (DomainException $e) {
            db_exec("UPDATE putu_bot.payment_orders SET status = 'failed', updated_at = NOW()
                WHERE order_id = :id AND status = 'creating'", ["id" => $id]);
            throw $e;
        }
        db_exec("UPDATE putu_bot.payment_orders SET snap_token = :token, status = 'pending', updated_at = NOW()
            WHERE order_id = :id AND status IN ('creating', 'pending')", ["token" => $token, "id" => $id]);
        return payment_find($id, $class);
    }
    return $order;
}

function payment_cancel(array $order, ?callable $fetch = null, ?callable $cancel = null): array
{
    $current = payment_refresh($order, $fetch);
    if (!in_array($current["status"], ["creating", "pending"], true)) {
        return $current;
    }

    $cancelled = ($cancel ?? "midtrans_cancel_order")($current);
    if ($cancelled !== null) {
        // Core can acknowledge cancellation without returning the merchant order details.
        return payment_refresh($current, $fetch);
    }

    // Midtrans sudah menutup sesi Snap. Jangan menimpa transaksi yang berubah saat panggilan API.
    return db_one("UPDATE putu_bot.payment_orders
        SET status = 'cancelled', snap_token = NULL, updated_at = NOW()
        WHERE order_id = :id AND provider_id IS NULL AND status IN ('creating', 'pending')
        RETURNING *", ["id" => $current["order_id"]])
        ?? payment_find($current["order_id"], (int) $current["id_kelas"]);
}

function payment_refresh(array $order, ?callable $fetch = null, ?string $transactionId = null): array
{
    $id = $order["order_id"];
    $reference = $transactionId ?? $order["provider_id"];
    $lookup = $fetch ?? static fn(string $key): ?array => midtrans_status($key, $id);
    $status = $lookup($reference ?? $id);
    if ($status === null && $reference === null && $fetch === null && !empty($order["snap_token"])) {
        $reference = midtrans_snap_transaction_id($order["snap_token"]);
        if ($reference !== null) {
            $status = $lookup($reference);
        }
    }
    if ($status === null && $reference !== null) {
        throw new RuntimeException("Midtrans transaction is not visible yet.");
    }
    if ($status === null) {
        db_exec("UPDATE putu_bot.payment_orders SET status = 'expired', snap_token = NULL, updated_at = NOW()
            WHERE order_id = :id AND status IN ('creating', 'pending') AND provider_id IS NULL
            AND expires_at + INTERVAL '5 minutes' < NOW()", ["id" => $id]);
        return payment_find($id, (int) $order["id_kelas"]);
    }

    $amount = (string) $order["amount"];
    $providerId = $status["transaction_id"] ?? null;
    if (($status["order_id"] ?? null) !== $id
        || !in_array($status["gross_amount"] ?? null, [$amount, $amount . ".00", (int) $amount], true)
        || ($status["currency"] ?? "IDR") !== "IDR"
        || ($reference !== null && $reference !== $providerId)
        || !is_string($providerId) || $providerId === "" || strlen($providerId) > 100) {
        throw new RuntimeException("Midtrans transaction details do not match.");
    }

    $successful = (string) ($status["status_code"] ?? "") === "200";
    $next = match (strtolower((string) $status["transaction_status"])) {
        "settlement" => $successful && ($status["fraud_status"] ?? "accept") === "accept" ? "paid" : "pending",
        "capture" => match ($status["fraud_status"] ?? null) {
            "accept" => $successful ? "paid" : "pending",
            "deny" => "denied",
            default => "pending",
        },
        "pending", "authorize" => "pending",
        "deny" => "denied",
        "cancel" => "cancelled",
        "expire" => "expired",
        "failure" => "failed",
        "refund", "partial_refund", "chargeback", "partial_chargeback" => "refunded",
        default => throw new RuntimeException("Unexpected Midtrans status."),
    };
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $class = db_one("SELECT closed_at FROM kelas WHERE id_kelas = :class FOR UPDATE", ["class" => $order["id_kelas"]]);
        $current = db_one("SELECT * FROM putu_bot.payment_orders WHERE order_id = :id FOR UPDATE", ["id" => $id]);
        if ($current === null || $class === null) {
            throw new RuntimeException("Payment order no longer exists.");
        }
        $previous = $current["status"];
        if (!in_array($previous, ["creating", "pending"], true)
            && ($next === "pending" || $previous === "refunded"
                || (in_array($previous, ["paid", "review"], true) && $next !== "refunded"))) {
            $pdo->commit();
            return $current;
        }
        if ($next === "paid") {
            if ($class["closed_at"] !== null) {
                $next = "review";
            } else {
                paket_midtrans_activate($current);
            }
        }
        $method = $status["payment_type"] ?? "";
        $expiry = null;
        if (is_string($status["expiry_time"] ?? null)) {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $status["expiry_time"], new DateTimeZone('Asia/Jakarta'));
            if ($date !== false && $date->format('Y-m-d H:i:s') === $status["expiry_time"]) {
                $expiry = $date->format(DATE_ATOM);
            }
        }
        $updated = db_one("UPDATE putu_bot.payment_orders SET status = :status,
            snap_token = CASE WHEN :keep_token = 'pending' THEN snap_token ELSE NULL END,
            provider_id = :provider, provider_method = :method,
            payment_expires_at = COALESCE(CAST(:expiry AS timestamptz), payment_expires_at),
            updated_at = NOW()
            WHERE order_id = :id RETURNING *", ["id" => $id, "status" => $next, "keep_token" => $next,
            "provider" => $providerId, "expiry" => $expiry, "method" => is_string($method) ? substr($method, 0, 50) : ""]);
        $pdo->commit();
        return $updated;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function payment_deadline(array $order): ?DateTimeImmutable
{
    $deadline = $order["provider_id"] === null ? $order["expires_at"] : $order["payment_expires_at"];
    return $deadline === null ? null : (new DateTimeImmutable($deadline))->setTimezone(new DateTimeZone("Asia/Jakarta"));
}

function payment_label(string $status): string
{
    return match ($status) {
        "creating" => "Menyiapkan pembayaran",
        "pending" => "Menunggu pembayaran",
        "paid" => "Pembayaran terverifikasi",
        "denied" => "Ditolak",
        "cancelled" => "Dibatalkan",
        "expired" => "Kedaluwarsa",
        "refunded" => "Pengembalian atau sengketa · perlu ditinjau",
        "review" => "Pembayaran diterima · kelas ditutup, perlu ditinjau",
        default => "Gagal",
    };
}
