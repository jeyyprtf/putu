<section id="gaya-pai" aria-labelledby="pai-preference-title" class="<?= e($settingPanel) ?> mt-5 scroll-mt-24 p-5 sm:p-6">
    <h2 id="pai-preference-title" class="text-base font-semibold"><?= e(tr('Gaya PAI')) ?></h2>
    <p class="mt-2 text-sm leading-6 text-stone-600 dark:text-stone-400"><?= e(tr('Atur cara PAI menyapa dan menjawab kamu di Telegram dan WhatsApp.')) ?></p>
    <?php if ($paiError !== ''): ?>
        <p class="mt-3 text-sm text-red-600 dark:text-red-300" role="alert"><?= e(tr($paiError)) ?></p>
    <?php elseif (($_GET['pai'] ?? '') === 'disimpan'): ?>
        <p class="mt-3 text-sm text-green-700 dark:text-lime-300" role="status"><?= e(tr('Gaya PAI tersimpan.')) ?></p>
    <?php endif; ?>

    <?php if ($paiPreferences !== null): ?>
        <form method="post" action="<?= e(url('pengaturan')) ?>#gaya-pai" class="mt-4 space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="pai_prefs">
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="min-w-0">
                    <label class="mb-2 block text-sm font-semibold" for="pai-preset">Preset</label>
                    <select id="pai-preset" name="preset" class="<?= e($settingField) ?>">
                        <?php foreach (PAI_PRESETS as $value => $label): ?>
                            <option value="<?= e($value) ?>" <?= $paiPreferences['preset'] === $value ? 'selected' : '' ?>><?= e(tr($label)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="min-w-0">
                    <label class="mb-2 block text-sm font-semibold" for="pai-nickname"><?= e(tr('Sapaan')) ?> <span class="font-normal text-stone-500"><?= e(tr('(opsional)')) ?></span></label>
                    <input id="pai-nickname" name="nickname" type="text" maxlength="24" value="<?= e($paiPreferences['nickname']) ?>"
                        class="<?= e($settingField) ?>" autocomplete="off" placeholder="<?= e(tr('Contoh: Juan atau bro')) ?>">
                </div>
                <div class="min-w-0">
                    <label class="mb-2 block text-sm font-semibold" for="pai-length"><?= e(tr('Panjang jawaban')) ?></label>
                    <select id="pai-length" name="answer_length" class="<?= e($settingField) ?>">
                        <?php foreach (['singkat' => 'Singkat', 'normal' => 'Sesuai pertanyaan', 'detail' => 'Lebih detail'] as $value => $label): ?>
                            <option value="<?= e($value) ?>" <?= $paiPreferences['answer_length'] === $value ? 'selected' : '' ?>><?= e(tr($label)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="min-w-0">
                    <label class="mb-2 block text-sm font-semibold" for="pai-gender"><?= e(tr('Gender kamu (opsional)')) ?></label>
                    <select id="pai-gender" name="user_gender" aria-describedby="pai-gender-help" class="<?= e($settingField) ?>">
                        <?php foreach (PAI_GENDERS as $value => $label): ?>
                            <option value="<?= e($value) ?>" <?= $paiPreferences['user_gender'] === $value ? 'selected' : '' ?>><?= e(tr($label)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <p id="pai-gender-help" class="text-sm leading-6 text-stone-600 dark:text-stone-400"><?= e(tr('Bestie jadi sahabat dengan gender yang sama. Sweet bergaya seperti pasangan dengan gender berbeda. Pilih “Tidak ditentukan” untuk gaya netral.')) ?></p>
            <div class="border-t border-stone-200 pt-3 dark:border-stone-800">
                <label class="flex min-h-11 items-center gap-3 text-sm">
                    <input class="ios-switch" type="checkbox" name="emoji_enabled" value="1" <?= $paiPreferences['emoji_enabled'] ? 'checked' : '' ?>>
                    <?= e(tr('Izinkan emoji')) ?>
                </label>
                <label class="flex min-h-11 items-center gap-3 text-sm">
                    <input class="ios-switch" type="checkbox" name="reminder_style" value="1" <?= $paiPreferences['reminder_style'] ? 'checked' : '' ?>>
                    <?= e(tr('Pakai gaya ini untuk pengingat dan pengumuman')) ?>
                </label>
            </div>
            <button class="<?= e($settingButton) ?>" type="submit"><?= e(tr('Simpan gaya PAI')) ?></button>
        </form>
    <?php endif; ?>
</section>
