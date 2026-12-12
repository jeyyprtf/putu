<?php
require_once __DIR__ . '/plan-brand.php';

$monthlyLimit = pai_monthly_limit();
$monthlyBalance = $paiWallet['monthly'] ?? 0;
$topupBalance = max(0, $paiWallet['topup'] ?? 0);
$packageDateLabel = match ($user['package_status']) {
    'plus' => 'Aktif hingga',
    'trial' => 'Masa coba hingga',
    default => 'Paket berakhir',
};
$expiredStatus = match ($user['package_status']) {
    'grace' => 'Masa tenggat 7 hari',
    'read_only' => 'Kelas hanya bisa dibaca',
    'pending_deletion' => 'Masa simpan kelas berakhir',
    'closed' => 'Kelas ditutup',
    default => '',
};
?>
<section id="paket" aria-labelledby="class-title" class="<?= e($settingPanel) ?> scroll-mt-24 overflow-hidden">
    <?php plan_brand('class-plan-title', empty($user['plus_until'])); ?>
    <div class="space-y-4 p-5 sm:p-6">
        <?php if ($packageError !== ''): ?>
            <p role="alert" class="text-sm text-red-700 dark:text-red-300"><?= e(tr($packageError)) ?></p>
        <?php endif; ?>
        <div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-3">
            <div class="min-w-0 flex-[1_0_8.5rem]">
                <h2 id="class-title" class="text-xs font-medium text-stone-600 dark:text-stone-400"><?= e(tr('Kelas kamu')) ?></h2>
                <p class="mt-1 text-2xl font-bold tracking-tight [overflow-wrap:anywhere]"><?= e($profile['kelas']) ?></p>
            </div>
            <?php if ($currentUser['role'] === 'admin'): ?>
                <div class="min-w-0 max-w-full">
                    <p class="mb-2 text-xs font-medium text-stone-600 dark:text-stone-400"><?= e(tr('Kode gabung')) ?></p>
                    <button type="button" id="copy-kode-gabung"
                            data-kode="<?= e($currentUser['kode_gabung']) ?>"
                            class="inline-flex min-h-11 items-center gap-2 rounded-xl text-left text-[#365314] bg-lime-50 px-3 dark:bg-lime-300/10 transition hover:text-[#1E240E] focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-[#4F8A00] dark:text-lime-300 dark:hover:text-lime-200 dark:focus-visible:outline-lime-300"
                            aria-label="Salin kode gabung <?= e($currentUser['kode_gabung']) ?>">
                        <span class="font-mono text-sm font-semibold [overflow-wrap:anywhere]">
                            <?= e($currentUser['kode_gabung']) ?>
                        </span>
                        <?= icon('copy', 'size-4 shrink-0') ?>
                    </button>
                    <?php if ($user['class_active']): ?>
                        <button type="button" class="min-h-11 px-2 text-sm font-semibold text-lime-800 hover:underline dark:text-lime-300"
                                aria-haspopup="dialog" onclick="document.getElementById('kode-dialog').showModal()">
                            <?= e(tr('Buat ulang kode')) ?>
                        </button>
                        <dialog id="kode-dialog" aria-labelledby="kode-title"
                                class="fixed inset-0 m-auto w-[calc(100%-2rem)] max-w-sm rounded-3xl bg-white p-6 text-stone-950 backdrop:bg-black/60 dark:bg-stone-900 dark:text-stone-100">
                            <h2 id="kode-title" class="text-lg font-semibold"><?= e(tr('Buat ulang kode gabung?')) ?></h2>
                            <p class="my-4 text-sm leading-6"><?= e(tr('Kode lama langsung tidak berlaku. Bagikan kode baru kepada calon anggota. Anggota yang sudah bergabung tetap berada di kelas.')) ?></p>
                            <form method="post" action="<?= e(settings_url($panel)) ?>" class="flex flex-wrap justify-end gap-3">
                                <?= csrf_field() ?>
                                <input type="hidden" name="aksi" value="kode_baru">
                                <input type="hidden" name="asal" value="<?= e($panel) ?>">
                                <input type="hidden" name="kode_lama" value="<?= e($currentUser['kode_gabung']) ?>">
                                <button type="button" autofocus class="min-h-11 px-3" onclick="this.closest('dialog').close()"><?= e(tr('Batal')) ?></button>
                                <button type="submit" class="min-h-11 rounded-xl bg-lime-300 px-4 font-semibold text-stone-950 hover:bg-lime-400"><?= e(tr('Buat ulang kode')) ?></button>
                            </form>
                        </dialog>
                    <?php endif; ?>
                    <?php if ($kodeBerhasil): ?>
                        <p role="status" class="text-sm text-lime-800 dark:text-lime-300"><?= e(tr('Kode gabung diperbarui.')) ?></p>
                    <?php endif; ?>
                    <span id="copy-kode-status" role="status" class="block text-xs text-[#57534E] dark:text-stone-400"></span>
                </div>
            <?php endif; ?>
        </div>
        <div>
            <p class="text-sm font-medium text-stone-600 dark:text-stone-400"><?= e(tr('Kredit AI kelas')) ?></p>
            <?php if ($paiWallet !== null): ?>
                <p class="mt-1 flex flex-wrap items-baseline gap-x-2">
                    <strong class="text-3xl tracking-tight"><?= e(pai_credits($monthlyBalance)) ?></strong>
                    <span class="text-sm text-stone-600 dark:text-stone-400"><?= e(tr('tersisa')) ?></span>
                </p>
                <?php require_once __DIR__ . '/credit-meter.php'; credit_meter($monthlyBalance, $monthlyLimit); ?>
                <p class="mt-1 text-xs text-stone-600 dark:text-stone-400"><?= e(tr('dari')) ?> <?= e(pai_credits($monthlyLimit)) ?> <?= e(tr('kredit bulanan')) ?></p>
                <?php if ($topupBalance > 0): ?>
                    <p class="mt-1 text-xs text-stone-600 dark:text-stone-400">+<?= e(pai_credits($topupBalance)) ?> <?= e(tr('kredit top-up')) ?></p>
                <?php endif; ?>
            <?php else: ?>
                <p class="mt-1 text-xs text-stone-600 dark:text-stone-400"><?= e(tr('Plus menyediakan')) ?> <?= e(pai_credits($monthlyLimit)) ?> <?= e(tr('kredit per bulan.')) ?></p>
            <?php endif; ?>
        </div>
        <div>
            <?php if ($expiredStatus !== ''): ?>
                <p class="mb-2 text-sm font-semibold"><?= e(tr($expiredStatus)) ?></p>
            <?php endif; ?>
            <div class="flex flex-wrap items-baseline justify-between gap-2 text-sm">
                <span class="text-stone-600 dark:text-stone-400"><?= e(tr($packageDateLabel)) ?></span>
                <time class="font-semibold" datetime="<?= e($packageUntil->format(DATE_ATOM)) ?>"><?= e(date_id($packageUntil->format('Y-m-d'), true)) ?></time>
            </div>
            <?php if (($_GET['paket'] ?? '') === 'aktif' && $user['plus_active']): ?>
                <p class="mt-2 text-sm text-green-700 dark:text-lime-300" role="status"><?= e(tr('Plus aktif untuk seluruh kelas hingga')) ?> <?= e(date_id($packageUntil->format('Y-m-d'), true)) ?>.</p>
            <?php endif; ?>
            <?php if ($user['package_status'] === 'pending_deletion'): ?>
                <p class="mt-2 text-xs text-stone-600 dark:text-stone-400"><?= e(tr('Data kelas tetap tersimpan selama demo. Aktifkan Plus untuk membuka akses perubahan.')) ?></p>
            <?php endif; ?>
            <?php if ($panel === 'akun'): ?>
                <?php settings_row(settings_plan_link($user)); ?>
            <?php elseif ($renewalAvailable): ?>
                <button id="plus-open" type="button" class="mt-3 min-h-11 w-full rounded-full bg-lime-300 px-3 text-sm font-bold text-stone-950 hover:bg-lime-200">
                    <?= e(tr($plusAction)) ?>
                </button>
            <?php elseif ($isOwner): ?>
                <p class="mt-2 text-xs text-stone-600 dark:text-stone-400">
                    <?= e(tr('Perpanjangan tersedia mulai')) ?> <?= e(date_id($packageUntil->modify('-' . PUTU_PLUS_RENEWAL_DAYS . ' days')->format('Y-m-d'), true)) ?>,
                    <?= PUTU_PLUS_RENEWAL_DAYS ?> <?= e(tr('hari sebelum Plus berakhir.')) ?>
                </p>
            <?php endif; ?>
        </div>
        <div class="border-t border-stone-200 pt-4 dark:border-stone-800">
            <dl class="flex flex-wrap justify-between gap-2 text-sm">
                <dt class="text-stone-600 dark:text-stone-400"><?= e(tr('Peran')) ?></dt>
                <dd class="font-medium"><?= e(tr($profile['role'])) ?></dd>
            </dl>
            <?php if ($kelasError !== ''): ?>
                <p role="alert" class="mt-4 rounded-2xl bg-red-50 px-4 py-3 text-sm text-[#B91C1C] dark:bg-red-300/10 dark:text-red-300">
                    <?= e(tr($kelasError)) ?>
                </p>
            <?php endif; ?>

            <div class="mt-1 flex flex-wrap items-center justify-between gap-x-2">
                <a href="<?= e(url('jadwal')) ?>" class="inline-flex min-h-11 items-center text-sm font-semibold text-lime-800 hover:underline dark:text-lime-300"><?= e(tr('Lihat jadwal kelas')) ?></a>
                <button type="button" id="buka-keluar-kelas"
                        class="min-h-11 text-sm font-semibold text-red-700 hover:underline dark:text-red-300">
                    <?= e(tr('Keluar kelas')) ?>
                </button>
            </div>
        </div>
    </div>
</section>
