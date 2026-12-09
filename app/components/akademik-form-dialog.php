<div data-dialog-fragment>
    <h2 id="putu-dialog-title" tabindex="-1" class="mb-4 text-2xl font-semibold tracking-tight"><?= e($judul) ?></h2>
    <form method="post" action="<?= e($formUrl) ?>" data-dialog-post>
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="<?= e($mode) ?>">
        <?php if ($error !== ''): ?>
            <p role="alert" class="mb-3 text-sm text-[#B91C1C] dark:text-red-300"><?= e(tr($error)) ?></p>
        <?php endif; ?>
        <p role="alert" class="mb-3 text-sm text-[#B91C1C] dark:text-red-300" data-dialog-network-error hidden><?= e(tr('Pengiriman gagal. Periksa daftar sebelum mencoba lagi.')) ?></p>
        <div class="grid gap-3">
            <?php require $components . '/form-' . $tab . '.php'; ?>
        </div>
        <div class="mt-4 grid grid-cols-2 gap-2">
            <a href="<?= e($listUrl) ?>" class="button button-secondary" data-dialog-cancel><?= e(tr('Batal')) ?></a>
            <button type="submit" class="button"><?= e(tr('Simpan')) ?> <?= e(tr($label)) ?></button>
        </div>
    </form>
</div>
