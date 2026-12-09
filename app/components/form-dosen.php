<label class="grid gap-2 text-sm font-medium">
    <?= e(tr('Nama dosen')) ?>
    <input class="field" type="text" name="nama_dosen" maxlength="100" required
           placeholder="<?= e(tr('Masukkan nama dosen')) ?>" value="<?= e((string) $form['nama_dosen']) ?>">
</label>