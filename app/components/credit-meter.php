<?php
function credit_meter(int $balance, int $limit, bool $showUsage = false): void
{
    $remaining = max(0, min($balance, $limit));
    $percent = 100 * $remaining / $limit;
    [$color, $level] = match (true) {
        $percent <= 15 => ['red', 'Rendah'],
        $percent <= 40 => ['orange', 'Menipis'],
        $percent <= 65 => ['yellow', 'Sedang'],
        default => ['green', 'Tinggi'],
    };
    $label = $showUsage ? 'Kuota bulanan terpakai' : 'Sisa kuota bulanan';
    $value = $showUsage ? $limit - $remaining : $remaining;
    ?>
    <div class="credit-meter" data-quota="<?= e($color) ?>">
        <p><span><?= e(tr($label)) ?></span><strong><?= (int) round(100 * $value / $limit) ?>%</strong></p>
        <meter min="0" max="<?= $limit ?>" value="<?= $value ?>" aria-label="<?= e(tr($label)) ?>"
               aria-valuetext="<?= e(pai_credits($value) . ' / ' . pai_credits($limit) . ' · ' . tr('Sisa kuota bulanan') . ' ' . tr($level)) ?>"></meter>
    </div>
    <?php
}
