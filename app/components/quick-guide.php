<?php
require_once __DIR__ . '/guide-topics.php';
$guideTopics = guide_topics($user);
$guideKey = 'putu-panduan-v1:' . base_url() . ':' . (int) ($user['id_user'] ?? $currentUser['id_user'] ?? 0);
$guideUrl = static fn (array $topic, string $routeKey = 'route'): string =>
    url($topic[$routeKey], ['panduan' => $topic['id']]);
?>
<?php if ($page === 'dashboard'): ?>
    <dialog id="putu-guide-intro" class="putu-guide-dialog" aria-labelledby="putu-guide-intro-title">
        <p class="putu-guide-label"><?= e(tr('Panduan singkat')) ?></p>
        <h2 id="putu-guide-intro-title" class="mt-2 text-xl font-semibold"><?= e(tr('Selamat datang di PUTU.')) ?></h2>
        <p class="mt-2 text-sm leading-6"><?= e(tr(($user['role'] ?? '') === 'admin'
            ? 'Kenali cara mengelola tugas, jadwal, dan pengumuman kelas.'
            : 'Kenali Ringkasan, kelola tugas pribadi, dan temukan tugas di Arsip.')) ?></p>
        <div class="mt-5 flex flex-wrap justify-end gap-2">
            <form method="dialog"><button type="submit" class="button button-secondary"><?= e(tr('Nanti saja')) ?></button></form>
            <a class="button" href="<?= e($guideUrl($guideTopics[0])) ?>" data-guide-jump><?= e(tr('Mulai panduan')) ?></a>
        </div>
    </dialog>
<?php endif; ?>

