<details id="detail-paket" class="<?= e($settingPanel) ?> mt-5 scroll-mt-24 p-5 sm:p-6" <?= $packageError !== '' || isset($_GET['paket']) ? 'open' : '' ?>>
    <summary class="cursor-pointer text-sm font-semibold">Detail paket kelas</summary>
    <?php if (($_GET['paket'] ?? '') === 'kontak' && $isOwner): ?>
        <p class="mt-2 text-sm text-green-700 dark:text-lime-300" role="status">Pengaturan kontak tersimpan.</p>
    <?php endif; ?>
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

    <?php if ($sandboxCheckout): ?>
        <section id="midtrans-history" class="mt-4 text-sm"
            data-finish="<?= e(url('pengaturan', ['paket' => 'midtrans']) . '#detail-paket') ?>"
            data-success="<?= e(url('pengaturan', ['paket' => 'aktif']) . '#paket') ?>"
            data-restart-months="<?= ($_GET['paket'] ?? '') === 'ganti-metode' && in_array($_GET['periode'] ?? '', ['1', '6'], true) ? e($_GET['periode']) : '' ?>"
            data-return-order="<?= ($_GET['paket'] ?? '') === 'midtrans' && is_string($_GET['putu_order'] ?? null) ? e($_GET['putu_order']) : '' ?>">
            <form id="midtrans-status-form" method="post" action="<?= e(url('pengaturan')) ?>" hidden>
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="midtrans_status">
            </form>
            <h3 class="font-semibold">Transaksi Midtrans Sandbox</h3>
            <p class="mt-1">Simulasi pembayaran · <?= $user['plus_active'] ? 'Plus aktif sampai ' . e($packageUntil->format('d/m/Y H:i') . ' WIB') : 'Plus belum aktif' ?>.</p>
            <p id="midtrans-message" role="status" tabindex="-1" class="mt-2"></p>
            <?php if (in_array($_GET['paket'] ?? '', ['batal', 'ganti-metode'], true)): ?>
                <p class="mt-2 text-sm">Cek riwayat transaksi sebelum memulai pembayaran baru.</p>
            <?php endif; ?>
            <div id="midtrans-current-actions" class="mt-2 flex flex-wrap gap-2" hidden>
                <button type="button" id="midtrans-current-check" class="<?= e($settingSecondary) ?>">Cek status pembayaran</button>
                <button type="button" class="<?= e($settingSecondary) ?>" data-switch-order="">Ganti metode</button>
                <button type="button" class="<?= e($settingSecondary) ?>" data-cancel-order="">Batalkan transaksi</button>
            </div>
            <?php if (!$paymentOrders): ?><p class="mt-2">Belum ada transaksi.</p><?php endif; ?>
            <ul class="space-y-3">
                <?php foreach ($paymentOrders as $order): ?>
                    <li class="mt-2 rounded-xl border border-stone-300 p-3 dark:border-stone-700">
                        <p class="font-semibold"><?= e(paket_rupiah((int) $order['amount'])) ?> · <?= (int) $order['months'] ?> bulan</p>
                        <p><?= e(payment_label($order['status'])) ?><?= $order['provider_method'] ? ' · ' . e(str_replace('_', ' ', $order['provider_method'])) : '' ?></p>
                        <p class="break-all text-xs"><?= e($order['order_id']) ?> · <?= e($order['created']) ?> WIB</p>
                        <?php if (in_array($order['status'], ['creating', 'pending'], true)): ?>
                            <?php $deadline = payment_deadline($order); ?>
                            <p data-deadline-order="<?= e($order['order_id']) ?>" class="mt-1 text-xs">
                                <?php if ($deadline !== null): ?>
                                    <?= $order['provider_id'] === null ? 'Pilih metode sebelum' : 'Bayar sebelum' ?>
                                    <?= e($deadline->format('d/m/Y H:i') . ' WIB') ?>
                                <?php else: ?>
                                    Lihat batas waktu di Snap.
                                <?php endif; ?>
                            </p>
                            <div class="mt-2 flex flex-wrap gap-2">
                                <?php if ($order['status'] === 'pending'): ?>
                                    <button type="button" class="<?= e($settingSecondary) ?>" data-pay-order="<?= e($order['order_id']) ?>">Lanjutkan pembayaran</button>
                                    <button type="button" class="<?= e($settingSecondary) ?>" data-switch-order="<?= e($order['order_id']) ?>">Ganti metode</button>
                                    <button type="button" class="<?= e($settingSecondary) ?>" data-cancel-order="<?= e($order['order_id']) ?>">Batalkan transaksi</button>
                                <?php endif; ?>
                                <button type="button" class="<?= e($settingSecondary) ?>" data-check-order="<?= e($order['order_id']) ?>">Cek status</button>
                            </div>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <?php if ($paymentHistory): ?>
        <details class="mt-4 text-sm">
            <summary class="cursor-pointer">Riwayat aktivasi Plus</summary>
            <ul class="mt-2 space-y-2">
                <?php foreach ($paymentHistory as $payment): ?>
                    <li><?= e($payment['confirmed']) ?> WIB · <?= (int) $payment['months'] ?> bulan ·
                        <?= e(paket_rupiah((int) $payment['amount'])) ?><?= match ($payment['payment_method']) { 'demo' => ' (demo)', 'midtrans_sandbox' => ' (Midtrans Sandbox)', default => '' } ?></li>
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

