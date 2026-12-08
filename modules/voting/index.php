<?php
// Voting petugas dinonaktifkan. URL lama tidak mengakses atau mengubah database.
http_response_code(410);
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Layanan Tidak Aktif</title></head><body><h1>Layanan tidak aktif</h1><p>Layanan ini tidak lagi tersedia.</p><a href="../../index.php">Kembali</a></body></html>
