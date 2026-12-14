<?php
// Included by tests/pai.php with a fresh _test database and a loopback provider.
expect(str_ends_with(env('DB_NAME', ''), '_test') && getenv('PAI_API_KEY') === 'fixture', 'Fixture only');
db_exec("INSERT INTO mata_kuliah (id_kelas,nama_matkul,sks,semester) VALUES (:class,'Desain UI/UX',3,2)", ['class'=>$class]);
db_exec("INSERT INTO mata_kuliah (id_kelas,nama_matkul,sks,semester) VALUES (:class,'Rahasia B',3,2)", ['class'=>$classB]);
$third = fixtureUser('Student');
expect(kelas_gabung($third, $invite), 'Join failed');
db_exec('INSERT INTO putu_bot.accounts (id_user, chat_id, connected_at) VALUES (:user, 3003, CURRENT_TIMESTAMP)', ['user'=>$third]);
$draftNumber = static function ($text) {
    expect(preg_match('/^Draf (\d+) /', $text, $matches) === 1, 'Missing draft: ' . $text);
    return $matches[1];
};
$initial = pai_wallet($class, pai_period())['used'];
expect(str_contains(pai_chat('telegram','3003','','51','Buat tugas baru'), 'admin kelas'), 'Student allowed');
expect(str_contains($wa('50','/pengumuman Halo | Tes'), 'Telegram'), 'WhatsApp publication allowed');
expect(str_contains($chat('51','/tugas Rahasia B | Uji | Coba | 2099-11-10 10:00'), 'Mata kuliah mana'), 'Wrong class course');
expect(str_contains($chat('52','/tugas Basis Data | Uji | Coba | 2099-11-10 10:00'), 'Mata kuliah mana'), 'Ambiguous course');
expect(str_contains($chat('53','/tugas UIUX | Uji | Coba | 2020-01-10 10:00'), 'masa depan'), 'Past date');
$partial = $chat('54','Buat tugas UIUX Analisis web, Laporan evaluasi, deadline 16 Desember 2099');
expect(str_contains($partial, 'Jam berapa') && !str_contains($partial, 'konfirmasi draf'), 'Missing time guessed');
$v1 = $draftNumber($partial);
$preview = $chat('55','23.59, ganti tanggal 17');
$v2 = $draftNumber($preview);
expect(str_contains($preview, "konfirmasi draf {$v2}”"), 'Missing confirmation number in the rendered instruction');
expect(str_contains($preview, 'Desain UI/UX') && str_contains($preview, '2099-12-17 23:59') && $v1 !== $v2, 'Revision failed');
expect(str_contains($chat('56',"konfirmasi draf $v1"), 'tidak cocok'), 'Old confirmation accepted');
expect(str_contains($wa('57',"konfirmasi draf $v2"), 'Telegram'), 'Cross-channel confirmation');
$forward = $update;
$forward['message']['message_id'] = 58;
$forward['message']['text'] = "konfirmasi draf $v2";
$forward['message']['forward_origin'] = ['type'=>'hidden_user'];
telegram_handle_update($forward, $send);
expect(!db_one("SELECT 1 FROM tugas WHERE judul_tugas='Analisis web'"), 'Early publication');
expect(str_contains($chat('59',"konfirmasi draf $v2"), 'sudah terbit'), 'Publish failed');
expect($chat('59',"konfirmasi draf $v2") === null, 'Redelivery');
expect(str_contains($chat('60',"konfirmasi draf $v2"), 'sudah terbit'), 'Missing receipt');
$rows = db_all("SELECT t.dibuat_oleh, m.id_kelas, t.jenis_tugas FROM tugas t JOIN mata_kuliah m USING(id_matkul) WHERE judul_tugas='Analisis web'");
expect(count($rows) === 1 && $rows[0]['id_kelas'] === $class && $rows[0]['dibuat_oleh'] === $member && $rows[0]['jenis_tugas'] === 'proyek', 'Wrong task scope or duplicates');