</details>

<?php if ($renewalAvailable): ?>
<dialog id="plus-dialog" aria-labelledby="plus-title"
    class="overflow-y-auto rounded-t-3xl border border-stone-300 bg-white p-5 text-stone-900 shadow-2xl sm:rounded-3xl sm:p-8 dark:border-stone-700 dark:bg-[#1c1c18] dark:text-stone-100">
    <div aria-hidden="true" class="absolute top-2 left-1/2 h-1 w-10 -translate-x-1/2 rounded-full bg-stone-400/50 sm:hidden"></div>
    <form method="dialog" class="absolute right-4 top-4">
        <button aria-label="Tutup" class="grid size-11 place-items-center rounded-full bg-stone-100 text-2xl hover:bg-stone-200 dark:bg-stone-800 dark:hover:bg-stone-700">×</button>
    </form>
    <h2 id="plus-title" class="pr-12 text-3xl font-bold tracking-tight" tabindex="-1">putu<span class="text-lime-700 dark:text-lime-300">.</span> Plus</h2>
    <p class="mt-1 text-sm text-stone-600 dark:text-stone-400">Satu paket untuk seluruh anggota kelas.</p>
    <div class="mt-5 grid gap-6 sm:grid-cols-[1.35fr_1fr]">
        <div>
            <div class="grid grid-cols-2 gap-3">
                <?php foreach ([
                    ['sparkles', 'Putu AI', 'Personalized AI Assistant'],
                    ['coins', pai_credits(pai_monthly_limit()) . ' AI Credits', 'per bulan'],
                    ['whatsapp', 'WhatsApp', 'Pengingat tugas & kelas'],
                    ['telegram', 'Telegram', 'Pengingat tugas & kelas'],
                ] as [$symbol, $benefit, $description]): ?>
                    <div class="min-w-0 rounded-2xl border border-lime-800/15 bg-lime-50 p-3 text-sm dark:border-lime-300/15 dark:bg-[#252820]">
                        <?= icon($symbol, 'mb-1 size-5 stroke-[2.2] ' . match ($symbol) {
                            'whatsapp' => 'text-[#25D366]',
                            'telegram' => 'text-[#38AAE3]',
                            default => 'text-lime-700 dark:text-[#BCE783]',
                        }) ?>
                        <p class="font-semibold"><?= e($benefit) ?></p>
                        <p class="mt-1 text-xs text-stone-600 dark:text-stone-400"><?= e($description) ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
            <h3 class="mt-4 text-sm font-semibold">Termasuk semua fitur dasar</h3>
            <ul class="mt-2 grid grid-cols-2 gap-2 text-xs text-stone-600 dark:text-stone-300">
                <?php foreach (['users' => 'Anggota kelas', 'list-checks' => 'Tugas & progres', 'calendar' => 'Jadwal kuliah', 'megaphone' => 'Pengumuman', 'bell' => 'Notifikasi browser'] as $symbol => $feature): ?>
                    <li class="flex items-start gap-1.5"><?= icon($symbol, 'size-4 shrink-0 stroke-[2.3]') ?><?= e($feature) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <div>
        <div id="plus-options">
            <fieldset class="space-y-3">
                <legend class="mb-2 text-base font-semibold">Harga per kelas</legend>
                <?php foreach (PUTU_PLUS_PRICES as $months => $amount): ?>
                    <label class="relative block rounded-2xl border border-stone-300 bg-stone-50 p-3.5 has-checked:border-lime-700 has-checked:bg-lime-50 has-focus-visible:outline-2 has-focus-visible:outline-offset-2 dark:border-stone-700 dark:bg-stone-800/60 dark:has-checked:border-lime-400 dark:has-checked:bg-lime-300/10">
                        <input name="plus-period" class="sr-only" type="radio" value="<?= (int) $months ?>"
                            data-amount="<?= e(paket_rupiah($amount)) ?>" <?= $months === 6 ? 'checked' : '' ?>>
                        <span class="flex justify-between gap-2 text-xs font-semibold">
                            <?= $months === 1 ? 'Bulanan' : 'Semester' ?>
                            <?php if ($months === 6): ?><span class="text-lime-800 dark:text-lime-300">Hemat 13%</span><?php endif; ?>
                        </span>
                        <span class="mt-1 block text-xl font-bold"><?= e(paket_rupiah(intdiv($amount, $months))) ?> <span class="text-xs font-normal">/ bulan</span></span>
                        <span class="mt-1 block text-xs text-stone-600 dark:text-stone-400"><?= $months === 1 ? 'Dibayar setiap bulan.' : e(paket_rupiah($amount)) . ' dibayar untuk 6 bulan.' ?></span>
                    </label>
                <?php endforeach; ?>
            </fieldset>
            <?php if ($canBuyPlus): ?>
                <button type="button" id="plus-continue" class="mt-3 min-h-11 w-full rounded-full bg-[#84CC00] px-4 text-sm font-bold text-stone-950 hover:bg-lime-400">
                    <?= e($plusAction) ?>
                </button>
            <?php endif; ?>
        </div>
        <?php if ($canBuyPlus): ?>
            <form method="post" action="<?= e(url('pengaturan')) ?>" id="plus-confirm" hidden class="mt-4 space-y-3">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="<?= $sandboxCheckout ? 'midtrans_start' : 'plus_demo' ?>">
                <input type="hidden" name="nonce" value="<?= e(bin2hex(random_bytes(16))) ?>">
                <input type="hidden" name="months" value="">
                <p id="plus-total" tabindex="-1" class="font-semibold"></p>
                <p class="text-sm"><?= $sandboxCheckout ? 'Midtrans Sandbox · Pembayaran simulasi untuk seluruh kelas.' : 'Konfirmasi mengaktifkan Plus untuk seluruh kelas. Tidak ada pembayaran sungguhan.' ?></p>
                <p id="plus-checkout-message" role="status" class="text-sm" hidden></p>
                <div class="flex flex-wrap gap-2">
                    <button type="button" id="plus-back" class="<?= e($settingSecondary) ?>">Kembali</button>
                    <button type="submit" class="<?= e($settingButton) ?>"><?= $sandboxCheckout ? 'Bayar sekarang' : 'Konfirmasi demo' ?></button>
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
            <p class="mt-4 text-sm">Pembayaran Plus sedang tidak tersedia.</p>
        <?php endif; ?>
        </div>
    </div>
</dialog>
<?php endif; ?>
<?php if ($sandboxCheckout): ?>
<script defer src="https://app.sandbox.midtrans.com/snap/snap.js" data-client-key="<?= e(env('MIDTRANS_SANDBOX_CLIENT_KEY')) ?>"></script>
<?php endif; ?>
<script defer src="<?= e($versionedAsset('public/assets/js/putu-plus.js')) ?>"></script>
