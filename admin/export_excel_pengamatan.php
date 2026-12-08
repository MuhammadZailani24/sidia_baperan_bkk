<?php
require_once '../config/admin_session.php';
sidia_admin_guard();
require_once '../config/laporan_pengamatan.php';
require_once '../config/pengamatan_export.php';
sp_bootstrap($pdo);
$bytes=sp_xlsx(sp_load($pdo,$_GET));
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="Laporan_Pengamatan_Jenazah_'.date('Ymd_His').'.xlsx"');
header('Content-Length: '.strlen($bytes));
echo $bytes;
