<?php
require_once '../config/admin_session.php';
sidia_admin_guard();
require_once '../config/laporan_pengamatan.php';
require_once '../config/pengamatan_export.php';
sp_bootstrap($pdo);
$bytes=sp_pdf(sp_load($pdo,$_GET));
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="Laporan_Pengamatan_Jenazah_'.date('Ymd_His').'.pdf"');
header('Content-Length: '.strlen($bytes));
echo $bytes;
