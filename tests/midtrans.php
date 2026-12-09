<?php

require __DIR__ . "/../app/payment-orders.php";
require __DIR__ . "/../app/kelas.php";

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

check(in_array(env("DB_HOST"), ["127.0.0.1", "localhost"], true)
    && str_ends_with(env("DB_NAME", ""), "_test"), "Use a disposable local _test database.");
check((int) db()->query("SELECT COUNT(*) FROM users")->fetchColumn() === 0, "Test database must be empty.");

function fixtureUser(string $name): int
{
    return (int) db_one("INSERT INTO users (nama, email) VALUES (:name, :email) RETURNING id_user",
        ["name" => $name, "email" => "$name@example.test"])["id_user"];
}

$owner = fixtureUser("owner");
$member = fixtureUser("member");
$other = fixtureUser("other");
kelas_gabung($member, kelas_buat($owner, "Kelas A"));
kelas_buat($other, "Kelas B");
$class = (int) db_one("SELECT id_kelas FROM users WHERE id_user = :id", ["id" => $owner])["id_kelas"];
$classB = (int) db_one("SELECT id_kelas FROM users WHERE id_user = :id", ["id" => $other])["id_kelas"];
$creates = 0;
$create = static function (array $order) use (&$creates): string {
    check($order["status"] === "creating", "Order must exist before calling provider.");
    $creates++;
    return "fixture-token";
};
foreach ([[$member, 1], [$other, 1], [$owner, 2]] as [$buyer, $months]) {
    try {
        payment_start($class, $buyer, $months, str_repeat("a", 32), $create);
        throw new RuntimeException("Unauthorized purchase or invalid period accepted.");
    } catch (DomainException) {
    }
}
$trialPlusMonth = db_one("SELECT trial_until + INTERVAL '1 month' AS until FROM kelas WHERE id_kelas = :class", ["class" => $class])["until"];
$order = payment_start($class, $owner, 1, str_repeat("a", 32), $create);
$id = $order["order_id"];
check($order["status"] === "pending" && (int) $order["amount"] === 39000, "Invalid monthly checkout.");
check(payment_start($class, $owner, 1, str_repeat("b", 32), $create)["order_id"] === $id && $creates === 1, "Duplicate active order.");
check(payment_find($id, $classB) === null, "Cross-class order lookup.");
check(payment_refresh($order, fn () => null)["status"] === "pending", "A closed Snap popup must keep pending order.");
$payload = ["order_id" => $id, "status_code" => "200", "gross_amount" => "39000.00"];
$payload["signature_key"] = hash("sha512", $id . "20039000.00fixture");
check(midtrans_signature_valid($payload, "fixture") && !midtrans_signature_valid($payload, "wrong"), "Signature check.");
$remote = $payload + ["transaction_id" => "fixture-id", "payment_type" => "bank_transfer", "transaction_status" => "settlement"];
try {
    payment_refresh($order, fn () => array_replace($remote, ["gross_amount" => "1.00"]));
    throw new LogicException("Changed amount accepted.");
} catch (RuntimeException) {
}

foreach ([["fraud_status" => "challenge"], ["status_code" => "202"]] as $unconfirmed) {
    check(payment_refresh($order, fn () => array_replace($remote, $unconfirmed))["status"] === "pending",
        "Unconfirmed settlement must keep the order pending.");
    check(db_one("SELECT plus_until FROM kelas WHERE id_kelas = :class", ["class" => $class])["plus_until"] === null,
        "Unconfirmed settlement changed Plus.");
}
$byTransactionId = static function (string $reference) use ($remote): ?array {
    return $reference === $remote["transaction_id"] ? $remote : null;
};
check(payment_refresh($order, $byTransactionId, $remote["transaction_id"])["status"] === "paid",
    "A settlement visible only by webhook transaction ID must activate Plus.");
check(payment_refresh(payment_find($id, $class), $byTransactionId)["status"] === "paid",
    "Subsequent polling must use the stored provider ID.");
payment_refresh($order, fn () => $remote);
$late = payment_refresh($order, fn () => array_replace($remote, ["transaction_status" => "pending"]));
check($late["status"] === "paid", "Late pending changed paid status.");
check(payment_start($class, $owner, 1, str_repeat("a", 32), $create)["status"] === "paid" && $creates === 1, "Replay bought another package.");
$until = fn () => db_one("SELECT plus_until FROM kelas WHERE id_kelas = :class", ["class" => $class])["plus_until"];
check($until() === $trialPlusMonth, "Must preserve trial and extend exactly once.");
try {
    payment_start($class, $owner, 6, str_repeat("f", 32), $create);
    throw new RuntimeException("Premature renewal was accepted.");
} catch (DomainException) {
}
check($creates === 1, "Premature renewal contacted the payment provider.");
db_exec("UPDATE kelas SET trial_until = NOW() - INTERVAL '1 day', plus_until = NOW() + INTERVAL '6 days' WHERE id_kelas = :class", ["class" => $class]);
$beforeRenewal = $until();
$semester = payment_start($class, $owner, 6, str_repeat("c", 32), $create);
check((int) $semester["amount"] === 204000, "Incorrect semester total.");
$capture = array_replace($remote, ["order_id" => $semester["order_id"], "gross_amount" => "204000.00",
    "transaction_id" => "fixture-cc", "transaction_status" => "capture", "fraud_status" => "challenge"]);
