<?php

const PAI_PRESETS = [
    'default' => 'Default · Ramah dan langsung',
    'formal' => 'Profesional · Baku dan terstruktur',
    'semangat' => 'Semangat · Ekspresif dan suportif',
    'gen_z' => 'Gen Z · Santai dan ringan',
    'bestie' => 'Bestie · Sahabat dekat yang blak-blakan',
    'sweet' => 'Sweet · Penuh kasih dan siap mendengarkan',
];

function pai_preferences(int $userId): array
{
    return db_one('SELECT preset, nickname, answer_length, emoji_enabled, reminder_style
        FROM putu_bot.pai_preferences WHERE id_user = :user', ['user' => $userId])
        ?? ['preset' => 'default', 'nickname' => '', 'answer_length' => 'normal',
            'emoji_enabled' => true, 'reminder_style' => true];
}

function pai_preferences_save(int $userId, int $classId, string $preset, string $nickname,
    string $answerLength, bool $emoji, bool $reminderStyle): void
{
    $nickname = trim($nickname);
    if (!isset(PAI_PRESETS[$preset]) || !in_array($answerLength, ['singkat', 'normal', 'detail'], true)) {
        throw new DomainException('Pilih gaya dan panjang jawaban yang tersedia.');
    }
    if ($nickname !== '' && !preg_match("/^[\p{L}\p{M}\p{N}][\p{L}\p{M}\p{N} '’-]{0,23}$/uD", $nickname)) {
        throw new DomainException('Sapaan maksimal 24 karakter. Gunakan huruf, angka, spasi, apostrof, atau tanda hubung.');
    }

    $updated = db_exec("INSERT INTO putu_bot.pai_preferences (id_user, preset, nickname, answer_length, emoji_enabled, reminder_style)
        SELECT u.id_user, :preset, :nickname, :length, CAST(:emoji AS boolean), CAST(:reminder AS boolean)
        FROM users u JOIN kelas k USING (id_kelas)
        WHERE u.id_user = :user AND k.id_kelas = :class AND k.closed_at IS NULL AND k.plus_until > CURRENT_TIMESTAMP
        ON CONFLICT (id_user) DO UPDATE SET preset = EXCLUDED.preset, nickname = EXCLUDED.nickname,
            answer_length = EXCLUDED.answer_length, emoji_enabled = EXCLUDED.emoji_enabled, reminder_style = EXCLUDED.reminder_style",
        ['user' => $userId, 'class' => $classId, 'preset' => $preset, 'nickname' => $nickname, 'length' => $answerLength,
            'emoji' => $emoji ? 'true' : 'false', 'reminder' => $reminderStyle ? 'true' : 'false']);
    if ($updated !== 1) throw new DomainException('Pengaturan PAI tersedia saat putu. Plus aktif.');
}
