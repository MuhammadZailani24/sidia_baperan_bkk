<?php
require_once '../config/admin_session.php';
sidia_admin_guard();
require_once '../config/laporan_pengamatan.php';
sp_bootstrap($pdo);
$query=['filter_waktu'=>$_GET['filter_waktu']??'bulan_ini','tgl_mulai'=>$_GET['tgl_mulai']??'','tgl_akhir'=>$_GET['tgl_akhir']??''];
$report=sp_load($pdo,$query);
if ($_SERVER['REQUEST_METHOD']==='POST') {
    sidia_check_csrf();
    $ok=sp_save($pdo,$_POST);
    header('Location: laporan_pengamatan.php?'.http_build_query($query+['msg'=>$ok?'saved':'invalid']),true,303);exit;
}
$url=http_build_query($query);
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Laporan Pengamatan Jenazah</title><link rel="icon" href="../assets/img/favicon-sidia.png"><link rel="stylesheet" href="../assets/css/admin.css?v=20261208-3"></head><body class="admin-app"><script src="../assets/js/admin_ui.js?v=20261208-3" defer></script>
<script>try{if(localStorage.getItem('sidia_theme')==='dark')document.body.classList.add('dark-mode')}catch(e){}</script>
<main class="container"><div class="nav-admin"><strong>Laporan Pengamatan Jenazah</strong><a href="dashboard.php">&larr; Kembali ke Dashboard</a></div>
<section class="card request-card"><h2>Laporan Pengamatan Pengangkutan/Pengiriman Jenazah</h2>
<p>Balai Kekarantinaan Kesehatan Kelas I Banjarmasin</p>
<form class="report-period" method="GET">
<label>Periode<select name="filter_waktu" id="periode">
<?php foreach(['semua'=>'Semua Data','hari_ini'=>'Hari Ini','bulan_ini'=>'Bulan Ini','tahun_ini'=>'Tahun Ini','custom'=>'Custom Tanggal'] as $key=>$label): ?><option value="<?= $key ?>" <?= $query['filter_waktu']===$key?'selected':'' ?>><?= $label ?></option><?php endforeach; ?>
</select></label>
<div class="report-dates" id="tanggal" <?= $query['filter_waktu']==='custom'?'':'hidden' ?>><label>Tanggal mulai<input type="date" name="tgl_mulai" value="<?= sidia_h($query['tgl_mulai']) ?>"></label><label>Tanggal akhir<input type="date" name="tgl_akhir" value="<?= sidia_h($query['tgl_akhir']) ?>"></label></div>
<div class="report-actions"><button type="submit" class="btn btn-secondary">Tampilkan</button><button class="btn btn-primary" type="submit" formaction="cetak_laporan_pengamatan.php">Unduh PDF</button><button class="btn btn-success" type="submit" formaction="export_excel_pengamatan.php">Unduh Excel</button></div>
</form>
<h3><?= sidia_h($report['period']) ?></h3><h4 class="report-section-heading">1. Rekapitulasi per Wilayah Kerja</h4>
<div class="report-table-wrap"><table class="report-table">
<thead><tr><th rowspan="3">No</th><th rowspan="3">Wilayah Kerja</th><th colspan="9">Laporan Pengamatan Pengangkutan/Pengiriman Jenazah</th></tr>
<tr><th rowspan="2">Jumlah</th><th colspan="2">Sex</th><th colspan="2">Kewarganegaraan</th><th colspan="2">Penyebab Kematian</th><th colspan="2">Tujuan Pengiriman Jenazah</th></tr>
<tr><th>Pria</th><th>Wanita</th><th>Asing</th><th>WNI</th><th>Menular</th><th>Tdk Menular</th><th>Dalam Negeri</th><th>Luar Negeri</th></tr></thead>
<tbody><?php foreach($report['groups'] as $i=>$group): ?><tr><td><?= $i+1 ?></td><td><?= sidia_h($group['name']) ?></td><?php foreach($group['counts'] as $n): ?><td><?= $n ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody>
<tfoot><tr><td colspan="2">Jumlah</td><?php foreach($report['totals'] as $n): ?><td><?= $n ?></td><?php endforeach; ?></tr></tfoot>
</table></div><p class="report-note"><?= sidia_h(sp_notes($report)) ?></p>
<h3 class="report-section-heading">2. Rincian Data Pengangkutan/Pengiriman Jenazah</h3>
<p class="report-detail-count"><?= count($report['details']) ?> permohonan selesai pada periode ini.</p>
<div class="report-table-wrap"><table class="report-table report-person-table">
<thead><tr><?php foreach(sp_detail_headers() as $header): ?><th scope="col"><?= sidia_h($header) ?></th><?php endforeach; ?></tr></thead>
<tbody>
<?php if(!$report['details']): ?><tr><td colspan="11">Tidak ada data pada periode ini.</td></tr>
<?php else: foreach($report['details'] as $i=>$values): ?><tr><td><?= $i+1 ?></td><?php foreach($values as $value): ?><td><?= nl2br(sidia_h($value)) ?></td><?php endforeach; ?></tr><?php endforeach; endif; ?>
</tbody><tfoot><tr><td colspan="11">Jumlah data rincian: <?= count($report['details']) ?></td></tr></tfoot>
</table></div>
<div class="report-signatures">
    <div><p>Mengetahui,<br>Kepala BKK Kelas I Banjarmasin</p><div class="report-sign-space"></div><strong>Maman Sudirman, ST, M.Kes</strong><br>NIP. 197001121994031004</div>
    <div><p>Banjarmasin, <?= sidia_h(sp_date()) ?><br>Ketua Tim Kerja 2</p><div class="report-sign-space"></div><strong>Afiat Nafarin, SKM</strong><br>NIP. 197307141998031002</div>