<aside id="putu-guide" class="putu-guide-panel" aria-labelledby="putu-guide-title"
       data-guide-key="<?= e($guideKey) ?>" hidden>
    <header class="flex items-center justify-between gap-2">
        <h2 id="putu-guide-title" class="putu-guide-label"><?= icon('info', 'size-4') ?> <?= e(tr('Panduan singkat')) ?></h2>
        <button type="button" class="icon-button" aria-label="<?= e(tr('Tutup panduan')) ?>" data-guide-action="close">
            <?= icon('close', 'size-4') ?>
        </button>
    </header>

    <section data-guide-view="topics" class="mt-3" hidden>
        <h3 tabindex="-1" class="text-base font-semibold"><?= e(tr('Pilih topik')) ?></h3>
        <ol class="mt-2 grid gap-1">
            <?php foreach ($guideTopics as $guideIndex => $guideTopic): ?>
                <li>
                    <a class="settings-row" href="<?= e($guideUrl($guideTopic)) ?>" data-guide-jump>
                        <b class="putu-guide-index"><?= $guideIndex + 1 ?></b>
                        <span><?= e(tr($guideTopic['title'])) ?></span>
                        <?= icon('chevron', 'size-4') ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ol>
    </section>

    <section data-guide-view="steps" class="mt-3 grid gap-3" hidden>
        <div>
            <p class="text-xs text-stone-500 dark:text-stone-400" data-guide-progress></p>
            <progress class="putu-guide-progress mt-2" data-guide-meter max="<?= count($guideTopics) ?>"
                      value="1" aria-label="<?= e(tr('Progres panduan')) ?>"></progress>
        </div>
        <?php foreach ($guideTopics as $guideIndex => $guideTopic): ?>
            <article data-guide-step="<?= e($guideTopic['id']) ?>"
                     data-guide-url="<?= e($guideUrl($guideTopic)) ?>"
                     data-guide-progress-label="<?= e(sprintf(tr('Langkah %d dari %d'), $guideIndex + 1, count($guideTopics))) ?>"
                     data-guide-target="<?= e($guideTopic['target']) ?>"
                     <?= isset($guideTopic['exercise']) ? 'data-guide-practice' : '' ?>
                     <?php if (isset($guideTopic['secondaryRoute'])): ?>
                         data-guide-secondary-url="<?= e($guideUrl($guideTopic, 'secondaryRoute')) ?>"
                         data-guide-secondary-target="<?= e($guideTopic['secondaryTarget']) ?>"
                     <?php endif; ?>
                     hidden>
                <h3 tabindex="-1" class="text-lg font-semibold"><?= e(tr($guideTopic['title'])) ?></h3>
                <p class="mt-2 text-sm leading-6" data-guide-primary><?= e(tr($guideTopic['text'])) ?></p>
                <?php if (isset($guideTopic['secondaryRoute'])): ?>
                    <a class="putu-guide-link mt-3 inline-block text-sm" data-guide-primary data-guide-jump
                       href="<?= e($guideUrl($guideTopic, 'secondaryRoute')) ?>"><?= e(tr($guideTopic['secondaryLabel'])) ?></a>
                    <p class="mt-2 text-sm leading-6" data-guide-secondary hidden><?= e(tr($guideTopic['secondaryText'])) ?></p>
                    <a class="putu-guide-link mt-3 inline-block text-sm" data-guide-secondary data-guide-jump hidden
                       href="<?= e($guideUrl($guideTopic)) ?>"><?= e(tr('Kembali ke langkah utama')) ?></a>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>

        <div data-guide-exercise hidden
             data-guide-initial="<?= e(tr('Pilih Selesai untuk mengaktifkan tombol Arsipkan.')) ?>"
             data-guide-ready="<?= e(tr('Buka panel aksi dengan panah atau geser kartu ke kiri, lalu pilih Arsipkan.')) ?>"
             data-guide-archived="<?= e(tr('Tugas contoh masuk ke Arsip. Kamu bisa mencoba lagi.')) ?>">
            <article class="flex min-w-0" data-swipe-actions="task" data-guide-card>
                <div class="putu-guide-sample min-w-0 flex-1">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <span class="putu-guide-index"><?= e(tr('Contoh')) ?></span>
                            <h4 class="mt-1 text-sm font-semibold"><?= e(tr('Ringkasan materi')) ?></h4>
                        </div>
                        <button type="button" class="swipe-toggle" data-swipe-toggle hidden aria-controls="guide-sample-actions"
                                aria-expanded="false" aria-label="<?= e(tr('Aksi tugas contoh')) ?>"><?= icon('chevron', 'size-4 rotate-180') ?></button>
                    </div>
                    <label class="mt-2 grid gap-1 text-xs">
                        <?= e(tr('Status contoh')) ?>
                        <select data-guide-sample-status class="putu-guide-input">
                            <option value="todo"><?= e(tr('Belum dikerjakan')) ?></option>
                            <option value="done"><?= e(tr('Selesai')) ?></option>
                        </select>
                    </label>
                </div>
                <div id="guide-sample-actions" data-swipe-panel role="group" aria-label="<?= e(tr('Aksi tugas contoh')) ?>">
                    <div data-swipe-panel-body class="putu-guide-sample flex items-center">
                        <button type="button" class="settings-row" data-guide-action="archive" disabled>
                            <?= icon('archive', 'size-4') ?><span><?= e(tr('Arsipkan')) ?></span>
                        </button>
                    </div>
                </div>
            </article>
            <p class="mt-2 text-sm" data-guide-exercise-feedback role="status">
                <?= e(tr('Pilih Selesai untuk mengaktifkan tombol Arsipkan.')) ?>
            </p>
            <button type="button" class="putu-guide-link mt-2" data-guide-action="reset" hidden><?= e(tr('Coba lagi')) ?></button>
        </div>


        <div class="flex flex-wrap items-center gap-2">
            <a class="button button-secondary" data-guide-previous data-guide-jump hidden><?= e(tr('Sebelumnya')) ?></a>
            <a class="button" data-guide-next data-guide-jump hidden><?= e(tr('Lanjut')) ?></a>
            <button type="button" class="button" data-guide-action="finish" hidden><?= e(tr('Selesai')) ?></button>
        </div>
        <button type="button" class="putu-guide-link justify-self-start text-sm" data-guide-action="topics"><?= e(tr('Daftar topik')) ?></button>
    </section>
</aside>
