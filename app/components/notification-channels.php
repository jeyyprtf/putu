<div id="whatsapp" class="scroll-mt-24 mt-5 border-t border-stone-800 pt-5 space-y-3">
    <h3 class="text-sm font-semibold">WhatsApp</h3>
    <?php if (!$user['plus_active']): ?>
        <p class="text-sm text-stone-400"><?= e(tr('Tersedia dengan')) ?> <a class="underline" href="<?= e(settings_url('paket')) ?>">putu. Plus</a>.</p>
    <?php endif; ?>
    <?php if (!empty($telegram['wa_chat'])): ?>
        <?php if ($user['plus_active']): ?>
            <p class="text-sm text-stone-400"><?= ($gateway['sender'] ?? '') === $telegram['wa_sender'] ? tr('Terhubung') : tr('Pengirim sedang tidak tersedia') ?></p>
        <?php endif; ?>
        <form action="<?= e(url('pengaturan')) ?>" method="POST" class="flex flex-wrap gap-2">
            <?= csrf_field() ?>
            <?php if ($user['plus_active'] && ($gateway['sender'] ?? '') === $telegram['wa_sender']): ?>
                <button name="aksi" value="whatsapp_test" class="button button-secondary"><?= e(tr('Tes WhatsApp')) ?></button>
            <?php endif; ?>
            <button name="aksi" value="whatsapp_disconnect" class="button button-secondary"><?= e(tr('Putuskan WhatsApp')) ?></button>
        </form>
    <?php elseif ($user['plus_active'] && !empty($gateway['sender'])): ?>
        <?php if ($whatsappConnectUrl !== null): ?>
            <?php if (stripos($_SERVER['HTTP_USER_AGENT'] ?? '', 'Android') !== false): ?>
                <a class="button" href="<?= e(notification_whatsapp_intent($gateway['sender'], $whatsappConnectUrl)) ?>" rel="noreferrer"><?= e(tr('Buka WhatsApp')) ?></a>
                <a class="button button-secondary" href="<?= e($whatsappConnectUrl) ?>" rel="noreferrer"><?= e(tr('Buka tautan WhatsApp')) ?></a>
            <?php else: ?>
                <a class="button" href="<?= e($whatsappConnectUrl) ?>" target="_blank" rel="noopener noreferrer"><?= e(tr('Buka WhatsApp')) ?></a>
            <?php endif; ?>
        <?php else: ?>
            <form action="<?= e(settings_url('notifikasi')) ?>#whatsapp" method="POST">
                <?= csrf_field() ?>
                <button name="aksi" value="whatsapp_connect" class="button button-secondary"><?= e(tr('Hubungkan WhatsApp')) ?></button>
            </form>
        <?php endif; ?>
        <p class="text-xs text-stone-400"><?= e(tr('Kirim pesan yang sudah terisi di WhatsApp, lalu muat ulang Pengaturan.')) ?></p>
    <?php elseif ($user['plus_active']): ?>
        <p class="text-sm text-stone-400"><?= e(tr('Nomor pengirim PUTU belum terhubung.')) ?></p>
    <?php endif; ?>
</div>
<div class="mt-5 border-t border-stone-800 pt-5 space-y-3">
    <h3 class="text-sm font-semibold">Browser</h3>
    <?php if (!empty($telegram['web_subscription'])): ?>
        <p class="text-sm text-stone-400"><?= ($telegram['web_session'] ?? null) === ($_SESSION['notification_web'] ?? null) ? tr('Aktif di browser ini') : tr('Aktif di browser lain') ?></p>
        <form action="<?= e(url('pengaturan')) ?>" method="POST" class="flex flex-wrap gap-2">
            <?= csrf_field() ?>
            <?php if ($user['class_active']): ?>
                <button name="aksi" value="web_test" class="button button-secondary"><?= e(tr('Tes browser')) ?></button>
            <?php endif; ?>
            <button name="aksi" value="web_disconnect" class="button button-secondary"><?= e(tr('Nonaktifkan browser')) ?></button>
        </form>
    <?php endif; ?>
    <?php if ($user['class_active'] && !empty($gateway['publicKey']) && (empty($telegram['web_subscription']) || ($telegram['web_session'] ?? null) !== ($_SESSION['notification_web'] ?? null))): ?>
        <form id="web-push-form" action="<?= e(url('pengaturan')) ?>" method="POST" data-key="<?= e($gateway['publicKey']) ?>" data-worker="<?= e(asset('notification-sw.js')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="web_connect">
            <input type="hidden" name="subscription">
            <button type="button" class="button button-secondary" disabled><?= e(tr('Aktifkan di browser ini')) ?></button>
            <p class="mt-2 text-xs text-stone-400" role="status"><?= e(tr('Satu browser aktif per akun. Mengaktifkan browser ini menggantikan browser sebelumnya.')) ?></p>
        </form>
        <script defer src="<?= e(asset('public/assets/js/web-push.js')) ?>"></script>
    <?php elseif ($user['class_active'] && empty($gateway['publicKey'])): ?>
        <p class="text-sm text-stone-400"><?= e(tr('Layanan Web Push belum siap.')) ?></p>
    <?php endif; ?>
</div>
