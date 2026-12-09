<?php

function settings_url(string $panel, array $extra = []): string
{
    return url("pengaturan", ["panel" => $panel] + $extra);
}

function settings_groups(array $user, bool $desktop = false): array
{
    $groups = [
        "Akun" => [
            ["user", "Akun Saya", settings_url("akun")],
            ["coins", "Penggunaan AI", settings_url("usage")],
            ["sparkles", "Personalisasi Putu AI", settings_url("pai")],
        ],
        "Aplikasi" => [
            ["sun", "Umum", settings_url("umum")],
            ["bell", "Notifikasi", settings_url("notifikasi")],
        ],
        "Kelas" => [
            ["archive", "Arsip", url("arsip")],
            ["users", "Anggota kelas", url("anggota")],
        ],
    ];
    if (!$desktop && $user["role"] === "admin") {
        $groups["Kelas"][] = ["grid", "Halaman Admin", url("admin/admin")];
    }
    return $groups;
}

function settings_row(array $item, string $current = "", bool $external = false): void
{
    [$icon, $label, $href] = $item;
    ?>
    <a class="settings-row" href="<?= e($href) ?>" <?= $external ? 'target="_blank" rel="noopener"' : '' ?> <?= $href === $current ? "aria-current=\"page\"" : "" ?>>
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
        <?php settings_help_links(); ?>
    </details>
    <form action="<?= e(url("logout")) ?>" method="post" data-logout-confirm><?= csrf_field() ?>
        <button class="settings-row logout-row"><?= icon("logout") ?><?= e(tr("Keluar")) ?></button>
    </form>
    <?php
}

function settings_help_links(): void
{
    ?>
    <div class="help-links">
        <a class="settings-row" data-guide-link href="<?= e(url('', ['page' => 'bantuan', 'topik' => 'panduan'])) ?>">
            <?= icon('list-checks') ?><span><?= e(tr('Panduan singkat')) ?></span>
            <i class="row-chevron" aria-hidden="true"><?= icon('chevron', 'size-4') ?></i>
        </a>
        <?php foreach (["pusat" => ["book", "Pusat Bantuan"], "privasi" => ["user", "Kebijakan Privasi"], "ketentuan" => ["tasks", "Ketentuan Layanan"]] as $key => [$icon, $label]) {
            settings_row([$icon, $label, url("", ["page" => "bantuan", "topik" => $key])], "", true);
        } ?>
        <a href="mailto:business@juanrouter.com?subject=PUTU%20bug" data-bug-report class="settings-row">
            <?= icon('gmail') ?><span><?= e(tr('Laporkan Bug')) ?></span>
        </a>
    </div>
    <?php
}
