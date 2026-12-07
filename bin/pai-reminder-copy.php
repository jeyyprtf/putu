<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../app/config/database.php';
require __DIR__ . '/../app/pai.php';
require __DIR__ . '/../app/notification-style.php';

$tmp = null;
try {
    $config = ['base' => env('PAI_BASE_URL'), 'model' => env('PAI_MODEL'), 'key' => env('PAI_API_KEY')];
    if (in_array(null, $config, true)) throw new RuntimeException('Konfigurasi provider belum lengkap.');
    $directory = notification_private_dir();
    $presets = [];
    $tokens = 0;
    foreach (array_keys(PAI_PRESETS) as $preset) {
        $result = pai_run_node(['config' => $config, 'mode' => 'reminder-pack', 'preset' => $preset]);
        $variants = notification_style_validate($result['variants'] ?? null);
        if ($variants === null) throw new RuntimeException('Variasi untuk preset ' . $preset . ' tidak valid.');
        $presets[$preset] = $variants;
        $tokens += $result['tokens'];
    }

    $tmp = tempnam($directory, '.pai-copy-');
    if ($tmp === false || !chmod($tmp, 0600)) throw new RuntimeException('Cache privat belum bisa dibuat.');
    $payload = json_encode(['version' => 1, 'presets' => $presets], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    if (file_put_contents($tmp, $payload, LOCK_EX) !== strlen($payload)
        || !rename($tmp, $directory . '/' . NOTIFICATION_STYLE_FILE)) {
        throw new RuntimeException('Cache privat belum bisa disimpan.');
    }
    echo 'Variasi pengingat tersimpan. Token provider: ', $tokens, PHP_EOL;
} catch (Throwable $error) {
    if (is_string($tmp) && is_file($tmp)) unlink($tmp);
    fwrite(STDERR, "Variasi pengingat gagal diperbarui. Cache sebelumnya atau template bawaan tetap dipakai.\n");
    exit(1);
}
