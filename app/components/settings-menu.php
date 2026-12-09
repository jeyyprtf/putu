<?php

function settings_url(string $panel, array $extra = []): string
{
    return url("pengaturan", ["panel" => $panel] + $extra);
}

function settings_groups(array $user): array
{
    $groups = [
        "Akun" => [
            ["user", "Akun Saya", settings_url("akun")],
            ["coins", "Penggunaan AI", settings_url("usage")],
        ],
        "Aplikasi" => [
            ["sun", "Umum", settings_url("umum")],
            ["bell", "Notifikasi", settings_url("notifikasi")],
            ["sparkles", "Personalisasi Putu AI", settings_url("pai")],
        ],
        "Kelas" => [
            ["megaphone", "Pengumuman", url("pengumuman")],
            ["archive", "Arsip", url("arsip")],
            ["users", "Anggota kelas", url("anggota")],
        ],
    ];
    if ($user["role"] === "admin") $groups["Kelas"][] = ["grid", "Halaman Admin", url("admin/admin")];
    return $groups;
}

function settings_row(array $item, string $current = "", bool $external = false): void
{
    [$icon, $label, $href] = $item;
    ?>
    <a class="settings-row" href="<?= e($href) ?>" <?= $href === $current ? "aria-current=\"page\"" : "" ?>>
        <?= icon($icon) ?><span><?php if (in_array($label, ['Kelola putu. Plus', 'Upgrade putu. Plus'], true)): ?>
            <?= e(tr($label === 'Kelola putu. Plus' ? tr('Kelola') : 'Upgrade')) ?> <b class="plan-wordmark">putu<span>.</span> <em>Plus</em></b>
        <?php else: ?><?= e(tr($label)) ?><?php endif; ?></span>
        <i aria-hidden="true" class="<?= $external ? "external-mark" : "row-chevron" ?>"><?= icon($external ? "arrow" : "chevron", "size-4") ?></i>
    </a>
    <?php
}

function settings_plan_link(array $user): array
{
    return ["sparkles", $user["plus_active"] ? "Kelola putu. Plus" : "Upgrade putu. Plus",
        settings_url("paket", $user["plus_active"] ? [] : ["upgrade" => 1])];
}

function settings_help(): void
{
    ?>
    <details class="settings-help"><summary class="settings-row"><?= icon("info") ?><span><?= e(tr("Bantuan")) ?></span><?= icon("chevron", "size-4") ?></summary>
        <div class="help-links">
            <a class="settings-row" data-guide-link href="<?= e(url('', ['page' => 'bantuan', 'topik' => 'panduan'])) ?>">
                <?= icon('list-checks') ?><span><?= e(tr('Panduan singkat')) ?></span>
                <i class="row-chevron" aria-hidden="true"><?= icon('chevron', 'size-4') ?></i>
            </a>
            <?php foreach (["pusat" => ["book", "Pusat Bantuan"], "privasi" => ["user", "Kebijakan Privasi"], "ketentuan" => ["tasks", "Ketentuan Layanan"]] as $key => [$icon, $label]) {
                settings_row([$icon, $label, url("", ["page" => "bantuan", "topik" => $key])], "", $key !== "pusat");
            }
            settings_row(["gmail", "Laporkan Bug", "mailto:business@juanrouter.com?subject=PUTU%20bug"], "", true); ?>
        </div>
    </details>
    <form action="<?= e(url("logout")) ?>" method="post" data-logout-confirm><?= csrf_field() ?>
        <button class="settings-row logout-row"><?= icon("logout") ?><?= e(tr("Keluar")) ?></button>
    </form>
    <?php
}
