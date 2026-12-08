<?php
require_once '../config/admin_session.php';
sidia_admin_guard();
require_once '../config/berkas_permohonan.php';
$service=$_GET['service']??'';
$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if ($service!=='jenazah'||!$id) {http_response_code(400);exit('Permohonan tidak valid.');}
$table='permohonan_jenazah';
$wid=sidia_admin_wilker($pdo);
$backFilter=['wilker_id'=>$wid];
if (isset($_GET['filter_waktu'])) {
    [$from,$until]=sidia_report_period($_GET);
    $backFilter['filter_waktu']=$_GET['filter_waktu'];
    if ($backFilter['filter_waktu']==='custom') {
        $backFilter['tgl_mulai']=$from->format('Y-m-d');$backFilter['tgl_akhir']=$until->modify('-1 day')->format('Y-m-d');
    }
}
$row=sidia_query($pdo,"SELECT p.*,w.nama_wilker FROM `$table` p LEFT JOIN wilayah_kerja w ON w.id=p.wilayah_kerja_id WHERE p.id=?",[$id])->fetch(PDO::FETCH_ASSOC);
if (!$row||($wid&&(int)$row['wilayah_kerja_id']!==$wid)) {http_response_code(404);exit('Permohonan tidak ditemukan.');}
$code=$row['id_permohonan'];
$detail=sidia_query($pdo,'SELECT identity_json FROM sidia_submission_details WHERE service=? AND request_code=?',[$service,$code])->fetchColumn();
$identity=$detail===false?[]:(json_decode($detail,true)?:[]);
$files=[];
foreach(sidia_query($pdo,'SELECT id,document_key,original_name,mime_type,size_bytes FROM sidia_submission_files WHERE service=? AND request_code=?',[$service,$code])->fetchAll(PDO::FETCH_ASSOC) as $file) $files[$file['document_key']]=$file;
$base=['id_permohonan'=>'ID Permohonan','kode_unik'=>'Kode Unik','nama_wilker'=>'Wilayah Kerja','email_pemohon'=>'Email Pemohon','created_at'=>'Waktu Pengajuan','status'=>'Status'];
$base+=['nama_pemohon_cargo'=>'Nama Pemohon (Cargo)','no_hp_pemohon'=>'No HP Pemohon','perusahaan_cargo'=>'Perusahaan Cargo'];
function sb_display($v,$key) {if($v===null||$v==='')return '—'; if(preg_match('/^tanggal_/',$key)&&preg_match('/^\d{4}-\d{2}-\d{2}$/',(string)$v)) return implode('/',array_reverse(explode('-',$v)));return (string)$v;}
function sb_detail_value($label,$val,$key) {echo '<div><dt>'.sidia_h($label).'</dt><dd>'.sidia_h(sb_display($val,$key)).'</dd></div>';}
$title='Izin Angkut Jenazah';
?>
<!doctype html><html lang="id"><head><link rel="icon" type="image/png" href="../assets/img/favicon-sidia.png?v=20261203"><link rel="shortcut icon" href="../favicon.ico?v=20261203"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Detail <?= sidia_h($title) ?> - SIDIA BAPERAN</title><link rel="stylesheet" href="../assets/css/admin.css?v=20261208-3"><link rel="stylesheet" href="../assets/css/berkas_permohonan.css?v=1"></head><body class="admin-app"><script src="../assets/js/admin_ui.js?v=20261208-3" defer></script>
<script>try{if(localStorage.getItem('sidia_theme')==='dark')document.body.classList.add('dark-mode');}catch(e){}</script>
<main class="sb-detail">
<a class="sb-detail-link" href="kelola_<?= $service ?>.php?<?= sidia_h(http_build_query($backFilter)) ?>">&larr; Kembali ke Daftar Permohonan</a>
<section class="sb-detail-panel"><h1>Detail <?= sidia_h($title) ?></h1><p class="sb-muted">SIDIA BAPERAN &middot; <?= sidia_h($code) ?> &middot; <?= sidia_h($row['nama_wilker']) ?></p><h3 class="sb-section">Data Permohonan</h3><dl class="sb-detail-grid"><?php foreach($base as $key=>$label) sb_detail_value($label,$row[$key]??null,$key); ?></dl>
<?php if($service==='jenazah'): ?><h3 class="sb-section">Identitas Jenazah / Kerangka / Abu</h3><?php if($detail===false): ?><p class="sb-muted">Permohonan lama belum memiliki data identitas tambahan.</p><?php else: ?><dl class="sb-detail-grid"><?php foreach(sb_fields() as $key=>$field){if($key==='kebangsaan_lain')continue;$val=$identity[$key]??null;if($key==='kebangsaan'&&$val==='Yang lain')$val=$identity['kebangsaan_lain']??$val;sb_detail_value($field[0],$val,$key);} ?></dl><?php endif; endif; ?>
</section>
<section class="sb-detail-panel"><h2>Berkas Persyaratan Pemohon</h2><p class="sb-muted"><?= count($files) ?> dari <?= count(sb_docs($service)) ?> jenis berkas tersedia. Berkas ini berbeda dari PDF hasil penerbitan admin.</p>
<?php if($detail===false): ?><p class="sb-muted">Permohonan dibuat sebelum fitur unggahan ditambahkan; berkas tidak tersedia.</p><?php endif; ?>
<div class="sb-doc-list"><?php foreach(sb_docs($service) as $key=>$doc): $f=$files[$key]??null; ?>
<article class="sb-doc-card"><strong><?= sidia_h($doc[0]) ?></strong><?php if($f): ?>
<span class="sb-doc-status">Berkas tersedia</span><small><?= sidia_h($f['original_name']) ?> &middot; <?= number_format($f['size_bytes']/1024,1,',','.') ?> KB &middot; <?= sidia_h($f['mime_type']) ?></small>
<div class="sb-doc-actions"><a class="sb-detail-link" href="lihat_berkas_pemohon.php?service=<?= $service ?>&amp;id=<?= $id ?>&amp;file=<?= (int)$f['id'] ?>" target="_blank" rel="noopener noreferrer">Lihat Berkas</a><a class="sb-detail-link" href="lihat_berkas_pemohon.php?service=<?= $service ?>&amp;id=<?= $id ?>&amp;file=<?= (int)$f['id'] ?>&amp;download=1">Unduh Berkas</a></div>
<?php else: ?><p class="sb-doc-missing"><?= $detail!==false&&!sb_required($service,$key,$identity)?'Tidak diunggah (opsional)':'Belum ada berkas' ?></p><?php endif; ?></article><?php endforeach; ?></div></section>
</main></body></html>
