<?php
require_once __DIR__ . '/../bootstrap.php';
$page = 'bantuan';
$topics = require __DIR__ . '/../components/support-content.php';
$en = app_lang() === 'en';
$key = $_GET['topik'] ?? 'pusat';
if ($key === 'panduan') {
    $user = require_login();
    require_once __DIR__ . '/../components/guide-topics.php';
    $guideTopics = guide_topics($user);
    $title = 'Panduan singkat';
} elseif (is_string($key) && isset($topics[$key])) {
    [$title, $intro, $sections] = $topics[$key];
} else {
    require __DIR__ . '/not-found.php';
    return;
}
?>
<!DOCTYPE html>
<html lang="<?= app_lang() ?>"><head><?php require __DIR__ . '/../components/head.php'; ?></head>
<body class="support-site">
<header class="support-bar">
    <div class="support-wrap">
        <a href="<?= e($currentUser ? url('dashboard') : url()) ?>" class="text-2xl font-extrabold tracking-tight">putu<span class="text-lime-600 dark:text-lime-300">.</span></a>
        <nav class="support-nav" aria-label="<?= e(tr('Bantuan')) ?>">
            <?php foreach ($topics as $route => [$label]): ?>
                <a href="<?= e(url('', ['page' => 'bantuan', 'topik' => $route])) ?>" <?= $route === $key ? 'aria-current="page"' : '' ?>><?= e(tr($label)) ?></a>
            <?php endforeach; ?>
        </nav>
    </div>
</header>
<main class="support-wrap">
    <div class="support-hero">
        <h1><?= e(tr($title)) ?></h1>
        <?php if (isset($intro)): ?><p class="support-muted"><?= e($intro[$en ? 1 : 0]) ?></p><?php endif; ?>
    </div>
    <?php if ($key === 'panduan'): ?>
        <h2 class="text-lg font-semibold"><?= e(tr('Pilih topik')) ?></h2>
        <ol class="putu-guide-panel">
            <?php foreach ($guideTopics as $guideIndex => $guideTopic): ?>
                <li>
                    <a class="settings-row" href="<?= e(url($guideTopic['route'], ['panduan' => $guideTopic['id']])) ?>">
                        <b class="putu-guide-index"><?= $guideIndex + 1 ?></b>
                        <span><?= e(tr($guideTopic['title'])) ?></span>
                        <?= icon('chevron', 'size-4') ?>
                    </a>
                    <noscript><p class="px-3 pb-3 text-sm"><?= e(tr($guideTopic['text'])) ?></p></noscript>
                </li>
            <?php endforeach; ?>
        </ol>
    <?php else: ?>
        <div class="support-grid">
            <nav class="support-index" aria-label="<?= $en ? 'On this page' : 'Di halaman ini' ?>">
                <strong><?= $en ? 'On this page' : 'Di halaman ini' ?></strong>
                <?php foreach ($sections as $index => [$idTitle, $enTitle]): ?>
                    <a href="#section-<?= $index ?>"><?= e($en ? $enTitle : $idTitle) ?></a>
                <?php endforeach; ?>
            </nav>
            <div>
                <?php if ($key === 'pusat'): ?>
                    <section aria-labelledby="faq-title">
                        <h2 id="faq-title">FAQ</h2>
                        <div class="support-faq">
                            <?php foreach ($sections as $index => [$idTitle, $enTitle, $idBody, $enBody]): ?>
                                <details id="section-<?= $index ?>">
                                    <summary><?= e($en ? $enTitle : $idTitle) ?><?= icon('chevron', 'size-5 shrink-0') ?></summary>
                                    <p class="support-muted"><?= e($en ? $enBody : $idBody) ?></p>
                                </details>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php else: ?>
                    <?php foreach ($sections as $index => [$idTitle, $enTitle, $idBody, $enBody]): ?>
                        <section id="section-<?= $index ?>"><h2><?= e($en ? $enTitle : $idTitle) ?></h2><p><?= e($en ? $enBody : $idBody) ?></p></section>
                    <?php endforeach; ?>
                <?php endif; ?>
                <section class="support-contact">
                    <h2><?= e(tr('Kontak')) ?> PUTU</h2>
                    <a href="mailto:business@juanrouter.com">business@juanrouter.com</a>
                    <a href="mailto:business@juanrouter.com?subject=PUTU%20bug" data-bug-report><?= e(tr('Laporkan Bug')) ?></a>
                </section>
            </div>
        </div>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/../components/bug-report.php'; ?>
</body></html>
