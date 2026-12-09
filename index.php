<?php

if (explode('?', $_SERVER['REQUEST_URI'] ?? '', 2)[0] === '/webhooks/midtrans/sandbox') {
    require __DIR__ . '/app/webhooks/midtrans.php';
    return;
}

// URL lama tetap didukung. File di app/pages/ juga bisa dibuka langsung.
$pages = ['', 'home', 'bantuan', 'dashboard', 'tugas', 'tugas-pribadi', 'jadwal', 'pengumuman', 'arsip', 'anggota', 'pengaturan', 'login', 'register', 'lupa-password', 'reset-password', 'gabung', 'not-found'];
$page = $_GET['page'] ?? '';

if (!is_string($page) || !in_array($page, $pages, true)) {
    http_response_code(404);
    require __DIR__ . '/app/pages/not-found.php';
    exit;
}

if ($page === '') {
    $page = 'home';
}
require __DIR__ . '/app/pages/' . $page . '.php';
