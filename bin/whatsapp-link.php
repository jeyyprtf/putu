<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../app/config/database.php';
require __DIR__ . '/../app/notification-channels.php';
require_once __DIR__ . '/../app/pai.php';

try {
    $text = trim((string) fgets(STDIN, 3001));
    if (isset($argv[3])) {
        echo pai_chat('whatsapp', $argv[2] ?? '', $argv[1] ?? '', $argv[3], $text) ?? '';
    } else {
        echo notification_whatsapp_command($argv[1] ?? '', $argv[2] ?? '', $text), "\n";
    }
} catch (Throwable) {
    exit(1);
}
