<?php
require_once '../config/admin_session.php';
sidia_admin_guard();
require_once '../config/hapus_permohonan.php';
$wid=sidia_admin_wilker($pdo);
$filter=['wilker_id'=>$wid,'filter_waktu'=>$_GET['filter_waktu']??'bulan_ini'];
[$start,$end]=sidia_report_period($_GET+['filter_waktu'=>'bulan_ini']);
if($filter['filter_waktu']==='custom'){$filter['tgl_mulai']=$start->format('Y-m-d');$filter['tgl_akhir']=$end->modify('-1 day')->format('Y-m-d');}
$back='kelola_jenazah.php?'.http_build_query($filter);
$scope=($_GET['scope']??'')==='all'?'all':'one';
$id=$scope==='one'?filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]):null;
$row=null;$stats=null;$error='';
if($scope==='all') $stats=sd_total($pdo);
elseif($id) $row=sidia_query($pdo,'SELECT p.id,p.id_permohonan,p.kode_unik,p.nama_pemohon_cargo,p.status,p.file_pdf,p.wilayah_kerja_id,w.nama_wilker FROM permohonan_jenazah p LEFT JOIN wilayah_kerja w ON w.id=p.wilayah_kerja_id WHERE p.id=?',[$id])->fetch(PDO::FETCH_ASSOC);
if($scope==='one'&&(!$row||($wid&&(int)$row['wilayah_kerja_id']!==$wid))){http_response_code(404);exit('Permohonan tidak ditemukan.');}
if($_SERVER['REQUEST_METHOD']==='POST'){
    sidia_check_csrf();
    try{
        if($scope==='all'){
            if(($_POST['confirm_text']??'')!=='HAPUS SEMUA')throw new DomainException('Ketik HAPUS SEMUA untuk melanjutkan.');
            $password=is_string($_POST['password']??null)?trim($_POST['password']):'';
            $account=sidia_admin_account($pdo);
            if(!$account||!password_verify($password,$account['password']))throw new DomainException('Password administrator salah.');
        }elseif(($_POST['confirm_one']??'')!=='1')throw new DomainException('Konfirmasi penghapusan diperlukan.');
        $result=sd_delete($pdo,$scope,$id,$wid,$_POST);
        header('Location: '.$back.'&msg=delete_ok&deleted='.(int)$result['count'].'&cleanup='.(int)$result['warnings'],true,303);exit;
    }catch(DomainException $e){$error=$e->getMessage();}
    catch(Throwable $e){error_log('SIDIA hapus: '.$e->getMessage());$error='Data gagal dihapus. Tidak ada perubahan yang disimpan. Periksa log server atau coba kembali.';}
    if($scope==='all')$stats=sd_total($pdo);
}
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Konfirmasi Hapus · SIDIA BAPERAN</title><link rel="icon" href="../assets/img/favicon-sidia.png"><link rel="stylesheet" href="../assets/css/admin.css?v=20261208-3"></head><body class="admin-app"><script src="../assets/js/admin_ui.js?v=20261208-3" defer></script>
<main class="container"><div class="nav-admin"><strong>Konfirmasi Penghapusan</strong><a href="<?= sidia_h($back) ?>">&larr; Kembali ke Daftar</a></div>
<section class="card delete-card"><div class="delete-symbol" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 6h18M9 6V3h6v3M6 6l1 15h10l1-15M10 10v7M14 10v7"/></svg></div>
<h2><?= $scope==='all'?'Hapus Semua Permohonan':'Hapus Permohonan Ini' ?></h2>
<p class="admin-alert alert-error"><strong>Penghapusan permanen.</strong> Data, berkas persyaratan, dan klasifikasi laporan untuk permohonan yang dipilih akan dihapus. PDF hasil penerbitan yang tidak digunakan data lain juga akan dihapus. Pastikan backup tersedia.</p>
<?php if($error):?><p class="admin-alert alert-error" role="alert"><?= sidia_h($error) ?></p><?php endif;?>
<?php if($scope==='all'): ?>
<div class="delete-summary"><strong><?= number_format((int)$stats['total'],0,',','.') ?> permohonan</strong><span>Seluruh Wilker, semua periode, dan semua status. Tidak terbatas pada filter daftar.</span></div>
<?php if((int)$stats['total']===0):?><p class="report-note">Tidak ada permohonan untuk dihapus.</p><a class="btn btn-outline" href="<?= sidia_h($back) ?>">Kembali</a>
<?php else:?><form method="POST"><input type="hidden" name="csrf" value="<?= sidia_h(sidia_csrf()) ?>"><input type="hidden" name="expected_count" value="<?= sidia_h($stats['total']) ?>"><input type="hidden" name="expected_last_id" value="<?= sidia_h($stats['last_id']) ?>">
<div class="form-group"><label for="confirm_text">Ketik HAPUS SEMUA</label><input id="confirm_text" name="confirm_text" required autocomplete="off" placeholder="HAPUS SEMUA"></div><div class="form-group"><label for="password">Password admin</label><div class="password-wrap"><input type="password" id="password" name="password" required autocomplete="current-password"><button type="button" class="password-toggle" data-target="password">Lihat</button></div></div>
<div class="report-actions"><a class="btn btn-outline" href="<?= sidia_h($back) ?>">Batal</a><button type="submit" class="btn btn-danger">Hapus Semua Data</button></div></form><?php endif;?>
<?php else: ?>
<div class="delete-summary"><strong><?= sidia_h($row['id_permohonan']) ?> &middot; <?= sidia_h($row['nama_pemohon_cargo']) ?></strong><span><?= sidia_h($row['nama_wilker']) ?> &middot; <?= sidia_h($row['status']) ?></span></div>
<form method="POST"><input type="hidden" name="csrf" value="<?= sidia_h(sidia_csrf()) ?>"><input type="hidden" name="snapshot" value="<?= sidia_h(sd_snapshot($row)) ?>"><label class="confirm-check"><input type="checkbox" required name="confirm_one" value="1"> Saya memahami bahwa permohonan ini akan dihapus permanen.</label><div class="report-actions"><a class="btn btn-outline" href="<?= sidia_h($back) ?>">Batal</a><button class="btn btn-danger" type="submit">Hapus Permohonan</button></div></form>
<?php endif;?>
</section></main></body></html>
