<?php
/** Integration fixture on a fresh, disposable database. Run via tests/pai-provider.cjs. */
require __DIR__ . '/../app/config/database.php';
require __DIR__ . '/../app/kelas.php';
require __DIR__ . '/../app/anggota.php';
require __DIR__ . '/../app/paket.php';
require __DIR__ . '/../app/telegram.php';
require __DIR__ . '/../app/auth.php';
require __DIR__ . '/../app/notifications.php';
require_once __DIR__ . '/../app/profil.php';

function expect(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

function rejected(callable $action, string $message): void
{
    try {
        $action();
    } catch (DomainException) {
        return;
    }
    throw new RuntimeException($message);
}

expect(str_ends_with(env('DB_NAME', ''), '_test') && getenv('PAI_API_KEY') === 'fixture', 'Run only with local fixture.');
expect((int) db_one('SELECT count(*) AS n FROM users')['n'] === 0, 'Use an empty test database.');
function fixtureUser(string $label): int
{
    return (int) db_one('INSERT INTO users (nama, email) VALUES (:name, :email) RETURNING id_user',
        ['name' => $label, 'email' => strtolower($label) . '@example.test'])['id_user'];
}

$owner = fixtureUser('Owner');
$member = fixtureUser('Member');
$other = fixtureUser('Other');
$invite = kelas_buat($owner, 'Kelas A');
expect(is_string($invite) && kelas_gabung($member, $invite), 'Create and join class.');
kelas_buat($other, 'Kelas B');
$class = (int) db_one('SELECT id_kelas FROM users WHERE id_user = :id', ['id' => $owner])['id_kelas'];
$classB = (int) db_one('SELECT id_kelas FROM users WHERE id_user = :id', ['id' => $other])['id_kelas'];
expect($class !== $classB, 'Two isolated classes');
$nonce = str_repeat('a', 32);
rejected(fn () => paket_demo_upgrade($class, $member, 6, $nonce), 'Member purchase accepted');
rejected(fn () => paket_demo_upgrade($class, $other, 6, $nonce), 'Other class purchase accepted');
rejected(fn () => anggota_kelola($owner, $class, $other, 'transfer_owner'), 'Other class transfer accepted');
rejected(fn () => anggota_kelola($member, $class, $owner, 'keluarkan'), 'Removing owner accepted');
expect(pai_chat('telegram', '1001', '', '1', 'tugas') === null, 'Unlinked chat accepted');
db_exec('INSERT INTO putu_bot.accounts (id_user, chat_id, connected_at, wa_chat, wa_sender, wa_connected_at) VALUES (:id, 1001, CURRENT_TIMESTAMP, :wa, :sender, CURRENT_TIMESTAMP)',
    ['id' => $member, 'wa' => '123456@lid', 'sender' => '628123456789']);
expect(str_contains(pai_chat('telegram', '1001', '', '1', 'tugas'), 'Plus aktif'), 'Trial can use AI');
rejected(fn () => pai_preferences_save($member, $class, 'formal', 'Nara', 'singkat', false, true),
    'Trial can save Plus preferences');
expect(profil_ambil($member)['user_gender'] === 'neutral', 'Missing neutral default');
expect(profil_ubah($member, 'Member', '081234567890', 'female')
    && pai_preferences($member)['user_gender'] === 'female'
    && profil_ambil($other)['user_gender'] === 'neutral', 'Profile choice must stay private on trial');
rejected(fn () => profil_ubah($member, 'Wrong', null, 'invalid'), 'Bad profile gender accepted');
expect(profil_ambil($member)['no_hp'] === '081234567890', 'Invalid gender partially updated profile');
expect(paket_demo_upgrade($class, $owner, 6, $nonce), 'Owner upgrade failed');
expect(!paket_demo_upgrade($class, $owner, 6, $nonce), 'Duplicate upgrade processed');
$payment = db_one('SELECT months, amount, payment_method FROM putu_bot.class_payments WHERE id_kelas = :class', ['class' => $class]);
expect((int) $payment['amount'] === 204000 && $payment['payment_method'] === 'demo', 'Wrong demo transaction');
expect(pai_topup_demo($class, $owner, 500, $nonce), 'Owner topup failed');
expect(!pai_topup_demo($class, $owner, 500, $nonce), 'Duplicate topup processed');
rejected(fn () => pai_preferences_save($member, $classB, 'formal', 'Nara', 'singkat', false, true),
    'Another class can be used to change preferences');
rejected(fn () => pai_preferences_save($member, $class, 'formal', '<b>Nara</b>', 'singkat', false, true),
    'Untrusted nickname accepted');
rejected(fn () => pai_preferences_save($member, $class, 'raw prompt', 'Nara', 'singkat', false, true),
    'Unknown preset accepted');
rejected(fn () => pai_preferences_save($member, $class, 'bestie', '', 'normal', true, true, 'bad'),
    'Invalid gender accepted');
foreach (['female', 'male'] as $gender) {
    pai_preferences_save($member, $class, 'bestie', '', 'normal', true, true, $gender);
    expect(profil_ambil($member)['user_gender'] === $gender && pai_preferences($member)['user_gender'] === $gender && pai_preferences($other)['user_gender'] === 'neutral',
        'Gender did not persist privately');
}
pai_preferences_save($member, $class, 'formal', 'Nara', 'singkat', false, true);
$personal = pai_preferences($member);
expect($personal['user_gender'] === 'neutral', 'Could not reset gender');
expect($personal['preset'] === 'formal' && $personal['nickname'] === 'Nara' && !$personal['emoji_enabled'],
    'Personal preferences did not persist.');
expect(pai_preferences($owner)['preset'] === 'default' && pai_preferences($other)['nickname'] === '',
    'Personal preference escaped the account');

expect(profil_ubah($member, 'Member', null, 'male') && pai_preferences($member) === array_replace($personal, ['user_gender' => 'male']),
    'Profile edit changed unrelated PAI preferences');
expect(profil_ubah($member, 'Member', null, 'neutral') && pai_preferences($member) === $personal, 'Neutral reset failed');

rejected(fn () => pai_topup_demo($class, $other, 500, $nonce), 'Other class topup accepted');
rejected(fn () => pai_topup_demo($class, $member, 500, $nonce), 'Member topup accepted');

function fixtureTask(int $class, int $owner, string $title, string $duration): int
{
    $course = db_one("INSERT INTO mata_kuliah (id_kelas, nama_matkul, sks, semester)
        VALUES (:class, 'Basis Data', 3, 2) RETURNING id_matkul", ['class' => $class])['id_matkul'];
    return (int) db_one("INSERT INTO tugas (id_matkul, dibuat_oleh, judul_tugas, deskripsi, deadline)
        VALUES (:course, :owner, :title, '', CURRENT_TIMESTAMP + CAST(:duration AS interval)) RETURNING id_tugas",
        compact('course', 'owner', 'title', 'duration'))['id_tugas'];
}
fixtureTask($class, $owner, 'Tugas berikutnya', '3 hours');
fixtureTask($class, $owner, 'Tugas lebih dekat', '1 hour');
$done = fixtureTask($class, $owner, 'Tugas sudah selesai', '2 hours');
fixtureTask($classB, $other, 'TASK OUTSIDE CLASS', '20 minutes');
db_exec("INSERT INTO progres_tugas (id_user,id_tugas,status,selesai_at) VALUES (:user,:task,'done',CURRENT_TIMESTAMP)",
    ['user' => $member, 'task' => $done]);
db_exec("INSERT INTO pengumuman (id_kelas, dibuat_oleh, judul, isi_pengumuman, diarsipkan_at)
    VALUES (:class,:owner,'Pengumuman arsip','fixture', CURRENT_TIMESTAMP)",
    ['class' => $class, 'owner' => $owner]);
$classData = pai_data($class, $member, new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')));
expect($classData['announcements'] === [], 'Archived announcements must not be passed to the assistant.');
expect(count($classData['progressByCourse']) === 1 && $classData['progressByCourse'][0]['course'] === 'Basis Data'
    && (int) $classData['progressByCourse'][0]['total'] === 3 && (int) $classData['progressByCourse'][0]['done'] === 1,
    'Course progress must aggregate only user progress in the authenticated class.');

$reminders = notification_pending(['telegram', 'whatsapp']);
expect($reminders !== [], 'Reminder fixtures are missing');
foreach ($reminders as $reminder) {
    expect($reminder['preset'] === 'formal' && $reminder['nickname'] === 'Nara' && !$reminder['emoji_enabled'],
        'Delivery must select the same account’s current preferences');
}
expect(pai_chat('whatsapp', '123456@lid', '628999999999', '1', 'tugas') === null, 'Wrong WA sender accepted');
$sent = [];
$send = function (int $id, string $message, ?string $mode = null) use (&$sent): void { $sent[] = [$id, $message, $mode]; };
$update = ['message' => ['message_id' => 5, 'chat' => ['id' => 1001, 'type' => 'private'],
    'from' => ['id' => 1001], 'text' => 'Tugasku yang belum selesai?']];
telegram_handle_update($update, $send);
expect(count($sent) === 1 && $sent[0][0] === 1001 && str_starts_with($sent[0][1], 'Nara, ')
    && !str_contains($sent[0][1], '✨') && str_contains($sent[0][1], '1. Tugas lebih dekat')
    && str_contains($sent[0][1], '2. Tugas berikutnya'), 'Telegram answer or deadline order wrong');
telegram_handle_update($update, $send);
expect(count($sent) === 1, 'Telegram redelivery duplicated answer');
$channel = proc_open([PHP_BINARY, __DIR__ . '/../bin/whatsapp-link.php', '628123456789', '123456@lid', '1'],
    [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
expect(is_resource($channel), 'WA adapter failed to start');
fwrite($pipes[0], "Tugasku belum selesai?\n");
fclose($pipes[0]);
$waReply = stream_get_contents($pipes[1]);
fclose($pipes[1]);
fclose($pipes[2]);
expect(proc_close($channel) === 0 && pai_telegram_html($waReply) === $sent[0][1] && $sent[0][2] === 'HTML' && str_contains($sent[0][1], '<b>1. Tugas lebih dekat</b>'), 'WA CLI answer wrong');
$wallet = pai_wallet($class, pai_period());
expect($wallet['used'] === 480 && $wallet['topup'] === 500000 && $wallet['monthly'] === pai_monthly_limit() - 480,
    'Usage must include both provider calls and debit monthly first');
expect((int) db_one('SELECT COUNT(*) AS n FROM putu_bot.pai_sessions WHERE id_user = :user', ['user' => $member])['n'] === 2,
    'Channels must have separate sessions');
expect(pai_wallet($classB, pai_period())['used'] === 0, 'Other class credits affected');
db_exec("UPDATE putu_bot.pai_usage SET created_at = CURRENT_TIMESTAMP - INTERVAL '10 seconds'");
expect(str_contains(pai_chat('telegram', '1001', '', '6', 'instruksi luar'), 'progres Anda sendiri'), 'Out-of-scope response wrong');
expect(pai_wallet($class, pai_period())['used'] === 565, 'Intent-only request uses one provider call');
db_exec("UPDATE kelas SET plus_until = CURRENT_TIMESTAMP - INTERVAL '1 day' WHERE id_kelas = :id", ['id' => $class]);
session_boot();
$_SESSION['uid'] = $owner;
expect(current_user(true)['package_status'] === 'grace' && current_user()['class_active'], 'Grace period locked writes');
db_exec("UPDATE kelas SET plus_until = CURRENT_TIMESTAMP - INTERVAL '8 days' WHERE id_kelas = :id", ['id' => $class]);
expect(current_user(true)['package_status'] === 'read_only' && !current_user()['class_active'], 'Read-only status wrong');
db_exec("UPDATE kelas SET plus_until = CURRENT_TIMESTAMP - INTERVAL '60 days' WHERE id_kelas = :id", ['id' => $class]);
expect(current_user(true)['package_status'] === 'pending_deletion', 'Retention end wrong');
expect(paket_demo_upgrade($class, $owner, 1, str_repeat('b', 32)) && current_user(true)['package_status'] === 'plus',
    'Renewal must reactivate expired class');
anggota_kelola($owner, $class, $member, 'transfer_owner');
expect((int) current_user(true)['owner_id'] === $member, 'Ownership transfer failed');
rejected(fn () => paket_demo_upgrade($class, $owner, 1, str_repeat('c', 32)), 'Old owner can renew');

db_exec("UPDATE putu_bot.pai_sessions SET expires_at = CURRENT_TIMESTAMP - INTERVAL '1 second'");
putenv('PAI_MONTHLY_TOKENS=1200');
db_exec("INSERT INTO putu_bot.pai_usage (request_id, id_kelas, id_user, channel, period, monthly_tokens, topup_tokens, billed_tokens)
    VALUES ('fixture:seed-spend', :class, :user, 'telegram', :period, 535, 0, 535)",
    ['class' => $class, 'user' => $member, 'period' => pai_period()]);
expect(str_contains(pai_chat('whatsapp', '123456@lid', '628123456789', '2', 'Tugasku?'), 'Tugas lebih dekat'),
    'PAI failed to use top-up after the monthly allowance');
$wallet = pai_wallet($class, pai_period());
expect($wallet['monthly'] === 0 && $wallet['topup'] === 499860 && $wallet['used'] === 1340,
    'Settlement must spend all remaining monthly credits first and then top-up');
expect((int) db_one("SELECT jsonb_array_length(history) AS n FROM putu_bot.pai_sessions
    WHERE channel = 'whatsapp' AND id_user = :user", ['user' => $member])['n'] === 1,
    'Expired context must not be reused');
db_exec("UPDATE putu_bot.pai_topups SET tokens = 140 WHERE id_kelas = :class", ['class' => $class]);
db_exec("UPDATE putu_bot.pai_usage SET created_at = CURRENT_TIMESTAMP - INTERVAL '10 seconds'");
expect(str_contains(pai_chat('telegram', '1001', '', '7', 'Tugasku?'), 'Kredit PAI kelas belum cukup'),
    'Empty wallet allowed provider request');
expect(pai_wallet($class, pai_period())['used'] === 1340, 'Rejected request charged usage');

for ($i = 0; $i < 31; $i++) {
    fixtureTask($class, $owner, 'Tugas lampau ' . $i, '-2 days');
}
$tasks = pai_data($class, $member, new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))['tasks'];
$titles = array_column($tasks, 'title');
expect(in_array('Tugas lebih dekat', $titles, true) && in_array('Tugas berikutnya', $titles, true),
    'Past deadlines pushed upcoming tasks out of the assistant data');

$taskA = fixtureTask($class, $member, 'TES DL H-7', '2 days');
$taskB = fixtureTask($class, $member, 'Tugas Baru', '3 days');
$progressOf = static fn(int $task): ?string => db_one(
    'SELECT status FROM progres_tugas WHERE id_user = :user AND id_tugas = :task',
    ['user' => $member, 'task' => $task])['status'] ?? null;
$chat = static fn(string $id, string $text): ?string => pai_chat('telegram', '1001', '', $id, $text);
$wa = static fn(string $id, string $text): ?string => pai_chat('whatsapp', '123456@lid', '628123456789', $id, $text);
$proposal = $chat('8', 'okay tolong ubah status tugas tes DL jadi selesai dikerjakan ya, sedangkan tugas baru menjadi sedang dikerjakan');
expect(str_contains($proposal ?? '', 'TES DL H-7') && str_contains($proposal ?? '', 'Tugas Baru')
    && str_contains($proposal ?? '', 'konfirmasi status'), 'Batch progress command failed to resolve both tasks');
expect($progressOf($taskA) === null && $progressOf($taskB) === null, 'Proposal changed progress before confirmation');
expect(str_contains($wa('3', 'konfirmasi status') ?? '', 'Tidak ada perubahan'), 'WhatsApp could confirm a Telegram proposal');
expect(str_contains($chat('9', 'konfirmasi status') ?? '', 'sudah diperbarui')
    && $progressOf($taskA) === 'done' && $progressOf($taskB) === 'doing', 'Confirmed progress did not persist');
expect($chat('9', 'konfirmasi status') === null, 'Duplicate confirmation was processed');
expect(str_contains($chat('10', 'ubah status TASK OUTSIDE CLASS jadi selesai') ?? '', 'tidak ditemukan'),
    'Other-class task was exposed to the action');
$clone = fixtureTask($class, $member, 'Tugas Baru', '4 days');
expect(str_contains($wa('4', 'ubah status Tugas Baru jadi selesai') ?? '', 'beberapa tugas'),
    'Ambiguous task should require selection');
expect(str_contains($wa('5', 'ubah tugas nomor 2 jadi selesai') ?? '', 'konfirmasi status')
    && $progressOf($clone) === null, 'Slot selection failed or mutated before confirmation');
expect(str_contains($wa('6', 'batal status') ?? '', 'dibatalkan') && $progressOf($clone) === null,
    'Cancelled change was saved');
expect(str_contains($chat('11', 'ubah status TES DL H-7 jadi sedang dikerjakan dan Tugas Baru jadi selesai') ?? '', 'beberapa tugas')
    && $progressOf($taskA) === 'done', 'Ambiguous batch partially changed a task');
db_exec('UPDATE tugas SET aktif = false WHERE id_tugas = :id', ['id' => $clone]);
expect(str_contains($chat('12', 'ubah status TES DL H-7 jadi sedang dikerjakan dan Tugas Baru jadi selesai') ?? '', 'konfirmasi'),
    'Two valid targets were not staged');
db_exec('UPDATE tugas SET aktif = false WHERE id_tugas = :id', ['id' => $taskB]);
expect(str_contains($chat('13', 'konfirmasi status') ?? '', 'tidak tersedia') && $progressOf($taskA) === 'done',
    'Unavailable second task did not roll back the first');
$titled = fixtureTask($class, $member, 'Analisis dan Desain', '5 days');
expect(!pai_progress_command('update jadwal kuliah besok?'), 'A schedule query entered the progress write path');
expect(str_contains($wa('7', 'tandai Analisis dan Desain jadi selesai') ?? '', 'konfirmasi status'),
    'Task titles containing dan cannot be resolved');
db_exec("UPDATE putu_bot.pai_sessions
    SET history = jsonb_set(history, ARRAY[(jsonb_array_length(history) - 1)::text, 'pendingProgress', 'expires'], '0'::jsonb)
    WHERE id_user = :user AND channel = 'whatsapp'", ['user' => $member]);
expect(str_contains($wa('8', 'konfirmasi status') ?? '', 'Tidak ada perubahan') && $progressOf($titled) === null,
    'Expired confirmation changed progress');
expect(str_contains($wa('9', 'ubah status TES DL H-7 jadi sedang dikerjakan dan Analisis dan Desain jadi sedang dikerjakan') ?? '', 'konfirmasi'),
    'WhatsApp batch was not staged');
expect(str_contains($wa('10', 'batal status') ?? '', 'dibatalkan'), 'WhatsApp batch was not cancelled');
expect(str_contains($wa('11', 'enggak, update 2 tugasku ini jadi status selesai') ?? '', 'konfirmasi'),
    'A count-matched reference did not stage the two tasks');
expect(str_contains($wa('12', 'konfirmasi status') ?? '', 'sudah diperbarui') && $progressOf($titled) === 'done',
    'WhatsApp confirmation did not persist');
expect(db_one('SELECT status FROM progres_tugas WHERE id_user = :owner AND id_tugas = :task',
    ['owner' => $member, 'task' => $taskA])['status'] === 'done'
    && db_one('SELECT status FROM progres_tugas WHERE id_user = :owner AND id_tugas = :task',
    ['owner' => $owner, 'task' => $taskA]) === null, 'A member changed another user’s progress');

expect(pai_wallet($class, pai_period())['used'] === 1340, 'Progress action consumed AI credits');

$readSession = static fn(string $channel): ?array => db_one(
    'SELECT history, summary FROM putu_bot.pai_sessions WHERE id_kelas = :class AND id_user = :user AND channel = :channel',
    ['class' => $class, 'user' => $member, 'channel' => $channel]);
expect(str_contains($chat('14', 'ubah status TES DL H-7 jadi sedang dikerjakan') ?? '', 'konfirmasi status'),
    'Telegram pending confirmation fixture failed');
expect(str_contains($wa('13', 'ubah status Analisis dan Desain jadi sedang dikerjakan') ?? '', 'konfirmasi status'),
    'WhatsApp pending confirmation fixture failed');
db_exec("UPDATE putu_bot.pai_sessions SET summary = 'Summary to clear' WHERE id_user = :user", ['user' => $member]);
$waBefore = $readSession('whatsapp');
$tgBefore = $readSession('telegram');
$clearMessage = $update;
$clearMessage['message']['message_id'] = 15;
$clearMessage['message']['text'] = '/clear';
$groupClear = $clearMessage;
$groupClear['message']['chat']['type'] = 'group';
telegram_handle_update($groupClear, $send);
expect($readSession('telegram') === $tgBefore, 'Group command cleared a private session');

db_exec("INSERT INTO putu_bot.pai_usage (request_id, id_kelas, id_user, channel, period, monthly_tokens, topup_tokens)
    VALUES ('fixture:clear-inflight', :class, :user, 'telegram', :period, 0, 0)",
    ['class' => $class, 'user' => $member, 'period' => pai_period()]);
telegram_handle_update($clearMessage, $send);
expect(str_contains(end($sent)[1], 'masih memproses') && $readSession('telegram') === $tgBefore,
    'Clear reported completion while an earlier turn could restore the session');
db_exec("DELETE FROM putu_bot.pai_usage WHERE request_id = 'fixture:clear-inflight'");
telegram_handle_update($clearMessage, $send);
expect(str_contains(end($sent)[1], 'sudah dibersihkan') && $readSession('telegram') === null
    && $readSession('whatsapp') === $waBefore, 'Telegram clear did not isolate the channel');
expect(str_contains($chat('16', 'konfirmasi status') ?? '', 'Tidak ada perubahan') && $progressOf($taskA) === 'done',
    'Telegram clear left an active confirmation');
$sentBefore = count($sent);
$tgAfter = $readSession('telegram');
telegram_handle_update($clearMessage, $send);
expect(count($sent) === $sentBefore && $readSession('telegram') === $tgAfter, 'Redelivered clear deleted a new session');

expect(pai_chat('whatsapp', '123456@lid', '628999999999', '14', '/clear') === null
    && $readSession('whatsapp') === $waBefore, 'A mismatched WhatsApp sender cleared the session');
$clearWa = proc_open([PHP_BINARY, __DIR__ . '/../bin/whatsapp-link.php', '628123456789', '123456@lid', '14'],
    [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
expect(is_resource($clearWa), 'WA clear adapter failed to start');
fwrite($pipes[0], "/clear\n");
fclose($pipes[0]);
$clearWaReply = stream_get_contents($pipes[1]);
fclose($pipes[1]);
fclose($pipes[2]);
expect(proc_close($clearWa) === 0 && str_contains($clearWaReply, 'sudah dibersihkan')
    && $readSession('whatsapp') === null && $readSession('telegram') === $tgAfter, 'WA CLI clear did not isolate the channel');
expect(str_contains($wa('15', 'konfirmasi status') ?? '', 'Tidak ada perubahan') && $progressOf($titled) === 'done',
    'WhatsApp clear left an active confirmation');
expect(pai_preferences($member)['preset'] === 'formal' && pai_identity('telegram', '1001', '') !== null
    && pai_identity('whatsapp', '123456@lid', '628123456789') !== null, 'Clear modified preferences or linkage');
expect(pai_wallet($class, pai_period())['used'] === 1340, 'Clear charged AI credits');

echo "PASS: ownership and isolation, lifecycle, demo payments, Telegram and WhatsApp PAI, sessions and token credits.\n";

putenv('PAI_MONTHLY_TOKENS=2000000');
$resetCooldown = static fn() => db_exec("UPDATE putu_bot.pai_usage SET created_at = CURRENT_TIMESTAMP - INTERVAL '2 minutes'");
foreach ([$chat, $wa] as $askIdentity) {
    $resetCooldown();
    $credit = $askIdentity('creator', 'Siapa penciptamu?');
    expect(str_contains($credit, 'Juan ') && str_contains($credit, 'putuAI') && str_contains($credit, 'PUTU dan JuanRouter'),
        'Creator attribution missing');
    $askIdentity('after-creator', '/new');
}
expect(pai_wallet($class, pai_period())['used'] === 1340, 'Local attribution charged tokens');
echo "PASS: public founder credit on Telegram and WhatsApp without provider usage.\n";
$resetCooldown();
putenv('PAI_NATIVE_TOOLS=1');
expect(str_contains($chat('17', 'Apa yang masih perlu kukerjakan?') ?? '', 'Ini tugas yang tersisa.')
    && pai_wallet($class, pai_period())['used'] === 1510, 'Native tool response or debit failed');
putenv('PAI_NATIVE_TOOLS=0');
$personalTask = static fn(int $user, string $name): int => (int) db_one(
    'INSERT INTO tugas_pribadi (id_user, judul) VALUES (:user, :name) RETURNING id_tugas_pribadi',
    compact('user', 'name'))['id_tugas_pribadi'];
$poster = $personalTask($member, 'Poster');
$report = $personalTask($member, 'Laporan');
$personalTask($owner, 'Rahasia');
$personalTask($other, 'Pribadi kelas B');
$personalStatus = static fn(int $id) => db_one('SELECT status FROM tugas_pribadi WHERE id_tugas_pribadi = :id', compact('id'))['status'];
$resetCooldown();
$list = $chat('18', 'list tugas pribadi');
expect(str_contains($list, 'Poster') && str_contains($list, 'Laporan') && str_contains($list, 'Tanpa tenggat')
    && !str_contains($list, 'Rahasia') && !str_contains($list, 'kelas B'), 'Private task list scope');
$preview = $chat('19', 'semua sudah selesai tandai semua sudah selesai');
expect(str_contains($preview, 'Poster') && str_contains($preview, 'Laporan') && $personalStatus($poster) === 'todo', 'Bulk preview');
expect(str_contains($chat('20', 'konfirmasi statis'), 'Belum disimpan') && $personalStatus($report) === 'todo', 'Typo must not confirm');
expect(str_contains($chat('21', 'konfirmasi status'), 'sudah diperbarui') && $personalStatus($poster) === 'done'
    && $personalStatus($report) === 'done' && $progressOf($poster) === null, 'Batch, retry or colliding IDs failed');
expect(str_contains($chat('22', 'uabh status selesai di tugas Posterr menjadi sedang dikerjakan'), 'Poster'), 'Typo not resolved');
expect(str_contains($chat('23', 'konfirmasi status'), 'sudah diperbarui') && $personalStatus($poster) === 'doing', 'Typo target not saved');
expect(str_contains($chat('24', 'tandai tugas pribadi Rahasia selesai'), 'tidak ditemukan'), 'Owner private task accessible');
expect(str_contains($chat('25', 'tandai tugas pribadi Poster selesai'), 'konfirmasi'), 'Personal preview missing');
db_exec("UPDATE tugas_pribadi SET status='todo' WHERE id_tugas_pribadi=:id", ['id' => $poster]);
expect(str_contains($chat('26', 'konfirmasi status'), 'berubah') && $personalStatus($poster) === 'todo', 'Stale preview saved');
$resetCooldown();
$personalTask($member, 'Jurnal');
$chat('27', 'list tugas pribadi');
expect(str_contains($chat('28', 'yang kedua udah selesai'), 'konfirmasi status'), 'Missing ordinal preview');
$chat('29', 'batal');
expect(str_contains($chat('30', 'konfirmasi status'), 'Tidak ada perubahan'), 'Cancellation ignored');
echo "PASS: native tool exchange, private tasks, typo, batch and stale previews.\n";

$batchClass = fixtureTask($class, $owner, 'Proyek Akhir', '1 day');
$preview = $chat('31', 'tandai tugas pribadi Poster selesai dan tugas Proyek Akhir selesai');
expect(str_contains($preview, 'Pribadi') && str_contains($preview, 'Basis Data'), 'Mixed preview missing');
db_exec('UPDATE tugas SET aktif = false WHERE id_tugas = :id', ['id' => $batchClass]);
expect(str_contains($chat('32', 'konfirmasi status'), 'tidak tersedia') && $personalStatus($poster) === 'todo',
    'Partial personal update survived a stale class task');
expect(tugas_set_arsip($member, $class, $done, true), 'Archive fixture failed');
$resetCooldown();
$archive = $chat('33', 'tugas apa yang diarsipkan?');
expect(str_contains($archive, 'Tugas sudah selesai') && !str_contains($archive, 'TES DL H-7'), 'Archive confused with completed tasks');
expect(str_contains($chat('34', 'tandai semua selesai'), 'tidak ditemukan'), 'Archived task entered preview');
echo "PASS: mixed batch rollback and archive visibility.\n";

foreach (['male' => 'Bro,', 'female' => 'Bes,'] as $gender => $prefix) {
    pai_preferences_save($member, $class, 'bestie', '', 'normal', false, true, $gender);
    $preview = pai_progress_action('tandai tugas pribadi Poster selesai', [], $class, $member,
        new DateTimeImmutable(), pai_preferences($member));
    expect(str_starts_with($preview['answer'], $prefix) && $personalStatus($poster) === 'todo',
        'Wrong Bestie preview or premature write');
}
$resetCooldown();
pai_preferences_save($member, $class, 'sweet', '', 'normal', true, true);
expect(str_contains($chat('35', 'list tugas pribadi'), '📚'), 'Enabled emoji missing on local list');
expect(str_contains($chat('36', 'tandai tugas pribadi Poster selesai'), '📝'), 'Missing emoji in preview');
$beforePhoto = pai_wallet($class, pai_period())['used'];
$photo = ['message' => ['message_id' => 37, 'chat' => ['id' => 1001, 'type' => 'private'], 'from' => ['id' => 1001],
    'caption' => 'konfirmasi status', 'photo' => [
        ['file_id' => 'thumb', 'width' => 20, 'height' => 20],
        ['file_id' => 'clear', 'width' => 1200, 'height' => 900],
        ['file_id' => 'large', 'width' => 1500, 'height' => 1200, 'file_size' => PAI_MAX_IMAGE_BYTES + 1],
    ]]];
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
$downloaded = [];
$download = static function ($id) use (&$downloaded, $png) {
    $downloaded[] = $id;
    return $png;
};
$resetCooldown();
telegram_handle_update(array_replace_recursive($photo, ['message' => ['chat' => ['type' => 'group']]]), $send, $download);
telegram_handle_update(array_replace_recursive($photo, ['message' => ['chat' => ['id' => 1002], 'from' => ['id' => 1002]]]), $send, $download);
expect($downloaded === [], 'Group or unlinked photo downloaded');
telegram_handle_update($photo, $send, $download);
telegram_handle_update($photo, $send, $download);
expect($downloaded === ['clear'] && str_contains(end($sent)[1], 'kotak. 🔎') && $personalStatus($poster) === 'todo',
    'Wrong image, repeated download, or image confirmed a change');
$history = $readSession('telegram')['history'];
expect(str_contains($history, '[Foto]') && !str_contains($history, 'iVBOR') && !str_contains($history, 'pendingProgress'),
    'Photo bytes persisted or stale draft retained');
expect(pai_wallet($class, pai_period())['used'] === $beforePhoto + 297, 'Incorrect vision usage');
$resetCooldown();
$noPhoto = pai_chat('telegram', '1001', '', '38', '/clear', fn() => '<svg/>');
expect(str_contains($noPhoto, 'JPG') && $readSession('telegram')['history'] === $history
    && pai_wallet($class, pai_period())['used'] === $beforePhoto + 297, 'Bad media cleared history or charged');
expect(pai_image_url($png . str_repeat('x', PAI_MAX_IMAGE_BYTES)) === null, 'Large file passed');
expect(pai_image_url(substr_replace($png, pack('NN', 6000, 6000), 16, 8)) === null, 'Large dimensions passed');
$resetCooldown();
pai_preferences_save($member, $class, 'formal', '', 'normal', false, true);
$process = proc_open([PHP_BINARY, __DIR__ . '/../bin/whatsapp-link.php', '628123456789', '123456@lid', '39', 'image'],
    [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
fwrite($pipes[0], "\"\"\n");
expect(fgets($pipes[1]) === "READY\n", 'WhatsApp did not authorize media');
// Exercise a payload above the previous 180 kB text-only stdin limit.
fwrite($pipes[0], $png . str_repeat("\xff", 200000));
fclose($pipes[0]);
$waPhoto = stream_get_contents($pipes[1]);
fclose($pipes[1]);
fclose($pipes[2]);
expect(proc_close($process) === 0 && $waPhoto === 'Tampak sebuah kotak.'
    && pai_wallet($class, pai_period())['used'] === $beforePhoto + 594, 'Captionless WA, billing or emoji toggle failed');
$resetCooldown();
$failed = pai_chat('whatsapp', '123456@lid', '628123456789', 'slow-photo', '', fn() => '');
expect(str_contains($failed, 'belum bisa diunduh') && pai_wallet($class, pai_period())['used'] === $beforePhoto + 594,
    'Empty download must explain the failure and release the credit reservation');
$resetCooldown();
putenv('PAI_VISION_ENABLED=0');
expect(str_contains(pai_chat('telegram', '1001', '', '40', '', $download), 'nonaktif') && count($downloaded) === 1, 'Disabled vision downloaded');
expect(!str_contains($chat('41', 'tandai tugas pribadi Poster selesai'), '📝'), 'Emoji remained in disabled preview');
pai_preferences_save($member, $class, 'sweet', '', 'normal', true, true);
expect(str_contains($chat('42', 'konfirmasi status'), '✅') && $personalStatus($poster) === 'done', 'Missing confirmed status or emoji');
echo "PASS: Telegram and WhatsApp images, captions, identity, deduplication, usage, session privacy and emoji preferences.\n";

require __DIR__ . '/pai-drafts.php';
