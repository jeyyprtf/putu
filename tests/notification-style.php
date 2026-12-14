<?php
require __DIR__ . '/../app/config/database.php';
require __DIR__ . '/../app/telegram.php';
require __DIR__ . '/../app/notifications.php';

function styleCheck(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}

$dir = sys_get_temp_dir() . '/putu-notification-style-' . bin2hex(random_bytes(6));
mkdir($dir, 0700);
putenv('PUTU_NOTIFICATION_DIR=' . $dir);
$cacheFile = $dir . '/' . NOTIFICATION_STYLE_FILE;

try {
    file_put_contents($cacheFile, json_encode(['version' => 1, 'presets' => [
        'formal' => [
            'deadline' => ['Mohon cek tugas berikut.', 'Silakan periksa tugas berikut.'],
            'urgent' => ['Mohon segera cek tugas.', 'Tenggat tugas segera berakhir.'],
            'news' => ['Berikut kabar terbaru.', 'Mohon simak kabar terbaru.'],
        ],
        'bestie' => ['deadline' => ['https://fake.example', 'Dua kalimat yang valid.']],
    ]]));
    $message = [
        'channel' => 'telegram', 'kind' => 'deadline', 'deadline' => date(DATE_ATOM, time() + 1800),
        'title' => 'Laporan <contoh>', 'course' => 'Basis Data', 'id_user' => 10, 'source_id' => 5,
        'preset' => 'formal', 'nickname' => 'Nara', 'emoji_enabled' => false,
    ];
    $intro = notification_style_intro($message);
    styleCheck(str_starts_with($intro, 'Nara, ') && in_array($intro, ['Nara, mohon segera cek tugas.', 'Nara, tenggat tugas segera berakhir.'], true),
        'Urgent reminder must use formal generated cache and opt-in nickname.');
    styleCheck(notification_style_intro($message) === $intro, 'Retries must retain the same intro.');
    $normal = array_replace($message, ['deadline' => date(DATE_ATOM, time() + 20000)]);
    styleCheck(notification_style_intro($normal) !== $intro, 'Next-day reminder must use non-urgent copy.');
    $rendered = notification_message($message);
    $telegram = notification_telegram_text($rendered);
    styleCheck(str_contains($telegram, 'Laporan &lt;contoh&gt;') && str_contains($telegram, 'Deadline ')
        && str_contains($telegram, 'Basis Data') && !str_contains($rendered['title'], '⏰'),
        'Telegram must escape data, preserve deadline and honor emoji setting.');

    $wa = array_replace($message, ['channel' => 'whatsapp', 'preset' => 'bestie']);
    styleCheck(str_starts_with(notification_message($wa)['body'], 'Nara, ') && !str_contains(notification_message($wa)['body'], 'https://fake.example'),
        'Malformed cache must fall back to safe local WhatsApp copy.');
    foreach (['male' => 'Bro, ', 'female' => 'Bes, '] as $gender => $prefix) {
        $bestie = array_replace($wa, ['nickname' => '', 'user_gender' => $gender]);
        styleCheck(str_starts_with(notification_style_intro($bestie), $prefix), 'Wrong Bestie reminder');
        $bestie['nickname'] = 'Ken';
        styleCheck(str_starts_with(notification_style_intro($bestie), 'Ken, '), 'Custom nickname lost');
    }
    $off = array_replace($message, ['reminder_style' => false]);
    styleCheck(str_starts_with(notification_message($off)['body'], $message['title']), 'Opt-out must preserve the original body.');
    $web = array_replace($message, ['channel' => 'web']);
    styleCheck(!str_contains(notification_message($web)['body'], 'Nara'), 'Web Push must not pick up chat personalization.');
    $news = array_replace($message, ['kind' => 'pengumuman', 'body' => 'Isi resmi pengumuman.']);
    styleCheck(str_contains(notification_message($news)['body'], 'Isi resmi pengumuman.'), 'Copy must preserve actual announcement.');
    echo "PASS: reminder packs, urgent variants, nickname, cache fallback, opt-out, Telegram escaping and WhatsApp rendering.\n";
} finally {
    unlink($cacheFile);
    rmdir($dir);
}
