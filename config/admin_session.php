<?php
// Sesi PHP per browser/perangkat, bukan satu sesi global untuk satu akun.
function sidia_session_start() {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        ini_set('session.use_strict_mode','1');
        session_start(['cookie_httponly'=>true,'cookie_samesite'=>'Lax','cookie_secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off']);
    }
}
function sidia_admin_guard() {
    sidia_session_start();
    if (empty($_SESSION['admin_logged'])) { session_write_close(); if(isset($_GET['ajax'])) {http_response_code(401); exit('Sesi berakhir.');} header('Location: index.php'); exit; }
    if (empty($_SESSION['sidia_csrf'])) $_SESSION['sidia_csrf']=bin2hex(random_bytes(32));
    session_write_close(); // polling tidak mengunci request lain dari sesi ini
    header('Cache-Control: no-store');
}
function sidia_csrf() { return $_SESSION['sidia_csrf'] ?? ''; }
function sidia_check_csrf() {
    if ($_SERVER['REQUEST_METHOD']!=='POST' || !is_string($_POST['csrf']??null) || !sidia_csrf() || !hash_equals(sidia_csrf(),$_POST['csrf'])) { http_response_code(403); exit('Sesi/form tidak valid. Muat ulang halaman.'); }
}
