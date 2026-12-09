<?php // Form shared by routine and temporary schedule. Variables supplied by controller. ?>
<dialog id="jadwal-modal" class="m-auto w-[calc(100%-2rem)] max-w-2xl max-h-[90dvh] overflow-y-auto rounded-2xl border border-stone-700 bg-stone-900 p-5 text-stone-100 backdrop:bg-black/70 backdrop:backdrop-blur-sm sm:p-7">
    <h2 class="mb-1 text-xl font-semibold"><?= e($modalTitle) ?></h2>
    <p class="mb-5 text-sm text-stone-400"><?= $temporary ? tr('Perubahan hanya berlaku pada tanggal yang dipilih.') : tr('Jadwal berlaku setiap minggu.') ?></p>
    <form method="post" action="<?= e($formUrl) ?>" class="grid gap-4 sm:grid-cols-2">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="<?= $temporary ? 'sementara_simpan' : 'simpan' ?>">
        <?php if ($error !== ''): ?><p role="alert" class="text-sm text-red-300 sm:col-span-2"><?= e(tr($error)) ?></p><?php endif; ?>
        <?php if ($temporary): ?>
            <label class="grid gap-2 text-sm sm:col-span-2"><?= e(tr('Jenis perubahan')) ?><select id="perubahan" class="field" name="perubahan"><option value="tambahan" <?= ($form['perubahan']??'')==='tambahan'?'selected':'' ?>><?= e(tr('Jadwal tambahan')) ?></option><option value="pindah" <?= ($form['perubahan']??'')==='pindah'?'selected':'' ?>><?= e(tr('Pindah jadwal')) ?></option></select></label>
            <div id="asal-fields" class="grid gap-4 sm:col-span-2 sm:grid-cols-2">
                <label class="grid gap-2 text-sm"><?= e(tr('Pertemuan asal')) ?><select class="field" name="id_jadwal_asal"><option value=""><?= e(tr('Pilih pertemuan')) ?></option><?php foreach ($rutin as $r): ?><option value="<?= $r['id'] ?>" <?= (string)($form['id_jadwal_asal']??'')===(string)$r['id']?'selected':'' ?>><?= e($days[$r['day']].' · '.$r['course'].' · '.$r['start']) ?></option><?php endforeach; ?></select></label>
                <label class="grid min-w-0 gap-2 text-sm"><?= e(tr('Tanggal pertemuan asal')) ?><input class="field" type="date" name="tanggal_asal" value="<?= e($form['tanggal_asal']??'') ?>"></label>
            </div>
        <?php endif; ?>
        <label class="grid gap-2 text-sm sm:col-span-2"><?= e(tr('Mata kuliah')) ?><select name="id_matkul" required class="field"><option value=""><?= e(tr('Pilih mata kuliah')) ?></option><?php foreach($opsi['matkul'] as $m): ?><option value="<?= (int)$m['id_matkul'] ?>" <?= (string)$form['id_matkul']===(string)$m['id_matkul']?'selected':'' ?>><?= e($m['nama_matkul']) ?></option><?php endforeach; ?></select></label>
        <?php if($temporary): ?><label class="grid min-w-0 gap-2 text-sm"><?= e(tr('Tanggal pertemuan')) ?><input type="date" class="field" name="tanggal" required value="<?= e($form['tanggal']??'') ?>"></label>
        <?php else: ?><label class="grid gap-2 text-sm"><?= e(tr('Hari')) ?><select class="field" name="hari" required><?php foreach($days as $i=>$d): ?><option value="<?= $i+1 ?>" <?= (int)$form['hari']===$i+1?'selected':'' ?>><?= e($d) ?></option><?php endforeach; ?></select></label><?php endif; ?>
        <label class="grid gap-2 text-sm"><?= e(tr('Jenis kelas')) ?><select class="field" name="jenis_pertemuan"><option value="teori" <?= $form['jenis_pertemuan']==='teori'?'selected':'' ?>><?= e(tr('Teori')) ?></option><option value="praktikum" <?= $form['jenis_pertemuan']==='praktikum'?'selected':'' ?>><?= e(tr('Praktikum')) ?></option></select></label>
        <label class="grid min-w-0 gap-2 text-sm"><?= e(tr('Jam mulai (WIB)')) ?><input class="field" type="time" name="jam_mulai" required value="<?= e($form['jam_mulai']) ?>"></label>
        <label class="grid min-w-0 gap-2 text-sm"><?= e(tr('Jam selesai (WIB)')) ?><input class="field" type="time" name="jam_selesai" required value="<?= e($form['jam_selesai']) ?>"></label>
        <label class="grid gap-2 text-sm"><?= e(tr('Ruang kelas')) ?><select class="field" name="id_ruangan" required><option value=""><?= e(tr('Pilih ruangan')) ?></option><?php foreach($opsi['ruangan'] as $r): ?><option value="<?= (int)$r['id_ruangan'] ?>" <?= (string)$form['id_ruangan']===(string)$r['id_ruangan']?'selected':'' ?>><?= e($r['gedung'].' · '.$r['nama_ruangan']) ?></option><?php endforeach; ?></select></label>
        <label class="grid gap-2 text-sm"><?= e(tr('Dosen pengampu')) ?><select class="field" name="id_dosen" required><option value=""><?= e(tr('Pilih dosen')) ?></option><?php foreach($opsi['dosen'] as $d): ?><option value="<?= (int)$d['id_dosen'] ?>" <?= (string)$form['id_dosen']===(string)$d['id_dosen']?'selected':'' ?>><?= e($d['nama_dosen']) ?></option><?php endforeach; ?></select></label>
        <?php if($temporary): ?><label class="grid gap-2 text-sm sm:col-span-2"><?= e(tr('Detail pertemuan')) ?><textarea class="field" name="detail" maxlength="500" rows="3"><?= e($form['detail']??'') ?></textarea></label><?php endif; ?>
        <div class="grid grid-cols-2 gap-2 sm:col-span-2"><?php if (!$temporary && $mode!=='daftar'): ?><a class="button button-secondary" href="<?= e($listUrl) ?>"><?= e(tr('Batal')) ?></a><?php else: ?><button type="button" class="button button-secondary" data-dialog-close><?= e(tr('Batal')) ?></button><?php endif; ?><button type="submit" class="button" <?= !$opsi['matkul']||!$opsi['dosen']||!$opsi['ruangan']?'disabled':'' ?>><?= $temporary?tr('Simpan jadwal sementara'):'Simpan jadwal rutin' ?></button></div>
    </form>
</dialog>
