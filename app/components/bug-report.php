<?php $en = app_lang() === 'en'; ?>
<dialog id="bug-report" class="support-dialog" aria-labelledby="bug-report-title">
    <div class="flex items-center justify-between gap-4">
        <h2 id="bug-report-title"><?= e(tr('Laporkan Bug')) ?></h2>
        <form method="dialog"><button class="icon-button" aria-label="<?= e(tr('Tutup')) ?>"><?= icon('close') ?></button></form>
    </div>
    <form data-bug-form class="mt-5 grid gap-4">
        <fieldset class="support-categories">
            <legend><?= $en ? 'Issue type' : 'Jenis masalah' ?></legend>
            <?php foreach (['ui' => ['Tampilan','Layout'], 'access' => ['Akses akun','Account access'], 'notifications' => ['Notifikasi','Notifications'], 'other' => ['Lainnya','Other']] as $category => [$idLabel,$enLabel]): ?>
                <label><input class="sr-only" type="radio" name="category" value="<?= e($en ? $enLabel : $idLabel) ?>" <?= $category === 'ui' ? 'checked' : '' ?>>
                    <span><?= e($en ? $enLabel : $idLabel) ?></span>
                </label>
            <?php endforeach; ?>
        </fieldset>
        <label class="grid gap-2"><?= $en ? 'What were you doing?' : 'Apa yang sedang kamu lakukan?' ?>
            <textarea class="support-input" name="steps" rows="3" required maxlength="1000"></textarea>
        </label>
        <label class="grid gap-2"><?= $en ? 'What happened and what did you expect?' : 'Apa yang terjadi dan apa yang seharusnya terjadi?' ?>
            <textarea class="support-input" name="details" rows="4" required maxlength="1400"></textarea>
        </label>
        <p class="support-muted text-sm"><?= $en ? 'PUTU opens a draft in your email app. Leave out passwords, connection codes, and other people’s personal data.' : 'PUTU membuka draf di aplikasi email. Hindari mencantumkan sandi, kode penghubung, dan data pribadi orang lain.' ?></p>
        <button class="button justify-self-end" type="submit"><?= $en ? 'Open email draft' : 'Buka draf email' ?></button>
    </form>
</dialog>
