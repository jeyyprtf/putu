<?php
// Nilai dialog dikirim oleh halaman admin yang memuat komponen ini.
$judulHapus = $judulHapus ?? null;
$detailHapus = $detailHapus ?? null;
$formUrl = $formUrl ?? null;
$listUrl = $listUrl ?? null;
$error = $error ?? '';

if ($judulHapus === null || $detailHapus === null || $formUrl === null || $listUrl === null) {
    throw new LogicException('Data dialog hapus belum lengkap.');
}
?>
<div data-dialog-fragment>
    <h2 id="putu-dialog-title" tabindex="-1" class="mb-3 text-2xl font-semibold tracking-tight"><?= e($judulHapus) ?></h2>
    <p class="text-sm text-[#44403C] dark:text-stone-300"><?= e($detailHapus) ?></p>
    <?php if ($error !== ''): ?>
        <p role="alert" class="mt-3 text-sm text-[#B91C1C] dark:text-red-300"><?= e(tr($error)) ?></p>
    <?php endif; ?>
    <form method="post" action="<?= e($formUrl) ?>" data-dialog-post>
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="hapus">
        <p role="alert" class="mt-3 text-sm text-[#B91C1C] dark:text-red-300" data-dialog-network-error hidden><?= e(tr('Pengiriman gagal. Periksa daftar sebelum mencoba lagi.')) ?></p>
        <div class="mt-4 grid grid-cols-2 gap-2">
            <a href="<?= e($listUrl) ?>" class="button button-secondary" data-dialog-cancel><?= e(tr('Batal')) ?></a>
            <button type="submit" class="button button-danger border-[#FCA5A5] dark:border-red-400/50 bg-[#FEE2E2] dark:bg-red-400/15 text-[#991B1B] dark:text-red-200 hover:bg-[#FECACA] dark:hover:bg-red-400/25"><?= e(tr('Hapus')) ?></button>
        </div>
    </form>
</div>
