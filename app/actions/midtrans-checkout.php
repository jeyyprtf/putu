<?php

header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");
if (!$sandboxCheckout || !csrf_verify()) {
    http_response_code(403);
    echo json_encode(["message" => tr("Pembayaran Sandbox tidak tersedia untuk sesi ini.")]);
    return;
}
session_write_close();

try {
    $class = (int) $user["id_kelas"];
    if (post_str("aksi") === "midtrans_start") {
        $order = payment_start($class, (int) $user["id_user"],
            filter_var(post_str("months"), FILTER_VALIDATE_INT) ?: 0, post_str("nonce"));
    } else {
        $id = post_str("order_id");
        $order = preg_match("/^PUTU-SB-[a-f0-9]{32}$/D", $id) ? payment_find($id, $class) : null;
        if ($order === null) {
            http_response_code(404);
            echo json_encode(["message" => tr("Transaksi tidak ditemukan.")]);
            return;
        }
        if (post_str("aksi") === "midtrans_cancel" && in_array($order["status"], ["creating", "pending"], true)) {
            $order = payment_cancel($order);
        } elseif (post_str("aksi") === "midtrans_status" && $order["status"] !== "paid") {
            $order = payment_refresh($order);
        }
    }
    $deadline = payment_deadline($order);
    echo json_encode([
        "id" => $order["order_id"],
        "status" => $order["status"],
        "label" => tr(payment_label($order["status"])),
        "token" => $order["snap_token"],
        "deadline_label" => $order["provider_id"] === null ? tr("Pilih metode sebelum") : tr("Bayar sebelum"),
        "deadline" => $deadline ? $deadline->format("d/m/Y H:i") . " WIB" : null,
        "months" => (int) $order["months"],
    ], JSON_THROW_ON_ERROR);
} catch (DomainException $e) {
    http_response_code(409);
    echo json_encode(["message" => tr($e->getMessage())]);
} catch (Throwable) {
    http_response_code(503);
    error_log("[midtrans] Sandbox checkout or status unavailable.");
    echo json_encode(["message" => tr("Pembayaran belum bisa diproses. Cek status di detail paket sebelum mencoba lagi.")]);
}
