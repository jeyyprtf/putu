<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../app/config/database.php';
require __DIR__ . '/../app/notification-channels.php';
require_once __DIR__ . '/../app/pai.php';

try {
    $image = ($argv[4] ?? '') === 'image';
    $text = $image ? json_decode((string) fgets(STDIN, 10000), true, 2, JSON_THROW_ON_ERROR)
        : trim((string) stream_get_contents(STDIN, 3000));
    if (!$image && strcasecmp($text, '/disconnect') === 0) {
        echo notification_whatsapp_command($argv[1] ?? '', $argv[2] ?? '', 'STOP'), "\n";
    } elseif (isset($argv[3])) {
        $load = $image ? static function (): string {
            // Ask the gateway for bytes only after pai_chat has authorized the message.
            fwrite(STDOUT, "READY\n");
            fflush(STDOUT);
            return (string) stream_get_contents(STDIN, PAI_MAX_IMAGE_BYTES + 1);
        } : null;
        echo pai_chat('whatsapp', $argv[2] ?? '', $argv[1] ?? '', $argv[3], $text, $load) ?? '';
    } else {
        echo notification_whatsapp_command($argv[1] ?? '', $argv[2] ?? '', $text), "\n";
    }
} catch (Throwable) {
    exit(1);
}
