<section id="paket" aria-labelledby="paket-title" class="<?= e($settingPanel) ?> mt-5 scroll-mt-24 p-5 sm:p-6">
    <h2 id="paket-title" class="text-base font-semibold">Paket kelas</h2>
    <p class="mt-2 text-sm">
        <?= e(match ($user['package_status']) {
            'plus' => 'putu. Plus aktif', 'trial' => 'Trial aktif',
            'grace' => 'Masa tenggat 7 hari', 'read_only' => 'Kelas hanya bisa dibaca',
            default => 'Masa simpan kelas berakhir',
        }) ?>
        · <?= e(date_id($packageUntil->format('Y-m-d'), true) . ', ' . $packageUntil->format('H:i') . ' WIB') ?>
    </p>
    <?php if ($user['package_status'] === 'pending_deletion'): ?>
        <p class="mt-2 text-sm">Data kelas tetap tersimpan selama demo. Aktifkan Plus untuk membuka akses perubahan.</p>
    <?php endif; ?>
    <?php if ($packageError !== ''): ?><p class="mt-2 text-sm text-red-600" role="alert"><?= e($packageError) ?></p><?php endif; ?>
    <?php if (($_GET['paket'] ?? '') === 'aktif' && $user['plus_active']): ?>
        <p class="mt-2 text-sm text-green-700 dark:text-lime-300" role="status">Plus aktif untuk seluruh kelas.</p>
    <?php endif; ?>
    <button class="<?= e($settingSecondary) ?> mt-4" type="button" id="plus-open">
        <?= $user['plus_active'] ? 'Perpanjang putu. Plus' : 'Get putu. Plus' ?>
    </button>
    <?php if ($isOwner): ?>
        <form method="post" action="<?= e(url('pengaturan')) ?>" class="mt-4 flex flex-wrap items-center gap-3 text-sm">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="plus_contact">
            <label class="flex items-center gap-2">
                <input type="checkbox" name="visible" value="1" <?= $user['owner_contact_public'] ? 'checked' : '' ?>>
                Tampilkan email saya ke anggota untuk urusan Plus
            </label>
            <button class="<?= e($settingSecondary) ?>" type="submit">Simpan</button>
        </form>
    <?php endif; ?>

    <?php if ($paymentHistory): ?>
        <details class="mt-4 text-sm">
            <summary class="cursor-pointer">Riwayat aktivasi Plus</summary>
            <ul class="mt-2 space-y-2">
                <?php foreach ($paymentHistory as $payment): ?>
                    <li><?= e($payment['confirmed']) ?> WIB · <?= (int) $payment['months'] ?> bulan ·
                        <?= e(paket_rupiah((int) $payment['amount'])) ?><?= $payment['payment_method'] === 'demo' ? ' (demo)' : '' ?></li>
                <?php endforeach; ?>
            </ul>
        </details>
    <?php endif; ?>
    <?php if ($paiWallet !== null): ?>
        <div class="mt-5 border-t border-stone-200 pt-4 dark:border-stone-800">
            <h3 class="text-sm font-semibold">Kredit PAI sekelas</h3>
            <dl class="mt-2 grid grid-cols-2 gap-3 text-sm sm:grid-cols-3">
                <div><dt>Sisa bulanan</dt><dd class="font-semibold"><?= e(pai_credits($paiWallet['monthly'])) ?></dd></div>
                <div><dt>Sisa top-up</dt><dd class="font-semibold"><?= e(pai_credits(max(0, $paiWallet['topup']))) ?></dd></div>
                <div><dt>Terpakai bulan ini</dt><dd class="font-semibold"><?= e(pai_credits($paiWallet['used'])) ?></dd></div>
            </dl>
            <p class="mt-2 text-xs text-stone-600 dark:text-stone-400">1 kredit = 1.000 token. Kredit bulanan diperbarui setiap tanggal 1 WIB.</p>
            <?php if (($_GET['paket'] ?? '') === 'topup' && $isOwner): ?>
                <p class="mt-2 text-sm text-green-700 dark:text-lime-300" role="status">Kredit demo berhasil ditambahkan.</p>
            <?php endif; ?>
            <?php if ($isOwner && $demoBilling): ?>
                <form method="post" action="<?= e(url('pengaturan')) ?>" class="mt-3 flex flex-wrap items-center gap-2">
                    <?= csrf_field() ?>
                    <input type="hidden" name="aksi" value="pai_topup">
                    <input type="hidden" name="nonce" value="<?= e(bin2hex(random_bytes(16))) ?>">
                    <label for="pai-credits" class="text-sm">Tambah kredit</label>
                    <select id="pai-credits" name="credits" class="min-h-11 rounded-xl border border-stone-200 bg-white px-3 text-sm dark:border-stone-700 dark:bg-stone-950">
                        <?php foreach (PAI_TOPUP_AMOUNTS as $credits): ?><option value="<?= $credits ?>"><?= e(pai_credits($credits * 1000)) ?> kredit</option><?php endforeach; ?>
                    </select>
                    <button class="<?= e($settingSecondary) ?>">Top-up demo</button>
                </form>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <dialog id="plus-dialog" aria-labelledby="plus-title"
        class="fixed inset-0 m-auto max-h-[85dvh] w-[calc(100%-2rem)] max-w-lg overflow-y-auto rounded-3xl border border-stone-200 bg-white p-5 text-stone-900 backdrop:bg-black/50 sm:p-6 dark:border-stone-800 dark:bg-stone-900 dark:text-stone-100">
        <div class="flex items-start justify-between gap-3">
            <h3 id="plus-title" class="text-xl font-semibold tracking-tight">putu. Plus</h3>
            <form method="dialog"><button class="<?= e($settingSecondary) ?>">Tutup</button></form>
        </div>
        <p class="mt-2 text-sm leading-6 text-stone-600 dark:text-stone-400">Satu paket untuk seluruh anggota. Pengingat Telegram dan WhatsApp serta akses PAI.</p>
        <div id="plus-options" class="mt-4 grid gap-3 sm:grid-cols-2">
            <?php foreach (PUTU_PLUS_PRICES as $months => $amount): ?>
                <div class="rounded-2xl border p-4 <?= $months === 6
                    ? 'border-lime-700/40 bg-lime-50 dark:border-lime-300/40 dark:bg-lime-300/10'
                    : 'border-stone-200 dark:border-stone-700' ?>">
                    <p class="text-sm"><?= $months === 1 ? 'Bulanan' : 'Semester · Hemat 13%' ?></p>
                    <p class="mt-1 text-xl font-semibold tracking-tight"><?= e(paket_rupiah(intdiv($amount, $months))) ?> <span class="text-xs font-normal">/ bulan</span></p>
                    <?php if ($isOwner && $demoBilling): ?>
                        <button type="button" class="<?= e($settingSecondary) ?> mt-3 w-full"
                            data-months="<?= $months ?>" data-amount="<?= e(paket_rupiah($amount)) ?>"
                            aria-label="<?= $months === 1 ? 'Pilih paket bulanan' : 'Pilih paket semester' ?>">Pilih paket</button>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if ($isOwner && $demoBilling): ?>
            <form method="post" action="<?= e(url('pengaturan')) ?>" id="plus-confirm" hidden class="mt-4 space-y-3">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="plus_demo">
                <input type="hidden" name="nonce" value="<?= e(bin2hex(random_bytes(16))) ?>">
                <input type="hidden" name="months" value="">
                <p id="plus-total" tabindex="-1" class="font-semibold"></p>
                <p class="text-sm">Konfirmasi mengaktifkan Plus untuk seluruh kelas. Tidak ada pembayaran sungguhan.</p>
                <div class="flex flex-wrap gap-2">
                    <button type="button" id="plus-back" class="<?= e($settingSecondary) ?>">Kembali</button>
                    <button type="submit" class="<?= e($settingButton) ?>">Konfirmasi demo</button>
                </div>
            </form>
        <?php elseif (!$isOwner): ?>
            <p class="mt-4 text-sm">
                Paket dikelola oleh <?= e($user['owner_name'] ?? 'pemilik kelas') ?>.
                <?php if (!empty($user['owner_email'])): ?>
                    <a class="underline" href="<?= e('mailto:' . $user['owner_email']) ?>">Hubungi pemilik</a>
                <?php endif; ?>
            </p>
        <?php else: ?>
            <p class="mt-4 text-sm">Pembelian demo sedang nonaktif.</p>
        <?php endif; ?>
    </dialog>
</section>
<script defer src="<?= e(asset('public/assets/js/putu-plus.js')) ?>"></script>
