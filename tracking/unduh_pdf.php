<?php
require_once '../config/wilker.php';
$kode = is_string($_POST['kode_unik'] ?? null) ? trim($_POST['kode_unik']) : '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $kode !== '') {
    $row = sidia_query($pdo, 'SELECT status,file_pdf FROM permohonan_jenazah WHERE kode_unik=?', [$kode])->fetch(PDO::FETCH_ASSOC);
    if ($row && $row['status'] === 'Selesai / Diterbitkan' && !empty($row['file_pdf'])) {
        $name = basename(str_replace('\\','/',(string)$row['file_pdf']));
        $path = __DIR__.'/../assets/uploads/'.$name;
        if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'pdf' && is_file($path) && is_readable($path)) {
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="'.preg_replace('/[^a-zA-Z0-9_.-]/','_', $name).'"');
            header('Content-Length: '.filesize($path));
            header('Cache-Control: no-store');
            header('X-Content-Type-Options: nosniff');
            readfile($path); exit;
        }
    }
}
// Kembali ke hasil pelacakan yang sama, tanpa menaruh kode unik di URL.
if ($kode !== '') {
    require_once '../config/admin_session.php';
    sidia_session_start();
    $_SESSION['sidia_tracking_retry']=$kode;
    session_write_close();
}
header('Location: result.php?jenis=jenazah', true, 303); exit;
