<?php
$plusBanner = static function (bool $dialog): void { ?>
    <div class="relative isolate mb-5 overflow-hidden rounded-[1.35rem] bg-stone-950 px-5 py-6 text-white sm:px-6">
        <svg aria-hidden="true" viewBox="0 0 240 180" class="pointer-events-none absolute -right-8 top-1/2 -z-10 h-40 sm:h-52 -translate-y-1/2 sm:right-0" fill="none">
            <defs>
                <radialGradient id="glow-<?= (int) $dialog ?>">
                    <stop stop-color="#bef264" stop-opacity=".5"/><stop offset="1" stop-color="#84cc16" stop-opacity="0"/>
                </radialGradient>
            </defs>
            <circle cx="136" cy="90" r="110" fill="url(#glow-<?= (int) $dialog ?>)"/>
            <?php for ($i = 0; $i < 12; $i++): ?>
                <ellipse cx="140" cy="90" rx="84" ry="32" transform="rotate(<?= -52 + 5 * $i ?> 140 90)" stroke="#d9f99d" stroke-opacity=".38" stroke-width=".7"/>
            <?php endfor; ?>
            <path fill="#ecfccb" d="M140 57Q143 87 173 90Q143 93 140 123Q137 93 107 90Q137 87 140 57"/>
        </svg>
        <?php if ($dialog): ?>
            <form method="dialog" class="absolute right-2 top-2"><button aria-label="Tutup" class="grid size-11 place-items-center rounded-full bg-black/60 text-xl hover:bg-stone-800">×</button></form>
        <?php endif; ?>
        <p class="mb-2 text-[10px] font-semibold uppercase tracking-[.2em] text-lime-200">Paket kelas</p>
        <h<?= $dialog ? '3' : '2' ?> id="<?= $dialog ? 'plus-title' : 'paket-title' ?>" class="text-3xl font-bold tracking-tight">putu. <span class="font-medium italic text-lime-300">Plus</span></h<?= $dialog ? '3' : '2' ?>>
        <p class="mt-2 max-w-[62%] text-sm leading-5 text-stone-200">Satu paket untuk seisi kelas.</p>
    </div>
<?php }; ?>
<section id="paket" aria-labelledby="paket-title" class="<?= e($settingPanel) ?> mt-5 scroll-mt-24 p-5 sm:p-6">
    <?php $plusBanner(false); ?>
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
    <button class="inline-flex min-h-11 items-center justify-center rounded-full bg-lime-300 px-6 text-sm font-semibold text-stone-950 hover:bg-lime-200 mt-4" type="button" id="plus-open">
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
        class="fixed inset-0 m-auto max-h-[85dvh] w-[calc(100%-2rem)] max-w-lg overflow-y-auto rounded-3xl border border-stone-200 bg-white p-5 text-stone-900 shadow-2xl backdrop:bg-black/60 backdrop:backdrop-blur-sm sm:p-6 dark:border-stone-800 dark:bg-stone-900 dark:text-stone-100">
        <?php $plusBanner(true); ?>
        <div class="space-y-3 text-sm">
            <div><strong>PAI · Asisten pribadi</strong>
                <p class="mt-1 text-stone-600 dark:text-stone-300">Tanya jadwal, cek progres, atau urutkan tugas lewat chat. Setiap anggota bisa pilih gaya jawabannya sendiri.</p>
            </div>
            <div><strong>WhatsApp &amp; Telegram</strong>
                <p class="mt-1 text-stone-600 dark:text-stone-300">Terima pengingat tenggat dan pengumuman di chat pribadi.</p>
            </div>
        </div>
        <div id="plus-options" class="mt-4 grid gap-3 sm:grid-cols-2">
            <?php foreach (PUTU_PLUS_PRICES as $months => $amount): ?>
                <div class="rounded-2xl border p-4 <?= $months === 6
                    ? 'border-lime-600 bg-lime-50 ring-1 ring-lime-600 dark:border-lime-300 dark:ring-lime-300 dark:bg-lime-300/10'
                    : 'border-stone-200 dark:border-stone-700' ?>">
                    <div class="flex flex-wrap items-center gap-2 text-sm font-medium">
                        <?= $months === 1 ? 'Bulanan' : 'Semester' ?>
                        <?php if ($months === 6): ?><span class="rounded-full bg-lime-300 px-2 py-1 text-[11px] font-bold text-stone-950">Hemat 13%</span><?php endif; ?>
                    </div>
                    <p class="mt-1 text-xl font-semibold tracking-tight"><?= e(paket_rupiah(intdiv($amount, $months))) ?> <span class="text-xs font-normal">/ bulan</span></p>
                    <?php if ($isOwner && $demoBilling): ?>
                        <button type="button" class="<?= $months === 6 ? 'min-h-11 rounded-xl bg-stone-950 text-sm font-semibold text-white dark:bg-lime-300 dark:text-stone-950' : e($settingSecondary) ?> mt-3 w-full"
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
