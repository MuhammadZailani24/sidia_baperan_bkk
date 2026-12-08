<?php
// Sesi admin per browser, dengan validasi akun dan pencabutan sesi setelah ganti password.
function sidia_session_start() {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        ini_set('session.use_strict_mode','1');
        session_start(['cookie_httponly'=>true,'cookie_samesite'=>'Lax','cookie_secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off']);
    }
}
function sidia_admin_account($pdo) {
    $username=$_SESSION['admin_username']??null;
    if (!is_string($username) || $username==='') return false;
    $stmt=$pdo->prepare('SELECT username,nama_lengkap,password FROM admin WHERE username=? LIMIT 1');
    $stmt->execute([$username]);return $stmt->fetch(PDO::FETCH_ASSOC);
}
function sidia_admin_stamp($hash) {return hash('sha256',(string)$hash);}
function sidia_admin_deny() {
    unset($_SESSION['admin_logged'],$_SESSION['admin_username'],$_SESSION['admin_nama'],$_SESSION['admin_auth_stamp'],$_SESSION['sidia_csrf']);
    session_write_close();
    if(isset($_GET['ajax'])) {http_response_code(401);exit('Sesi berakhir.');}
    header('Location: index.php');exit;
}
function sidia_admin_guard() {
    sidia_session_start();
    if (empty($_SESSION['admin_logged']) || !is_string($_SESSION['admin_auth_stamp']??null)) sidia_admin_deny();
    // Global PDO tetap tersedia untuk file admin yang memakai require_once berikutnya.
    global $pdo;
    require_once __DIR__.'/database.php';
    $account=sidia_admin_account($pdo);
    if (!$account || !hash_equals(sidia_admin_stamp($account['password']),$_SESSION['admin_auth_stamp'])) sidia_admin_deny();
    if (empty($_SESSION['sidia_csrf'])) $_SESSION['sidia_csrf']=bin2hex(random_bytes(32));
    session_write_close();
    header('Cache-Control: no-store');
}
function sidia_csrf() { return $_SESSION['sidia_csrf'] ?? ''; }
function sidia_check_csrf() {
    if ($_SERVER['REQUEST_METHOD']!=='POST' || !is_string($_POST['csrf']??null) || !sidia_csrf() || !hash_equals(sidia_csrf(),$_POST['csrf'])) { http_response_code(403); exit('Sesi/form tidak valid. Muat ulang halaman.'); }
}
