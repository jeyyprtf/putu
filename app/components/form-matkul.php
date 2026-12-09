<label class="grid gap-2 text-sm font-medium">
    <?= e(tr('Nama mata kuliah')) ?>
    <input class="field" type="text" name="nama_matkul" maxlength="150" required
           placeholder="<?= e(tr('Masukkan nama mata kuliah')) ?>" value="<?= e((string) $form['nama_matkul']) ?>">
</label>
<label class="grid gap-2 text-sm font-medium">
    <?= e(tr('SKS')) ?>
    <input class="field" type="number" name="sks" min="1" max="32767" required
           value="<?= e((string) $form['sks']) ?>">
</label>
<label class="grid gap-2 text-sm font-medium">
    Semester
    <input class="field" type="number" name="semester" min="1" max="32767" required
           value="<?= e((string) $form['semester']) ?>">
</label>
<label class="grid gap-2 text-sm font-medium">
    <?= e(tr('Dosen pengampu')) ?>
    <select class="field" name="id_dosen" data-pilihan-dosen required>
        <?php $dosenDipilih = (string) ($form['id_dosen'] ?? ($dosenKelas === [] ? 'baru' : '')); ?>
        <option value=""><?= e(tr('Pilih dosen')) ?></option>
        <?php foreach ($dosenKelas as $dosen): ?>
            <option value="<?= (int) $dosen['id_dosen'] ?>" <?= $dosenDipilih === (string) $dosen['id_dosen'] ? 'selected' : '' ?>>
                <?= e($dosen['nama_dosen']) ?>
            </option>
        <?php endforeach; ?>
        <option value="baru" <?= $dosenDipilih === 'baru' || ($dosenDipilih === '' && $dosenKelas === []) ? 'selected' : '' ?>>
            <?= e(tr('Tambah dosen baru')) ?>
        </option>
    </select>
</label>
<label class="grid gap-2 text-sm font-medium" data-nama-dosen-baru>
    <?= e(tr('Nama dosen baru')) ?>
    <input class="field" type="text" name="nama_dosen" maxlength="100" value="<?= e($form['nama_dosen'] ?? '') ?>">
</label>
