<?php
require_once '../config/admin_session.php';
sidia_session_start();
require_once '../config/wilker.php';
header('Cache-Control: no-store');
if (!empty($_SESSION['admin_logged']) && is_string($_SESSION['admin_auth_stamp']??null)) {
    $account=sidia_admin_account($pdo);
    if($account&&hash_equals(sidia_admin_stamp($account['password']),$_SESSION['admin_auth_stamp'])){session_write_close();header('Location: dashboard.php');exit;}
}
unset($_SESSION['admin_logged'],$_SESSION['admin_username'],$_SESSION['admin_nama'],$_SESSION['admin_auth_stamp'],$_SESSION['sidia_csrf']);
if(empty($_SESSION['sidia_login_csrf']))$_SESSION['sidia_login_csrf']=bin2hex(random_bytes(32));
$error='';$username='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    $username=is_string($_POST['username']??null)?trim($_POST['username']):'';
    $password=is_string($_POST['password']??null)?trim($_POST['password']):'';
    if(!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['sidia_login_csrf'],$_POST['csrf']))$error='Sesi login telah berakhir. Silakan coba lagi.';
    else{
        $admin=sidia_query($pdo,'SELECT username,nama_lengkap,password FROM admin WHERE username=? LIMIT 1',[$username])->fetch(PDO::FETCH_ASSOC);
        if($admin&&password_verify($password,$admin['password'])){
            session_regenerate_id(true);
            $_SESSION['sidia_csrf']=bin2hex(random_bytes(32));
            $_SESSION['admin_logged']=true;
            $_SESSION['admin_username']=$admin['username'];
            $_SESSION['admin_nama']=$admin['nama_lengkap'];
            $_SESSION['admin_auth_stamp']=sidia_admin_stamp($admin['password']);
            unset($_SESSION['sidia_login_csrf']);
            session_write_close();header('Location: dashboard.php');exit;
        }
        $error='Username atau password salah. Silakan coba kembali.';
    }
}
?>
<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Login Administrator · SIDIA BAPERAN</title><link rel="icon" href="../assets/img/favicon-sidia.png"><link rel="stylesheet" href="../assets/css/admin.css?v=20261208-3"></head>
<body class="admin-login">
<main class="login-shell">
    <section class="login-identity">
        <div class="login-brand"><img src="../assets/img/logo_sidia_baperan.webp" alt="Logo SIDIA BAPERAN"><span>SIDIA<br><b>BAPERAN</b></span></div>
        <div class="login-presentation">
            <span class="login-eyebrow"><span></span> PORTAL PELAYANAN ADMINISTRATOR</span>
            <h1>Pelayanan terkelola,<br>lebih mudah.</h1>
            <p>Sistem Informasi Digital Administrasi Balai Kekarantinaan Kesehatan Kelas I Banjarmasin.</p>
            <div class="login-feature"><span>01</span> Pengelolaan permohonan</div>
            <div class="login-feature"><span>02</span> Laporan dan pengamatan</div>
            <div class="login-feature"><span>03</span> Monitoring pelayanan</div>
        </div>
        <div class="login-agency"><img src="../assets/img/logo_bkkside2.webp" alt="Logo Balai"><img src="../assets/img/logo_karantina.webp" alt="Logo Karantina"><span>Balai Kekarantinaan Kesehatan<br>Kelas I Banjarmasin</span></div>
    </section>
    <section class="login-main">
        <a class="login-back" href="../index.php">&larr; Kembali ke beranda</a>
        <div class="login-form-wrap">
            <div class="login-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="4" y="10" width="16" height="11" rx="3"/><path d="M8 10V7a4 4 0 018 0v3M12 14v3"/></svg></div>
            <p class="login-kicker">SELAMAT DATANG KEMBALI</p>
            <h2>Masuk administrator</h2><p class="login-description">Gunakan akun admin Anda untuk mengakses panel SIDIA BAPERAN.</p>
            <?php if($error):?><p class="admin-alert alert-error" role="alert"><?= sidia_h($error) ?></p><?php endif;?>
            <form method="POST">
                <input type="hidden" name="csrf" value="<?= sidia_h($_SESSION['sidia_login_csrf']) ?>">
                <div class="form-group"><label for="username">Username</label><input id="username" name="username" type="text" autocomplete="username" value="<?= sidia_h($username) ?>" required placeholder="Masukkan username"></div>
                <div class="form-group"><label for="password">Password</label><div class="password-wrap"><input id="password" name="password" type="password" autocomplete="current-password" required placeholder="Masukkan password"><button type="button" class="password-toggle" data-target="password" aria-pressed="false">Lihat</button></div></div>
                <button type="submit" class="btn btn-primary login-submit">Masuk Dashboard <span aria-hidden="true">&rarr;</span></button>
            </form>
            <p class="login-help">Akses terbatas untuk administrator yang berwenang.</p>
        </div>
        <footer class="login-footer">&copy; <?= date('Y') ?> SIDIA BAPERAN · BKK Kelas I Banjarmasin</footer>
    </section>
</main>
<script src="../assets/js/admin_ui.js?v=20261208-3" defer></script>
</body></html>
