<?php
require_once __DIR__.'/laporan_pengamatan.php';

// Hanya tabel InnoDB agar penghapusan seluruh relasi dapat dibatalkan bila gagal.
function sd_check_engines($pdo) {
    $names=['permohonan_jenazah','sidia_submission_details','sidia_submission_files','sidia_submission_chunks','sidia_pengamatan_classification','sidia_jenazah_deleted_codes'];
    $rows=sidia_query($pdo,'SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('.implode(',',array_fill(0,count($names),'?')).')',$names)->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach($names as $name) if(strcasecmp($rows[$name]??'','InnoDB')!==0) throw new DomainException('Penghapusan dibatalkan: tabel terkait harus memakai InnoDB agar aman.');
}
function sd_total($pdo) {
    return sidia_query($pdo,'SELECT COUNT(*) AS total, COALESCE(MAX(id),0) AS last_id FROM permohonan_jenazah')->fetch(PDO::FETCH_ASSOC);
}
function sd_snapshot($row) {
    return hash('sha256',json_encode([(string)$row['id'],(string)$row['id_permohonan'],(string)$row['kode_unik'],(string)$row['status'],(string)($row['file_pdf']??'')]));
}
function sd_remove_orphan_pdfs($pdo,$names) {
    $warnings=0;
    // Arsip clearance lama tetap dipertahankan, termasuk PDF yang dipakai bersama.
    try {
        $clearance=(bool)sidia_query($pdo,"SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='permohonan_clearance'")->fetchColumn();
        foreach(array_unique($names) as $name) {
            if(!is_string($name)||$name===''||$name!==basename(str_replace('\\','/',$name))||strtolower(pathinfo($name,PATHINFO_EXTENSION))!=='pdf')continue;
            $path=__DIR__.'/../assets/uploads/'.$name;
            if(!is_file($path)||is_link($path))continue;
            if(sidia_query($pdo,'SELECT 1 FROM permohonan_jenazah WHERE file_pdf=? LIMIT 1',[$name])->fetchColumn())continue;
            if($clearance && sidia_query($pdo,'SELECT 1 FROM permohonan_clearance WHERE file_pdf=? LIMIT 1',[$name])->fetchColumn())continue;
            if(!@unlink($path))$warnings++;
        }
    } catch(Throwable $e){error_log('SIDIA cleanup PDF: '.$e->getMessage());$warnings++;}
    return $warnings;
}
function sd_delete($pdo,$scope,$id,$wid,$post) {
    sp_bootstrap($pdo);
    sd_check_engines($pdo);
    return sidia_lock($pdo,'permohonan_jenazah',function()use($pdo,$scope,$id,$wid,$post){
        $pdfs=[];
        $pdo->beginTransaction();
        try{
            if($scope==='all'){
                $rows=sidia_query($pdo,'SELECT id,id_permohonan,kode_unik,file_pdf,status,wilayah_kerja_id FROM permohonan_jenazah ORDER BY id FOR UPDATE')->fetchAll(PDO::FETCH_ASSOC);
                $count=count($rows);$last=$count?(string)$rows[$count-1]['id']:'0';
                if((string)$count!==($post['expected_count']??null)||$last!==($post['expected_last_id']??null))throw new DomainException('Data berubah sejak konfirmasi. Buka ulang halaman dan periksa jumlah data.');
            }else{
                $r=sidia_query($pdo,'SELECT id,id_permohonan,kode_unik,file_pdf,status,wilayah_kerja_id FROM permohonan_jenazah WHERE id=? FOR UPDATE',[$id])->fetch(PDO::FETCH_ASSOC);
                if(!$r||($wid && (int)$r['wilayah_kerja_id']!==$wid)||!is_string($post['snapshot']??null)||!hash_equals(sd_snapshot($r),$post['snapshot']))throw new DomainException('Permohonan tidak tersedia atau sudah berubah. Buka ulang halaman.');
                $rows=[$r];$count=1;
            }
            if(!$rows){$pdo->rollBack();return ['count'=>0,'warnings'=>0];}
            $tomb=$pdo->prepare('INSERT INTO sidia_jenazah_deleted_codes(request_code,tracking_hash) VALUES (?,?) ON DUPLICATE KEY UPDATE tracking_hash=VALUES(tracking_hash)');
            $chunks=$pdo->prepare("DELETE c FROM sidia_submission_chunks c INNER JOIN sidia_submission_files f ON f.id=c.file_id WHERE f.service='jenazah' AND f.request_code=?");
            $files=$pdo->prepare("DELETE FROM sidia_submission_files WHERE service='jenazah' AND request_code=?");
            $details=$pdo->prepare("DELETE FROM sidia_submission_details WHERE service='jenazah' AND request_code=?");
            $classes=$pdo->prepare('DELETE FROM sidia_pengamatan_classification WHERE request_id=?');
            $parent=$pdo->prepare('DELETE FROM permohonan_jenazah WHERE id=?');
            foreach($rows as $row){
                // Data lama dengan kode ganda tidak boleh menyebabkan dokumen milik baris lain terhapus.
                if($scope!=='all' && sidia_query($pdo,'SELECT 1 FROM permohonan_jenazah WHERE id_permohonan=? AND id<>? LIMIT 1',[$row['id_permohonan'],$row['id']])->fetchColumn())throw new DomainException('Kode permohonan ganda ditemukan. Hubungi pengelola database sebelum menghapus data.');
                $tomb->execute([$row['id_permohonan'],hash('sha256',strtoupper((string)$row['kode_unik']))]);
                $chunks->execute([$row['id_permohonan']]);$files->execute([$row['id_permohonan']]);$details->execute([$row['id_permohonan']]);
                $classes->execute([$row['id']]);$parent->execute([$row['id']]);
                if($parent->rowCount()!==1)throw new RuntimeException('Permohonan berubah saat penghapusan.');
                if(!empty($row['file_pdf']))$pdfs[]=(string)$row['file_pdf'];
            }
            $pdo->commit();
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
        return ['count'=>$count,'warnings'=>sd_remove_orphan_pdfs($pdo,$pdfs)];
    });
}
