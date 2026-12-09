<?php

const MIDTRANS_WEBHOOK = "/webhooks/midtrans/sandbox";

function midtrans_enabled(): bool
{
    return env("PUTU_MIDTRANS_SANDBOX", "0") === "1";
}

function midtrans_ready(): bool
{
    return midtrans_enabled()
        && str_starts_with(env("MIDTRANS_SANDBOX_CLIENT_KEY", ""), "SB-Mid-client-")
        && str_starts_with(env("MIDTRANS_SANDBOX_SERVER_KEY", ""), "SB-Mid-server-")
        && env("MIDTRANS_SANDBOX_SIGNATURE_SECRET_KEY") !== null
        && parse_url(env("APP_URL", ""), PHP_URL_SCHEME) === "https"
        && (bool) filter_var(env("APP_URL", ""), FILTER_VALIDATE_URL);
}

function midtrans_request(string $url, ?array $payload = null, array $headers = [], bool $post = false, bool $authenticate = true): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_HTTPHEADER => [...$headers, "Accept: application/json", "Content-Type: application/json"],
    ]);
    if ($authenticate) {
        curl_setopt($ch, CURLOPT_USERPWD, env("MIDTRANS_SANDBOX_SERVER_KEY") . ":");
        curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
    }
    if ($payload !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_THROW_ON_ERROR));
    } elseif ($post) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, '');
    }
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $data = is_string($body) ? json_decode($body, true) : null;
    if (!is_array($data)) {
        throw new RuntimeException("Midtrans response unavailable.");
    }
    return [$code, $data];
}

function midtrans_create(array $order): string
{
    $base = rtrim(env("APP_URL"), "/");
    $finish = $base . "/app/pages/pengaturan.php?paket=midtrans&putu_order=" . rawurlencode($order["order_id"]);
    [$code, $data] = midtrans_request("https://app.sandbox.midtrans.com/snap/v1/transactions", [
        "transaction_details" => ["order_id" => $order["order_id"], "gross_amount" => (int) $order["amount"]],
        "callbacks" => ["finish" => $finish, "error" => $finish],
        "gopay" => ["enable_callback" => true, "callback_url" => $finish],
        "shopeepay" => ["callback_url" => $finish],
        "page_expiry" => ["unit" => "minute", "duration" => 60],
    ], ["X-Override-Notification: " . $base . MIDTRANS_WEBHOOK]);
    if ($code >= 200 && $code < 300 && is_string($data["token"] ?? null) && $data["token"] !== "") {
        return $data["token"];
    }

    // A duplicate or ambiguous response can mean Midtrans already created the order.
    if (in_array($code, [401, 403], true)) {
        throw new DomainException("Kredensial pembayaran Sandbox ditolak.");
    }
    throw new RuntimeException("Midtrans checkout unavailable.");
}

/** Classic and BI-SNAP transactions are looked up in different Midtrans namespaces. */
function midtrans_status(string $id, ?string $expectedOrder = null, ?array &$headers = null): ?array
{
    $url = "https://api.sandbox.midtrans.com/v2/" . rawurlencode($id) . "/status";
    $headers = [];
    [$code, $data] = midtrans_request($url);
    if ($expectedOrder !== null && $id !== $expectedOrder && in_array($code, [200, 404], true)
        && ($data["order_id"] ?? null) !== $expectedOrder) {
        $headers = ["transaction-source: SNAP_API"];
        [$code, $data] = midtrans_request($url, headers: $headers);
    }
    if (in_array($code, [200, 404], true) && (string) ($data["status_code"] ?? "") === "404") {
        // Snap can return 404 until a payer selects a payment method.
        return null;
    }
    if ($code !== 200 || !isset($data["transaction_status"])) {
        throw new RuntimeException("Midtrans status unavailable.");
    }
    return $data;
}

/** Snap can identify a charge even when Core cannot resolve its merchant order ID. */
function midtrans_snap_transaction_id(string $token): ?string
{
    [$code, $data] = midtrans_request("https://app.sandbox.midtrans.com/snap/v1/transactions/"
        . rawurlencode($token) . "/status", authenticate: false);
    if ($code >= 200 && $code < 300 && is_string($data["transaction_id"] ?? null) && $data["transaction_id"] !== "") {
        return $data["transaction_id"];
    }
    if ($code >= 200 && $code < 300 && ($data["error_messages"] ?? null) === ["Payment has not been made"]) {
        return null;
    }
    throw new RuntimeException("Midtrans Snap status unavailable.");
}

/** null berarti sesi Snap dibatalkan sebelum transaksi pembayaran dibuat. */
function midtrans_cancel_order(array $order): ?array
{
    $snapOnly = $order["provider_id"] === null;
    if ($snapOnly && empty($order["snap_token"])) {
        throw new DomainException("Checkout masih disiapkan. Cek status sebelum membatalkan.");
    }
    if ($snapOnly) {
        [$code, $data] = midtrans_request("https://app.sandbox.midtrans.com/snap/v1/transactions/"
            . rawurlencode($order["snap_token"]) . "/cancel", post: true);
    } else {
        $status = midtrans_status($order["provider_id"], $order["order_id"], $headers);
        if (($status["order_id"] ?? null) !== $order["order_id"]
            || ($status["transaction_id"] ?? null) !== $order["provider_id"]) {
            throw new DomainException("Midtrans belum mengonfirmasi identitas transaksi.");
        }
        [$code, $data] = midtrans_request("https://api.sandbox.midtrans.com/v2/"
            . rawurlencode($order["provider_id"]) . "/cancel", headers: $headers, post: true);
    }
    if ($code === 403 || (string) ($data["status_code"] ?? "") === "403") {
        throw new DomainException("Pembatalan belum diizinkan oleh Midtrans.");
    }
    if ($snapOnly && ($data["error_messages"] ?? null) === ["token already canceled"]) {
        return null;
    }
    if ($code >= 200 && $code < 300) {
        if ($snapOnly && !empty($data["canceled_at"])) {
            return null;
        }
        if (!$snapOnly && (string) ($data["status_code"] ?? "") === "200" && ($data["transaction_status"] ?? null) === "cancel") {
            return $data;
        }
    }
    throw new DomainException("Midtrans belum mengonfirmasi pembatalan. Cek status transaksi sebelum mencoba lagi.");
}

function midtrans_signature_valid(array $data, string $key): bool
{
    foreach (["order_id", "status_code", "gross_amount", "signature_key"] as $field) {
        if (!is_string($data[$field] ?? null)) {
            return false;
        }
    }
    return hash_equals(hash("sha512", $data["order_id"] . $data["status_code"] . $data["gross_amount"] . $key), $data["signature_key"]);
}
