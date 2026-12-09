<?php
// Included only after admin/admin.php has checked the role and class.
if (!isset($user,$kelasId,$tabs) || ($user['role'] ?? '') !== 'admin' || $kelasId < 1) { http_response_code(403); exit('Akses ditolak.'); }
require_once __DIR__.'/../../jadwal.php';
$days = ['Senin','Selasa','Rabu','Kamis','Jumat','Sabtu','Minggu'];
$temporary = false;
$listUrl = url('admin/admin', ['tab' => 'jadwal']);
$mode = $mode ?? ($_GET['mode'] ?? 'daftar');

if (!is_string($mode) || !in_array($mode, ['daftar','tambah','edit'], true)) {
    http_response_code(404);
    exit('Halaman tidak ditemukan.');
}
$id=$mode==='edit'?filter_var($_GET['id']??'',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]):0;
if ($id===false) { http_response_code(404); exit('Jadwal tidak ditemukan.'); }
$formUrl=url('admin/admin',array_merge(['tab'=>'jadwal','mode'=>$mode],$id?['id'=>$id]:[]));
$form=['id_matkul'=>'','id_dosen'=>'','id_ruangan'=>'','hari'=>'1','jenis_pertemuan'=>'teori','jam_mulai'=>'','jam_selesai'=>''];
$error=''; $modalTitle=$id?'Edit jadwal rutin':'Tambah jadwal';
$success=!empty($_SESSION['jadwal_rutin_success']); unset($_SESSION['jadwal_rutin_success']);
$opsi=['matkul'=>[],'dosen'=>[],'ruangan'=>[]]; $rows=[];
try {
    if ($id) { $r=jadwal_ambil($kelasId,$id); if (!$r) throw new InvalidArgumentException('Jadwal tidak ditemukan di kelasmu.'); $form=array_replace($form,$r); }
    if (is_post()) {
        if (!csrf_verify()) throw new InvalidArgumentException('Sesi form kedaluwarsa.');
        if (post_str('aksi')==='simpan' && $mode!=='daftar') {
            foreach ($form as $k=>$v) $form[$k]=trim(post_str($k));
            jadwal_simpan($kelasId,$id,$form);
            if (!$id) $_SESSION['jadwal_rutin_success']=true;
        } elseif (post_str('aksi')==='hapus' && $mode==='daftar') {
            $hapus=filter_var(post_str('id'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if (!$hapus || !jadwal_hapus($kelasId,$hapus)) throw new InvalidArgumentException('Jadwal tidak ditemukan.');
        } else throw new InvalidArgumentException('Aksi tidak valid.');
        redirect($listUrl);
    }
} catch(InvalidArgumentException $e) { $error=$e->getMessage(); }
catch(Throwable $e) { error_log('[admin/jadwal] '.$e->getMessage()); $error=(string)$e->getCode()==='23503'?'Jadwal memiliki perubahan sementara terkait.':'Perubahan gagal disimpan.'; }
try { $rows=jadwal_daftar($kelasId); $opsi=jadwal_opsi($kelasId); } catch(Throwable $e) { $error='Data jadwal belum bisa dimuat.'; }
if ($mode==='daftar') { $formUrl=url('admin/admin',['tab'=>'jadwal','mode'=>'tambah']); }
$components=__DIR__.'/../../components';
?>
<!DOCTYPE html>
<html lang="<?= app_lang() ?>"><head><?php require $components.'/head.php'; ?></head>
<body class="bg-stone-950 text-stone-100 font-sans antialiased">
<?php require $components.'/sidebar.php'; ?>
<div class="lg:ml-68"><?php require $components.'/navbar.php'; ?>
<main id="konten" class="workspace-content mx-auto max-w-7xl px-5 py-6 sm:px-8 lg:px-10 lg:py-10">
<header class="mb-6 flex flex-wrap items-center justify-between gap-3"><h1 class="text-3xl font-semibold tracking-tight sm:text-4xl"><?= e(tr('Kelola data akademik')) ?><span class="text-lime-300">.</span></h1><a href="<?= e(url('admin/admin',['tab'=>'jadwal','mode'=>'tambah'])) ?>" class="button page-add"><?= icon('plus','page-add-icon') ?><span class="page-add-label"><?= e(tr('Tambah jadwal')) ?></span></a></header>
<nav aria-label="<?= e(tr('Jenis data akademik')) ?>" class="mb-4 grid grid-cols-2 gap-3 sm:flex sm:gap-4"><?php foreach($tabs as $key=>$item): ?><a class="filter-tab rounded-xl!" href="<?= e(url('admin/admin',['tab'=>$key])) ?>"><?= e(tr($item['label'])) ?></a><?php endforeach; ?><a class="filter-tab rounded-xl!" href="<?= e($listUrl) ?>" aria-current="page"><?= e(tr('Jadwal')) ?></a></nav>
<p class="mb-6 text-sm text-stone-400"><?= e(tr('Jadwal rutin kelas, berlaku setiap minggu.')) ?></p>
<?php if($error!==''): ?><p role="alert" class="mb-4 text-sm text-red-300"><?= e(tr($error)) ?></p><?php endif; ?>
<section class="grid gap-3" aria-label="<?= e(tr('Daftar jadwal rutin')) ?>">
<?php if(!$rows): ?><p class="panel p-5 text-sm text-stone-400"><?= e(tr('Belum ada jadwal rutin.')) ?></p><?php endif; ?>
<?php foreach($rows as $r): ?><article class="panel grid gap-4 p-4 lg:flex lg:items-center lg:justify-between lg:p-5"><div><h2 class="font-semibold"><?= e($r['course']) ?></h2><p class="mt-1 text-sm text-stone-400"><?= e($days[$r['day']].' · '.$r['start'].'–'.$r['end'].' · '.$r['type']) ?></p><p class="mt-1 text-sm text-stone-400"><?= e($r['room'].' · '.$r['lecturer']) ?></p></div><div class="grid grid-cols-2 gap-2 lg:flex"><a class="button button-secondary" href="<?= e(url('admin/admin',['tab'=>'jadwal','mode'=>'edit','id'=>$r['id']])) ?>">Edit</a><form method="post" action="<?= e($listUrl) ?>" onsubmit="return confirm('Hapus jadwal rutin ini?');"><?= csrf_field() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="button button-secondary w-full text-red-300" type="submit"><?= e(tr('Hapus')) ?></button></form></div></article><?php endforeach; ?>
</section>
<?php require $components.'/jadwal-modal.php'; ?>
<?php if($mode!=='daftar'): ?><script>document.getElementById('jadwal-modal').showModal();</script><?php endif; ?>
<?php if($success): require $components.'/jadwal-success.php'; endif; ?>
</main></div><?php require $components.'/dock.php'; ?></body></html>