</div>
<?php if (isset($_GET['msg'])): ?><p class="report-note" role="status"><?= $_GET['msg']==='saved'?'Klasifikasi berhasil disimpan.':'Klasifikasi belum disimpan. Pilih data yang masih kosong.' ?></p><?php endif; ?>
<?php if($report['missing']): ?><details class="report-detail" <?= isset($_GET['msg'])?'open':'' ?>><summary>Lengkapi klasifikasi laporan (<?= count($report['missing']) ?> permohonan)</summary><p class="report-note">Periksa berkas asli atau data pemohon sebelum memilih. Data yang sudah tersedia tidak diubah.</p>
<?php foreach($report['missing'] as $item): ?><form class="report-missing-form" method="POST" action="?<?= sidia_h($url) ?>"><input type="hidden" name="csrf" value="<?= sidia_h(sidia_csrf()) ?>"><input type="hidden" name="id" value="<?= (int)$item['id'] ?>"><div><a href="detail_permohonan.php?service=jenazah&id=<?= (int)$item['id'] ?>&wilker_id=0"><?= sidia_h($item['code']) ?></a><br><small><?= sidia_h($item['wilker']) ?><?= $item['destination']?' — '.sidia_h($item['destination']):'' ?></small></div>
<?php foreach($item['keys'] as $key): ?><label><?= sidia_h(sp_labels()[$key]) ?><select name="<?= $key ?>"><option value="">Belum diketahui</option><?php foreach(sp_choices()[$key] as $opt): ?><option value="<?= sidia_h($opt) ?>"><?= sidia_h($opt==='Yang lain'?'Asing':$opt) ?></option><?php endforeach; ?></select></label><?php endforeach; ?><button class="btn btn-success" type="submit">Simpan</button></form><?php endforeach; ?></details><?php endif; ?>
</section></main>
<script>
const periode=document.getElementById('periode'), dates=document.getElementById('tanggal'), inputs=dates.querySelectorAll('input');
function syncDates(){const custom=periode.value==='custom';dates.hidden=!custom;inputs.forEach(x=>{x.required=custom;x.disabled=!custom;});}
function validateDates(){inputs[1].setCustomValidity(periode.value==='custom'&&inputs[0].value&&inputs[1].value&&inputs[0].value>inputs[1].value?'Tanggal akhir harus sama atau setelah tanggal mulai.':'');}
periode.addEventListener('change',()=>{syncDates();validateDates()});inputs.forEach(x=>x.addEventListener('change',validateDates));syncDates();validateDates();
</script></body></html>
