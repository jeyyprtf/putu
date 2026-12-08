<?php

$root = dirname(__DIR__);
$path = explode('?', $_SERVER['REQUEST_URI'] ?? '/', 2)[0];

// Semua URL yang dibuat halaman berangkat dari root domain.
$_SERVER['SCRIPT_NAME'] = '/index.php';

if ($path === '/' || $path === '/index.php') {
    require $root . '/index.php';
    return;
}

if ($path === '/webhooks/midtrans/sandbox') {
    require $root . '/app/webhooks/midtrans.php';
    return;
}

$pages = [
    '/app/pages/home.php',
    '/app/pages/login.php',
    '/app/pages/register.php',
    '/app/pages/cek-email.php',
    '/app/pages/verifikasi-email.php',
    '/app/pages/lupa-password.php',
    '/app/pages/reset-password.php',
    '/app/pages/logout.php',
    '/app/pages/gabung.php',
    '/app/pages/dashboard.php',
    '/app/pages/tugas.php',
    '/app/pages/tugas-pribadi.php',
    '/app/pages/jadwal.php',
    '/app/pages/pengumuman.php',
    '/app/pages/arsip.php',
    '/app/pages/anggota.php',
    '/app/pages/pengaturan.php',
    '/app/pages/developer.php',
    '/app/pages/admin/admin.php',
    '/app/pages/admin/jadwal.php',
    '/app/pages/admin/tugas.php',
    '/app/pages/admin/pengumuman.php',
];

if (in_array($path, $pages, true)) {
    require $root . $path;
    return;
}

$assets = [
    '/manifest.webmanifest' => 'application/manifest+json',
    '/public/assets/icons/putu-180.png' => 'image/png',
    '/public/assets/icons/putu-192.png' => 'image/png',
    '/public/assets/icons/putu-512.png' => 'image/png',
    '/resources/css/app.css' => 'text/css; charset=utf-8',
    '/public/assets/images/kelas-reminder.webp' => 'image/webp',
    '/public/assets/images/library-study.jpg' => 'image/jpeg',
    '/public/assets/images/Hero.jpg' => 'image/jpeg',

    // Gambar carousel beranda.
    '/public/assets/images/hero-reminder-dashboard.webp' => 'image/webp',
    '/public/assets/images/hero-dashboard.webp' => 'image/webp',
    '/public/assets/images/hero-mahasiswa.webp' => 'image/webp',
    '/public/assets/images/hero-whatsapp.webp' => 'image/webp',
    '/public/assets/images/hero-tugas.webp' => 'image/webp',
    '/public/assets/images/hero-jadwal.webp' => 'image/webp',
    '/public/assets/images/dashboard-desktop.webp' => 'image/webp',
    '/public/assets/images/dashboard-mobile.webp' => 'image/webp',
    '/public/assets/images/tugas-mobile.webp' => 'image/webp',
    '/public/assets/images/jadwal-mobile.webp' => 'image/webp',

    '/public/assets/js/app.js' => 'text/javascript; charset=utf-8',
    '/public/assets/js/putu-plus.js' => 'text/javascript; charset=utf-8',
    '/public/assets/js/web-push.js' => 'text/javascript; charset=utf-8',
    '/notification-sw.js' => 'text/javascript; charset=utf-8',
];

$file = $root . $path;
if (isset($assets[$path]) && is_file($file) && is_readable($file)) {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($method !== 'GET' && $method !== 'HEAD') {
        header('Allow: GET, HEAD');
        http_response_code(405);
        return;
    }

    header('Content-Type: ' . $assets[$path]);
    header('Content-Length: ' . filesize($file));

    if ($method === 'GET') {
        readfile($file);
    }

    return;
}

require $root . '/app/pages/not-found.php';
