<?php
require_once '../config/admin_session.php';
sidia_admin_guard();
require_once '../config/berkas_permohonan.php';
$service=$_GET['service']??'';
$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$fileId=filter_var($_GET['file']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if(!in_array($service,['clearance','jenazah'],true)||!$id||!$fileId){http_response_code(400);exit('Berkas tidak valid.');}
$table=$service==='clearance'?'permohonan_clearance':'permohonan_jenazah';
// Samakan charset dan collation saat JOIN tanpa mengubah struktur atau data tabel lama.
$f=sidia_query($pdo,"SELECT f.id,f.document_key,f.original_name,f.mime_type,f.size_bytes FROM sidia_submission_files f JOIN `$table` p ON CONVERT(p.id_permohonan USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(f.request_code USING utf8mb4) COLLATE utf8mb4_unicode_ci WHERE p.id=? AND f.service=? AND f.id=?",[$id,$service,$fileId])->fetch(PDO::FETCH_ASSOC);
$extensions=['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
if(!$f||!isset($extensions[$f['mime_type']])){http_response_code(404);exit('Berkas tidak ditemukan.');}
// Periksa jumlah byte sebelum mengirim header; hanya admin yang telah login dapat membaca BLOB.
$bytes=sidia_query($pdo,'SELECT COALESCE(SUM(OCTET_LENGTH(payload)),0) FROM sidia_submission_chunks WHERE file_id=?',[$fileId])->fetchColumn();
if((int)$bytes!==(int)$f['size_bytes']){http_response_code(500);exit('Berkas tidak lengkap. Hubungi admin sistem.');}
$ext=$extensions[$f['mime_type']];
$name=pathinfo($f['original_name'],PATHINFO_FILENAME).'.'.$ext;
$fallback=preg_replace('/[^A-Za-z0-9_-]/','_', $f['document_key']).'.'.$ext;
$mode=($_GET['download']??'')==='1'?'attachment':'inline';
header('Content-Type: '.$f['mime_type']);
header('Content-Disposition: '.$mode.'; filename="'.$fallback.'"; filename*=UTF-8\'\''.rawurlencode($name));
header('X-Content-Type-Options: nosniff');header('X-Frame-Options: DENY');header('Referrer-Policy: no-referrer');header('Cache-Control: private, no-store, max-age=0');
header('Content-Length: '.$bytes);
$stmt=$pdo->prepare('SELECT payload FROM sidia_submission_chunks WHERE file_id=? AND chunk_no=?');
for($n=0;$n<(int)ceil($bytes/262144);$n++){$stmt->execute([$fileId,$n]);$chunk=$stmt->fetchColumn();if(is_resource($chunk))fpassthru($chunk);else echo $chunk;$stmt->closeCursor();}
exit;