check(payment_refresh($semester, fn () => $capture)["status"] === "pending", "Fraud challenge activated Plus.");
check($until() === $beforeRenewal, "Unverified capture changed Plus.");
$renewal = db_one("SELECT plus_until + INTERVAL '6 months' AS until FROM kelas WHERE id_kelas = :class", ["class" => $class])["until"];
$settled = payment_refresh($semester, fn () => array_replace($capture, ["fraud_status" => "accept"]));
check($settled["status"] === "paid", "Renewal must be marked paid after verification.");
payment_refresh($semester, fn () => array_replace($capture, ["fraud_status" => "accept"]));
check($until() === $renewal, "Renewal did not preserve active Plus.");
check(payment_refresh($semester, fn () => array_replace($capture, ["transaction_status" => "refund"]))["status"] === "refunded"
    && $until() === $renewal, "Refund must be recorded for review.");

db_exec("UPDATE kelas SET plus_until = NOW() + INTERVAL '1 day' WHERE id_kelas = :class", ["class" => $class]);
$beforeFailure = $until();
foreach (["deny" => "denied", "cancel" => "cancelled", "expire" => "expired"] as $remoteStatus => $expected) {
    $attempt = payment_start($class, $owner, 1, bin2hex(random_bytes(16)), $create);
    $failed = payment_refresh($attempt, fn () => array_replace($remote, ["order_id" => $attempt["order_id"], "transaction_status" => $remoteStatus]));
    check($failed["status"] === $expected && $failed["snap_token"] === null && $until() === $beforeFailure, "Incorrect terminal state.");
}
$initial = payment_start($class, $owner, 1, bin2hex(random_bytes(16)), $create);
check(payment_deadline($initial)?->getTimestamp() === strtotime($initial["expires_at"]), "Show Snap page expiry before choosing a method.");
try {
    payment_cancel($initial, fn () => null, static fn () => throw new DomainException("Missing cancellation permission"));
    throw new RuntimeException("Provider rejection should not mark an order cancelled.");
} catch (DomainException) {
    check(payment_find($initial["order_id"], $class)["status"] === "pending", "Provider rejection changed pending status.");
}
$closed = payment_cancel($initial, fn () => null, function (array $order): ?array {
    check($order["provider_id"] === null && $order["snap_token"] === "fixture-token", "Cancel an uncharged payment through the Snap session.");
    return null;
});
check($closed["status"] === "cancelled" && $closed["snap_token"] === null, "Confirmed Snap cancellation did not clear token.");

$pendingOrder = payment_start($class, $owner, 1, bin2hex(random_bytes(16)), $create);
check($pendingOrder["order_id"] !== $closed["order_id"], "Changing methods must create a fresh order.");
$pendingStatus = array_replace($remote, [
    "order_id" => $pendingOrder["order_id"], "transaction_status" => "pending",
    "expiry_time" => "2030-02-04 15:30:00",
]);
$methodOrder = payment_refresh($pendingOrder, fn () => $pendingStatus);
check(payment_deadline($methodOrder)?->format(DATE_ATOM) === "2030-02-04T15:30:00+07:00", "Use the method expiry sent by Midtrans.");
$closedMethod = payment_cancel($methodOrder, function () use (&$pendingStatus): array {
    return $pendingStatus;
}, function (array $order) use (&$pendingStatus): array {
    check($order["provider_id"] !== null, "Cancel an issued payment through the transaction API.");
    $pendingStatus["transaction_status"] = "cancel";
    return ["status_code" => "200", "transaction_status" => "cancel"];
});
check($closedMethod["status"] === "cancelled" && $closedMethod["snap_token"] === null
    && $until() === $beforeFailure, "Confirmed cancellation must leave Plus unchanged.");

$past = payment_start($class, $owner, 1, bin2hex(random_bytes(16)), $create);
db_exec("UPDATE kelas SET trial_until = NOW() - INTERVAL '2 months', plus_until = NOW() - INTERVAL '1 day' WHERE id_kelas = :class", ["class" => $class]);
$paid = payment_cancel($past, fn () => array_replace($remote, ["order_id" => $past["order_id"]]),
    static fn () => throw new RuntimeException("Never send cancellation for a settled order."));
check($paid["status"] === "paid", "Settlement received during cancellation must still grant Plus.");
check(strtotime($until()) >= strtotime("+1 month") - 2, "Expired Plus renewal must start from now.");
check(db_one("SELECT plus_until FROM kelas WHERE id_kelas = :class", ["class" => $classB])["plus_until"] === null, "Other class received Plus.");
check((int) db()->query("SELECT COUNT(*) FROM putu_bot.class_payments WHERE payment_method = 'midtrans_sandbox'")->fetchColumn() === 3,
    "Unexpected number of confirmed payments.");

echo "OK - Midtrans Sandbox fixture lifecycle\n";
