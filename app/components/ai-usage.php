<?php if ($paiWallet !== null): ?>
    <div class="mt-5 border-t border-stone-200 pt-4 dark:border-stone-800">
        <h3 class="text-sm font-semibold"><?= e(tr('Kredit PAI sekelas')) ?></h3>
        <?php require_once __DIR__ . '/credit-meter.php'; credit_meter($paiWallet['monthly'], pai_monthly_limit(), showUsage: true); ?>
        <dl class="mt-2 grid grid-cols-2 gap-3 text-sm lg:grid-cols-4">
            <div><dt><?= e(tr('Kuota bulanan')) ?></dt><dd><?= e(pai_credits(pai_monthly_limit())) ?></dd></div>
            <div><dt><?= e(tr('Sisa bulanan')) ?></dt><dd class="font-semibold"><?= e(pai_credits($paiWallet['monthly'])) ?></dd></div>
            <div><dt><?= e(tr('Sisa top-up')) ?></dt><dd class="font-semibold"><?= e(pai_credits(max(0, $paiWallet['topup']))) ?></dd></div>
            <div><dt><?= e(tr('Terpakai bulan ini')) ?></dt><dd class="font-semibold"><?= e(pai_credits($paiWallet['used'])) ?></dd></div>
        </dl>
        <p class="mt-2 text-xs text-stone-600 dark:text-stone-400"><?= e(tr('1 kredit = 1.000 token. Kredit bulanan diperbarui setiap tanggal 1 WIB.')) ?></p>
        <?php if (($_GET['paket'] ?? '') === 'topup' && $isOwner): ?>
            <p class="mt-2 text-sm text-green-700 dark:text-lime-300" role="status"><?= e(tr('Kredit demo berhasil ditambahkan.')) ?></p>
        <?php endif; ?>
        <?php if ($isOwner && $demoBilling): ?>
            <form method="post" action="<?= e(url('pengaturan')) ?>" class="mt-3 flex flex-wrap items-center gap-2">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="pai_topup">
                <input type="hidden" name="nonce" value="<?= e(bin2hex(random_bytes(16))) ?>">
                <label for="pai-credits" class="text-sm"><?= e(tr('Tambah kredit')) ?></label>
                <select id="pai-credits" name="credits" class="min-h-11 rounded-xl border border-stone-200 bg-white px-3 text-sm dark:border-stone-700 dark:bg-stone-950">
                    <?php foreach (PAI_TOPUP_AMOUNTS as $credits): ?><option value="<?= $credits ?>"><?= e(pai_credits($credits * 1000)) ?> <?= e(tr('kredit')) ?></option><?php endforeach; ?>
                </select>
                <button class="<?= e($settingSecondary) ?>"><?= e(tr('Top-up demo')) ?></button>
            </form>
        <?php endif; ?>
    </div>
<?php else: ?><p><?= e(tr('Kredit AI tersedia dengan putu. Plus.')) ?></p><?php endif; ?>
