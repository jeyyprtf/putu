<div data-dialog-fragment>
    <header class="putu-dialog-header pb-4">
        <div class="mb-3 grid size-10 place-items-center rounded-xl bg-[#ECFCCB] dark:bg-lime-300/15 text-[#4F8A00] dark:text-lime-300"><?= icon('calendar') ?></div>
        <h2 id="putu-dialog-title" tabindex="-1" class="text-2xl font-semibold tracking-tight"><?= e(tr($title)) ?></h2>
        <?php if ($konteks !== ''): ?><p class="mt-1 text-sm text-[#57534E] dark:text-stone-400"><?= e($konteks) ?></p><?php endif; ?>
    </header>
    <form method="post" action="<?= e($formUrl) ?>" data-dialog-post>
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="simpan">
        <div class="putu-dialog-body space-y-3">
            <?php if ($error !== ''): ?><p role="alert" class="text-sm text-[#B91C1C] dark:text-red-300"><?= e(tr($error)) ?></p><?php endif; ?>
            <p role="alert" class="text-sm text-[#B91C1C] dark:text-red-300" data-dialog-network-error hidden><?= e(tr('Pengiriman gagal. Periksa daftar sebelum mencoba lagi.')) ?></p>
            <?php if ($ubah): ?>
                <div class="grid gap-1 text-sm font-medium">
                    <span><?= e(tr('Tanggal pertemuan asal')) ?></span>
                    <div class="field flex items-center gap-2"><?= icon('calendar', 'size-4') ?> <?= e($asalLabel) ?></div>
                </div>
                <?php if ($edit): ?>
                    <label class="grid gap-1 text-sm font-medium"><?= e(tr('Jenis perubahan')) ?>
                        <select name="status" class="field" data-change-kind>
                            <option value="dipindah" <?= $form['status'] === 'dipindah' ? 'selected' : '' ?>><?= e(tr('Pindah jadwal')) ?></option>
                            <option value="ditiadakan" <?= $form['status'] === 'ditiadakan' ? 'selected' : '' ?>><?= e(tr('Tiadakan pertemuan')) ?></option>
                        </select>
                    </label>
                <?php endif; ?>
            <?php else: ?>
                <label class="grid gap-1 text-sm font-medium"><?= e(tr('Mata kuliah')) ?>
                    <select name="id_matkul" required class="field">
                        <option value=""><?= e(tr('Pilih mata kuliah')) ?></option>
                        <?php foreach ($opsi['matkul'] as $m): ?>
                            <option value="<?= (int) $m['id_matkul'] ?>" <?= (string) $form['id_matkul'] === (string) $m['id_matkul'] ? 'selected' : '' ?>><?= e($m['nama_matkul']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            <?php endif; ?>
            <?php $ditiadakan = $ubah && $edit && $form['status'] === 'ditiadakan'; ?>
            <fieldset data-change-fields class="grid min-w-0 gap-3" <?= $ditiadakan ? 'hidden disabled' : '' ?>>
                <?php if ($rutin): ?>
                    <label class="grid gap-1 text-sm font-medium"><?= e(tr('Hari')) ?>
                        <select name="hari" required class="field">
                            <?php foreach ($days as $nomor => $nama): ?>
                                <option value="<?= $nomor ?>" <?= (string) $form['hari'] === (string) $nomor ? 'selected' : '' ?>><?= e($nama) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                <?php else: ?>
                    <label class="grid min-w-0 gap-1 text-sm font-medium"><?= $ubah ? tr('Tanggal pengganti') : tr('Tanggal pertemuan') ?>
                        <input type="date" name="tanggal" min="2000-01-01" max="2100-12-31" required class="field" value="<?= e($form['tanggal']) ?>">
                    </label>
                <?php endif; ?>
                <div class="grid grid-cols-1 gap-2 min-[360px]:grid-cols-2">
                    <label class="grid min-w-0 gap-1 text-sm font-medium"><?= e(tr('Jam mulai (WIB)')) ?>
                        <input type="time" name="jam_mulai" required class="field" value="<?= e($form['jam_mulai']) ?>">
                    </label>
                    <label class="grid min-w-0 gap-1 text-sm font-medium"><?= e(tr('Jam selesai (WIB)')) ?>
                        <input type="time" name="jam_selesai" required class="field" value="<?= e($form['jam_selesai']) ?>">
                    </label>
                </div>
                <fieldset class="grid grid-cols-2 gap-2" data-jenis-pertemuan>
                    <legend class="mb-1 text-sm font-medium"><?= e(tr('Jenis pertemuan')) ?> <span class="text-[#57534E] dark:text-stone-400"><?= e(tr('(wajib)')) ?></span></legend>
                    <?php foreach (['daring' => 'Daring', 'luring' => 'Luring'] as $nilai => $label): ?>
                        <label class="field flex cursor-pointer items-center gap-2 text-sm">
                            <input type="radio" name="mode_pertemuan" class="size-4 accent-lime-400"
                                   value="<?= e($nilai) ?>" <?= $form['mode_pertemuan'] === $nilai ? 'checked' : '' ?> required>
                            <?= e(tr($label)) ?>
                        </label>
                    <?php endforeach; ?>
                </fieldset>
                <label class="grid gap-1 text-sm font-medium has-[:disabled]:opacity-50">
                    <?= e(tr('Ruangan')) ?>
                    <select name="id_ruangan" class="field disabled:cursor-not-allowed">
                        <option value=""><?= e(tr('Pilih ruangan')) ?></option>
                        <?php foreach ($opsi['ruangan'] as $r): ?>
                            <option value="<?= (int) $r['id_ruangan'] ?>" <?= (string) $form['id_ruangan'] === (string) $r['id_ruangan'] ? 'selected' : '' ?>><?= e($r['nama_ruangan'] . ' · ' . $r['gedung']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($opsi['ruangan'] === []): ?>
                        <span class="text-xs text-[#57534E] dark:text-stone-400"><?= e(tr('Tambahkan ruangan di halaman admin untuk pertemuan luring.')) ?></span>
                    <?php endif; ?>
                </label>
                <label class="grid gap-1 text-sm font-medium" data-tautan-pertemuan>
                    <?= e(tr('Tautan pertemuan (opsional)')) ?>
                    <input name="tautan_pertemuan" type="url" class="field" placeholder="https://"
                           maxlength="2048" value="<?= e($form['tautan_pertemuan'] ?? '') ?>">
                </label>
            </fieldset>
            <p class="text-sm text-[#57534E] dark:text-stone-400"><?= $rutin ? tr('Berulang setiap minggu pada hari dan jam yang sama.') : tr('Perubahan hanya berlaku untuk tanggal yang dipilih.') ?></p>
            <?php if (!$lengkap && $error === ''): ?><p class="text-sm text-[#92400E] dark:text-amber-300"><?= e(tr('Tambahkan mata kuliah di halaman admin sebelum menyimpan jadwal.')) ?></p><?php endif; ?>
        </div>
        <div class="putu-dialog-footer mt-4 grid grid-cols-2 gap-2">
            <a href="<?= e($listUrl) ?>" class="button button-secondary" data-dialog-cancel><?= e(tr('Batal')) ?></a>
            <button type="submit" class="button" <?= !$siap ? 'disabled' : '' ?>>
                <?= $ubah || $edit ? tr('Simpan perubahan') : ($rutin ? tr('Simpan jadwal') : tr('Simpan jadwal sementara')) ?>
            </button>
        </div>
    </form>
</div>
