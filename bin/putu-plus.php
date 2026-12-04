<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../app/config/database.php';
require __DIR__ . '/../app/paket.php';

if ($argc !== 5) {
    fwrite(STDERR, "Penggunaan: php bin/putu-plus.php ID_KELAS BULAN NOMINAL REFERENSI_TRANSFER\n");
    exit(1);
}

try {
    $id = filter_var($argv[1], FILTER_VALIDATE_INT) ?: 0;
    $months = filter_var($argv[2], FILTER_VALIDATE_INT) ?: 0;
    $amount = filter_var($argv[3], FILTER_VALIDATE_INT) ?: 0;
    $until = paket_konfirmasi($id, $months, $amount, $argv[4]);
    if ($until === null) {
        fwrite(STDERR, "Kelas tidak ditemukan atau referensi sudah dipakai. Masa aktif tidak berubah.\n");
        exit(1);
    }
    $wib = (new DateTimeImmutable($until))->setTimezone(new DateTimeZone('Asia/Jakarta'));
    echo 'putu. Plus aktif hingga ', $wib->format('d-m-Y H:i'), " WIB.\n";
} catch (InvalidArgumentException $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
} catch (Throwable) {
    fwrite(STDERR, "Konfirmasi belum berhasil. Periksa koneksi dan migrasi paket.\n");
    exit(1);
}
