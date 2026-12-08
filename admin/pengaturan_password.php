<?php
require_once '../config/admin_session.php';
sidia_admin_guard();
require_once '../config/wilker.php';
$error='';
$account=sidia_admin_account($pdo);
if(!$account){header('Location: logout.php');exit;}
if($_SERVER['REQUEST_METHOD']==='POST'){
    sidia_check_csrf();
    $old=is_string($_POST['password_lama']??null)?trim($_POST['password_lama']):'';
    $new=is_string($_POST['password_baru']??null)?$_POST['password_baru']:'';
    $confirm=is_string($_POST['konfirmasi']??null)?$_POST['konfirmasi']:'';
    if(!password_verify($old,$account['password']))$error='Password lama tidak sesuai.';
    elseif(strlen($new)<8||strlen($new)>72||trim($new)!==$new||strpos($new,"\0")!==false)$error='Password baru minimal 8 dan maksimal 72 byte, tanpa spasi di awal/akhir.';
    elseif($new!==$confirm)$error='Konfirmasi password baru tidak sama.';
    elseif(password_verify($new,$account['password']))$error='Gunakan password baru yang berbeda dari password lama.';
    else{
        try{
            $hash=password_hash($new,PASSWORD_DEFAULT);
            $stmt=sidia_query($pdo,'UPDATE admin SET password=? WHERE username=? AND BINARY password=BINARY ?',[$hash,$account['username'],$account['password']]);
            if($stmt->rowCount()!==1)throw new RuntimeException('Akun berubah. Silakan login kembali.');
            sidia_session_start();session_regenerate_id(true);
            $_SESSION['admin_auth_stamp']=sidia_admin_stamp($hash);$_SESSION['sidia_csrf']=bin2hex(random_bytes(32));
            session_write_close();header('Location: pengaturan_password.php?msg=saved',true,303);exit;
        }catch(Throwable $e){error_log('SIDIA password: '.$e->getMessage());$error='Password belum berhasil diubah. Silakan coba kembali.';}
    }
}
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Pengaturan Password · SIDIA BAPERAN</title><link rel="icon" href="../assets/img/favicon-sidia.png"><link rel="stylesheet" href="../assets/css/admin.css?v=20261208-3"></head><body class="admin-app">
<script src="../assets/js/admin_ui.js?v=20261208-3" defer></script>
<main class="container"><div class="nav-admin"><strong>Pengaturan Akun Administrator</strong><a href="dashboard.php">&larr; Kembali ke Dashboard</a></div>
<div class="account-layout">
<section class="card account-info"><div class="account-avatar"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0116 0v2"/></svg></div><p class="admin-kicker">AKUN AKTIF</p><h3><?= sidia_h($account['nama_lengkap']) ?></h3><p><?= sidia_h($account['username']) ?></p><span class="role-pill">Administrator</span><hr><p>Gunakan password yang kuat dan tidak dipakai pada layanan lain. Perubahan password akan mengakhiri sesi admin lainnya.</p></section>
<section class="card account-form"><h2>Atur Ulang Password</h2><p class="report-note">Verifikasi password lama untuk menjaga keamanan akun Anda.</p>
<?php if($error):?><p role="alert" class="admin-alert alert-error"><?= sidia_h($error) ?></p><?php elseif(($_GET['msg']??'')==='saved'):?><p role="status" class="admin-alert alert-success">Password berhasil diperbarui. Gunakan password baru saat login berikutnya.</p><?php endif;?>
<form method="POST"><input type="hidden" name="csrf" value="<?= sidia_h(sidia_csrf()) ?>">
<?php foreach(['password_lama'=>['Password lama','current-password'],'password_baru'=>['Password baru','new-password'],'konfirmasi'=>['Konfirmasi password baru','new-password']] as $key=>$field): ?>
<div class="form-group"><label for="<?= $key ?>"><?= $field[0] ?></label><div class="password-wrap"><input type="password" name="<?= $key ?>" id="<?= $key ?>" autocomplete="<?= $field[1] ?>" required <?= $key!=='password_lama'?'minlength="8" maxlength="72"':'' ?>><button type="button" class="password-toggle" data-target="<?= $key ?>" aria-pressed="false">Lihat</button></div></div>
<?php endforeach;?><small class="admin-hint">Minimal 8 karakter. Gunakan kombinasi yang sulit ditebak.</small>
<div class="report-actions account-actions"><a class="btn btn-outline" href="dashboard.php">Batal</a><button class="btn btn-primary" type="submit">Simpan Password Baru</button></div></form></section>
</div></main></body></html>
