<?php
/** @var array $m */
$nama = (string) ($m['nama'] ?? '');
$email = (string) ($m['email'] ?? '');
$hp = trim((string) ($m['no_hp'] ?? ''));
$idAnggota = (int) $m['id_user'];

$isAdmin = ($m['role'] ?? '') === 'admin';
$isSelf = $idAnggota === $idUser;
$isOwnerCard = $idAnggota === (int) $user['owner_id'];
$bisaKelola = $isAdminKelas && !$isSelf && !$isOwnerCard;

$labelRole = $isAdmin ? 'Admin kelas' : 'Mahasiswa';
if ($isOwnerCard && !$isSelf) {
    $hp = '';
    if (!$user['owner_contact_public']) $email = '';
}
$sub = $hp !== '' ? $hp : $email;

preg_match('/^\X/u', trim($nama), $huruf);
$inisial = strtoupper($huruf[0] ?? '?');
?>

<article
    class="relative min-w-0 rounded-3xl border border-[#D6D3D1] bg-white text-[#1C1917] dark:border-stone-800 dark:bg-stone-900 dark:text-stone-100"
    data-member
    data-member-role="<?= e($labelRole) ?>"
    data-member-search="<?= e(strtolower($nama . ' ' . $email . ' ' . $hp)) ?>"
>
    <div class="flex min-w-0 items-center gap-3 px-4 py-3.5">
        <span
            aria-hidden="true"
            class="flex size-11 shrink-0 items-center justify-center rounded-full bg-[#ECFCCB] text-xs font-semibold text-[#365314] md:text-sm dark:bg-lime-300/15 dark:text-lime-200"
        >
            <?= e($inisial) ?>
        </span>

        <div class="flex min-w-0 flex-1 flex-col items-start gap-5 sm:flex-row sm:items-center sm:gap-3">
            <div class="min-w-0 max-w-full sm:flex-1">
                <h2 class="font-semibold [overflow-wrap:anywhere]"><?= e($nama) ?></h2>
                <p class="text-xs text-[#57534E] [overflow-wrap:anywhere] md:text-sm dark:text-stone-400">
                    <?= e($sub) ?><?= $isSelf ? tr(' · Kamu') : '' ?>
                </p>
            </div>

            <span class="tag shrink-0 <?= $isAdmin
                ? 'bg-[#ECFCCB] text-[#365314] dark:bg-lime-300/15 dark:text-lime-200'
                : 'bg-[#EEECE9] text-[#57534E] dark:bg-white/5 dark:text-stone-300' ?>">
                <?= e(tr($isOwnerCard ? 'Pemilik kelas' : $labelRole)) ?>
            </span>
        </div>

        <?php if ($bisaKelola): ?>
            <span class="shrink-0 text-[#78716C] dark:text-stone-500" aria-hidden="true">
                <?= icon('chevron', 'size-4') ?>
            </span>

            <button
                type="button"
                class="absolute inset-0 w-full cursor-pointer rounded-[inherit] focus-visible:outline-2 focus-visible:outline-[#4F8A00] dark:focus-visible:outline-lime-300"
                data-kelola-anggota
                data-id="<?= $idAnggota ?>"
                data-nama="<?= e($nama) ?>"
                data-role="<?= $isAdmin ? 'admin' : 'mahasiswa' ?>"
                aria-label="<?= e(tr('Kelola ') . $nama) ?>"
                aria-haspopup="dialog"
                aria-controls="anggota-dialog"
            ></button>
        <?php endif; ?>
    </div>
</article>