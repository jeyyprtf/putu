<?php

require_once __DIR__ . "/../payment-orders.php";

header("Cache-Control: no-store");
if (($_SERVER["REQUEST_METHOD"] ?? "") !== "POST") {
    header("Allow: POST");
    http_response_code(405);
    return;
}
if (!midtrans_ready()) {
    http_response_code(midtrans_enabled() ? 503 : 404);
    return;
}
$body = file_get_contents("php://input", false, null, 0, 16385);
$data = is_string($body) && strlen($body) <= 16384 ? json_decode($body, true) : null;
if (!is_array($data) || !midtrans_signature_valid($data, env("MIDTRANS_SANDBOX_SIGNATURE_SECRET_KEY"))
    || !preg_match("/^PUTU-SB-[a-f0-9]{32}$/D", $data["order_id"])) {
    http_response_code(400);
    return;
}

try {
    $order = db_one("SELECT * FROM putu_bot.payment_orders WHERE order_id = :id", ["id" => $data["order_id"]]);
    if ($order !== null) {
        if (!in_array($data["gross_amount"], [(string) $order["amount"], $order["amount"] . ".00"], true)) {
            http_response_code(400);
            return;
        }
        $transactionId = $data["transaction_id"] ?? null;
        if (!is_string($transactionId) || $transactionId === "" || strlen($transactionId) > 100) {
            http_response_code(400);
            return;
        }
        payment_refresh($order, transactionId: $transactionId);
    }
    http_response_code(200);
    echo "OK";
} catch (Throwable) {
    error_log("[midtrans] Sandbox webhook verification failed for " . $data["order_id"]);
    http_response_code(503);
}