putenv('PAI_NATIVE_TOOLS=1');
$news = $chat('61','Umumkan ke kelas, bawa laptop');
putenv('PAI_NATIVE_TOOLS=0');
$v3 = $draftNumber($news);
expect(str_contains($news, 'penting') && str_contains($news, 'Harap membawa laptop.'), 'Native preparation');
expect(str_contains($chat('62',"/compact"), 'ringkas'), 'Compact failed');
expect(str_contains($chat('63',"konfirmasi draf $v3"), 'sudah terbit'), 'News not published');
$published = db_all("SELECT * FROM pengumuman WHERE judul='Bawa laptop'");
expect(count($published) === 1 && $published[0]['is_penting'] && $published[0]['id_kelas'] === $class, 'Bad announcement');
$pending = array_filter(notification_pending(['telegram']), fn($n)=>$n['kind'] === 'pengumuman' && $n['source_id'] === $published[0]['id_pengumuman']);
expect(count($pending) === 2, 'Publication was not queued for both eligible class members');
expect(pai_wallet($class,pai_period())['used'] === $initial + 273, 'Only draft extraction should cost tokens');
echo "PASS: admin Telegram drafts, revision, native and JSON, confirmation, delivery queue and isolation.\n";

$prepare = '/pengumuman Tes | Pesan kelas | biasa';
foreach (['/stop','/new','/clear','batal draf'] as $i=>$cancel) {
    $number = $draftNumber($chat("cancel-$i", $prepare));
    $chat("command-$i", $cancel);
    expect(str_contains($chat("stale-$i", "konfirmasi draf $number"), 'Tidak ada draf'), "Stale draft after $cancel");
}
$number = $draftNumber($chat('expiry',$prepare));
db_exec("UPDATE putu_bot.pai_drafts SET expires_at = CURRENT_TIMESTAMP - INTERVAL '1 second'");
expect(str_contains($chat('expired',"konfirmasi draf $number"),'Tidak ada draf'), 'Expired draft');
db_exec("UPDATE users SET role='admin' WHERE id_user=:id", ['id'=>$third]);
$number = $draftNumber(pai_chat('telegram','3003','','role',$prepare));
db_exec("UPDATE users SET role='mahasiswa' WHERE id_user=:id", ['id'=>$third]);
expect(str_contains(pai_chat('telegram','3003','','revoked',"konfirmasi draf $number"), 'admin kelas'), 'Role revoked');
expect(!db_one("SELECT 1 FROM pengumuman WHERE judul='Tes'"), 'Cancelled or revoked news published');
foreach (['telegram'=>$chat,'whatsapp'=>$wa] as $channel=>$ask) {
    $ask('start-new','/new');
    $ask('p1','tandai tugas pribadi Poster sedang dikerjakan');
    $ask('p2','tandai tugas pribadi Poster sedang dikerjakan');
    $ask('compact','/compact');
    $session = $readSession($channel);
    expect(count(json_decode($session['history'],true)) === 1 && $session['summary'] !== '' && str_contains($session['history'],'pendingProgress'), 'Compact lost context');
    expect(str_contains($ask('stop','/stop'),'tetap terhubung') && !str_contains($readSession($channel)['history'],'pendingProgress'), 'Stop failed');
    expect(str_contains($ask('confirm','konfirmasi status'),'Tidak ada perubahan'), 'Stop left a pending write');
    $ask('fresh','/new');
    expect(!$readSession($channel), 'New left session');
}
echo "PASS: expiry, cancellation, demotion, /new, /stop and /compact on both channels.\n";

// Separate connections racing to confirm the same draft must publish just once.
$number = $draftNumber($chat('race', '/pengumuman Balapan | Tolong cek dokumen | biasa'));
$jobs = [];
foreach (['confirm-A','confirm-B'] as $requestId) {
    $code = 'require "app/config/database.php"; require "app/pai.php"; echo pai_chat("telegram","1001","",$argv[1],$argv[2]);';
    $process = proc_open([PHP_BINARY, '-r', $code, $requestId, "konfirmasi draf $number"],
        [1=>['pipe','w'],2=>['pipe','w']], $pipes);
    $jobs[] = [$process,$pipes];
}
foreach ($jobs as [$process,$pipes]) {
    $result = stream_get_contents($pipes[1]);
    expect(proc_close($process) === 0 && str_contains($result,'sudah terbit'), 'Race confirmation failed');
}
expect(db_one("SELECT count(*) AS n FROM pengumuman WHERE judul='Balapan'")['n'] === 1, 'Race duplicated a post');

// Force a failure after the insert and before the receipt commits.
$number = $draftNumber($chat('fault', '/pengumuman Rollback | Uji transaksi'));
db_exec("ALTER TABLE putu_bot.pai_drafts ADD CONSTRAINT fixture_no_receipt CHECK (result_id IS NULL)");
try {
    $chat('fault-confirm', "konfirmasi draf $number");
    throw new RuntimeException('Expected a rollback');
} catch (PDOException $e) {
    expect($e->getCode() === '23514', 'Unexpected DB error');
}
expect(!db_one("SELECT 1 FROM pengumuman WHERE judul='Rollback'"), 'Failed transaction published');
db_exec("ALTER TABLE putu_bot.pai_drafts DROP CONSTRAINT fixture_no_receipt");
expect(str_contains($chat('fault-confirm', "konfirmasi draf $number"), 'sudah terbit'), 'Rollback blocked retry');

$adapter = static function (int $id, string $text) use ($update,$send,&$sent) {
    $message = $update;
    $message['message']['message_id'] = $id;
    $message['message']['text'] = $text;
    telegram_handle_update($message, $send);
    return end($sent)[1];
};
$number = $draftNumber($adapter(901, '/tugas UIUX | Riset <UI> | Cek materi | 2099-12-16 14:30 | tugas'));
expect(str_contains($adapter(902,'/draf'), 'Riset &lt;UI&gt;'), 'Telegram HTML escape');
expect(str_contains($adapter(903,'/stop'),'tetap terhubung') && str_contains($adapter(904,"konfirmasi draf $number"),'Tidak ada draf'), 'Telegram stop');
$number = $draftNumber($adapter(908, '/pengumuman Tautan | Uji akun lama'));
db_exec("UPDATE putu_bot.accounts SET connected_at=CURRENT_TIMESTAMP WHERE id_user=:id", ['id'=>$member]);
expect(str_contains($adapter(909,"konfirmasi draf $number"),'Tidak ada draf'), 'Relink kept draft');
$number = $draftNumber($adapter(905, '/pengumuman Paket | Uji kedaluwarsa'));
db_exec("UPDATE kelas SET plus_until=CURRENT_TIMESTAMP - INTERVAL '1 day' WHERE id_kelas=:id", ['id'=>$class]);
expect(str_contains($adapter(906,"konfirmasi draf $number"),'Plus aktif') && !db_one("SELECT 1 FROM pengumuman WHERE judul='Paket'"), 'Expired Plus');
$adapter(907, '/disconnect');
expect(!pai_identity('telegram','1001','') && !db_one('SELECT 1 FROM putu_bot.pai_drafts WHERE id_user=:id',['id'=>$member]), 'Disconnect kept draft');
$cli = proc_open([PHP_BINARY, __DIR__ . '/../bin/whatsapp-link.php', '628123456789', '123456@lid', 'disconnect'],
    [['pipe','r'],['pipe','w'],['pipe','w']], $pipes);
fwrite($pipes[0], "/disconnect\n");
fclose($pipes[0]);
expect(str_contains(stream_get_contents($pipes[1]), 'dihentikan') && proc_close($cli) === 0
    && !pai_identity('whatsapp','123456@lid','628123456789'), 'WA disconnect command');
echo "PASS: concurrent confirmation, atomic rollback and retry, expired Plus, HTML escaping and disconnect.\n";
