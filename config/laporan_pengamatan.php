<?php
require_once __DIR__.'/berkas_permohonan.php';

function sp_choices() {
    return [
        'jenis_kelamin'=>['Laki-laki','Perempuan'],
        'kebangsaan'=>['Indonesia','Yang lain'],
        'sebab_kematian'=>['Menular','Tidak Menular'],
        'kategori_tujuan'=>['Dalam Negeri','Luar Negeri']
    ];
}
function sp_labels() {
    return ['jenis_kelamin'=>'Jenis Kelamin','kebangsaan'=>'Kewarganegaraan','sebab_kematian'=>'Penyebab Kematian','kategori_tujuan'=>'Tujuan Pengiriman'];
}
function sp_wilkers() {
    return ['Bandara Syamsudin Noor','Pelabuhan Laut Kotabaru','Pelabuhan Laut Batulicin','Pelabuhan Laut Satui','Pelabuhan Laut Kintap','Pelabuhan Laut Banjarmasin','Pelabuhan Khusus Sungai'];
}
function sp_wilker_index($name) {
    $name = sidia_normalize((string)$name);
    if ($name==='bandara syamsudinnoor' || preg_match('/syams[uo]dd?in\s*noor/i',$name)) return 0;
    if (preg_match('/\bkotabaru\b/',$name)) return 1;
    if (preg_match('/\bbatulicin\b/',$name)) return 2;
    if (preg_match('/\bsatui\b/',$name)) return 3;
    if (preg_match('/\bkintap\b/',$name)) return 4;
    if ($name==='pelabuhan banjarmasin' || $name==='pelabuhan laut banjarmasin') return 5;
    if (preg_match('/\bsungai\b/',$name)) return 6;
    return null;
}
function sp_patch($pdo) {
    $version='pengamatan_20261208_1';
    if (sidia_query($pdo,'SELECT 1 FROM sidia_schema_patch WHERE patch_key=?',[$version])->fetchColumn()) return;
    sidia_lock($pdo,'schema',function() use($pdo,$version) {
        if (sidia_query($pdo,'SELECT 1 FROM sidia_schema_patch WHERE patch_key=?',[$version])->fetchColumn()) return;
        $pdo->exec("CREATE TABLE IF NOT EXISTS sidia_pengamatan_classification (
            request_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
            classification_json TEXT NOT NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        sidia_query($pdo,'INSERT INTO sidia_schema_patch(patch_key) VALUES (?)',[$version]);
    });
}
function sp_bootstrap($pdo) {
    try { sp_patch($pdo); }
    catch(Throwable $e) { error_log('SIDIA pengamatan patch: '.$e->getMessage()); http_response_code(503); exit('Pembaruan database laporan belum berhasil. Periksa hak akses CREATE dan INSERT database.'); }
}
function sp_identity($row) {
    $identity=json_decode($row['identity_json']??'',true);
    $extra=json_decode($row['classification_json']??'',true);
    $identity=is_array($identity)?$identity:[];
    if (is_array($extra)) foreach(sp_choices() as $key=>$options) {
        if (!in_array($identity[$key]??null,$options,true) && in_array($extra[$key]??null,$options,true)) $identity[$key]=$extra[$key];
    }
    return $identity;
}
// Rincian dan rekap dibangun dari baris database yang sama.
function sp_detail_headers() {
    return ['No','Wilayah Kerja','Nama Jenazah / Tgl Lahir','Jenis Kelamin','Kewarganegaraan','Jenis Angkutan',
        'Penyebab Kematian','Tujuan Pengiriman / Angkutan','Tgl Pengajuan','Tgl Berangkat','ID / Pemohon Cargo'];
}
function sp_detail_value($v) {
    return is_scalar($v) && trim((string)$v)!=='' ? trim((string)$v) : 'Belum tersedia';
}
function sp_detail_combined($items) {
    $lines=[];
    foreach($items as $label=>$v) {
        if(is_scalar($v)&&trim((string)$v)!=='') $lines[]=($label!==''?$label.': ':'').trim((string)$v);
    }
    return $lines?implode("\n",$lines):'Belum tersedia';
}
function sp_detail_values($row,$identity,$wilker) {
    $sex=($identity['jenis_kelamin']??null)==='Laki-laki'?'Pria':((($identity['jenis_kelamin']??null)==='Perempuan')?'Wanita':'Belum tersedia');
    $nationality='Belum tersedia';
    if (($identity['kebangsaan']??'')==='Indonesia') $nationality='WNI';
    if (($identity['kebangsaan']??'')==='Yang lain') $nationality=sp_detail_combined([''=>'Asing','Negara'=>$identity['kebangsaan_lain']??null]);
    $cause=in_array($identity['sebab_kematian']??null,sp_choices()['sebab_kematian'],true)?$identity['sebab_kematian']:'Belum tersedia';
    $destination=in_array($identity['kategori_tujuan']??null,sp_choices()['kategori_tujuan'],true)?$identity['kategori_tujuan']:'Belum tersedia';
    return [
        $wilker,sp_detail_combined([''=>sp_detail_value($identity['nama_jenazah']??null),'Tgl lahir'=>$identity['tanggal_lahir']??null]),$sex,$nationality,
        sp_detail_value($identity['jenis_angkutan']??null),
        sp_detail_combined(['Kategori'=>$cause,'Penyebab'=>$identity['penyebab_kematian']??null,'Tempat'=>$identity['tempat_meninggal']??null,'Fasilitas'=>$identity['fasilitas_meninggal']??null]),
        sp_detail_combined(['Kategori'=>$destination,'Tujuan'=>$identity['tujuan_jenazah']??null,'Angkutan'=>$identity['pesawat']??null]),
        sp_detail_value($row['created_at']??null),sp_detail_value($identity['tanggal_berangkat']??null),
        sp_detail_combined(['ID'=>$row['id_permohonan']??null,'Pemohon'=>$row['nama_pemohon_cargo']??null,'Cargo'=>$row['perusahaan_cargo']??null])
    ];
}
function sp_summary($rows) {
    $groups=[]; $missing=[]; $details=[]; $totals=array_fill(0,9,0);
    foreach(sp_wilkers() as $name) $groups[]=['name'=>$name,'counts'=>array_fill(0,9,0)];
    foreach($rows as $row) {
        $idx=sp_wilker_index($row['nama_wilker']??'');
        if ($idx===null) {
            $idx=7;
            if (!isset($groups[$idx])) $groups[$idx]=['name'=>'Wilayah kerja lainnya / tidak diketahui','counts'=>array_fill(0,9,0)];
        }
        $identity=sp_identity($row);
        $details[]=['group'=>$idx,'values'=>sp_detail_values($row,$identity,$idx===7?sp_detail_value($row['nama_wilker']??null):$groups[$idx]['name'])];
        $keys=sp_choices(); $incomplete=[];
        $groups[$idx]['counts'][0]++; $totals[0]++;
        // Jumlah = seluruh permohonan selesai. Kolom detail hanya menghitung data valid.
        $positions=[[1,2],[4,3],[5,6],[7,8]]; $i=0;
        foreach($keys as $key=>$options) {
            $pos=array_search($identity[$key]??null,$options,true);
            if ($pos===false) $incomplete[]=$key;
            else { $col=$positions[$i][$pos]; $groups[$idx]['counts'][$col]++; $totals[$col]++; }
            $i++;
        }
        if ($incomplete) $missing[]=['id'=>$row['id'],'code'=>$row['id_permohonan'],'wilker'=>$row['nama_wilker'],'destination'=>$identity['tujuan_jenazah']??'','keys'=>$incomplete];
    }
    usort($details,function($a,$b) {
        return ($a['group']<=>$b['group']) ?: strcasecmp($a['values'][2],$b['values'][2]) ?: strcasecmp($a['values'][1],$b['values'][1]);
    });
    return ['groups'=>$groups,'totals'=>$totals,'missing'=>$missing,'details'=>array_column($details,'values')];
}
// Samakan collation kode saat JOIN; database lama dapat memakai general_ci
// sedangkan tabel detail memakai unicode_ci. Tidak perlu mengubah struktur DB.
function sp_load($pdo,$query) {
    $query['filter_waktu']=$query['filter_waktu']??'bulan_ini';
    [$start,$end]=sidia_report_period($query);
    $sql="SELECT p.id,p.id_permohonan,p.created_at,p.nama_pemohon_cargo,p.perusahaan_cargo,w.nama_wilker,d.identity_json,c.classification_json
          FROM permohonan_jenazah p LEFT JOIN wilayah_kerja w ON w.id=p.wilayah_kerja_id
          LEFT JOIN sidia_submission_details d ON d.service='jenazah' AND d.request_code COLLATE utf8mb4_general_ci = p.id_permohonan COLLATE utf8mb4_general_ci
          LEFT JOIN sidia_pengamatan_classification c ON c.request_id=p.id
          WHERE p.status='Selesai / Diterbitkan'";
    $params=[];
    if ($start && $end) { $sql.=' AND p.created_at>=? AND p.created_at<?'; $params=[$start->format('Y-m-d H:i:s'),$end->format('Y-m-d H:i:s')]; }
    $summary=sp_summary(sidia_query($pdo,$sql.' ORDER BY p.created_at,p.id',$params)->fetchAll(PDO::FETCH_ASSOC));
    $summary['period']=sidia_period_label($start,$end);
    return $summary;
}
function sp_save($pdo,$post) {
    $id=filter_var($post['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if (!$id) return false;
    return sidia_lock($pdo,'permohonan_jenazah',function()use($pdo,$id,$post){
        $row=sidia_query($pdo,"SELECT p.status,d.identity_json,c.classification_json FROM permohonan_jenazah p
          LEFT JOIN sidia_submission_details d ON d.service='jenazah' AND d.request_code COLLATE utf8mb4_general_ci = p.id_permohonan COLLATE utf8mb4_general_ci
          LEFT JOIN sidia_pengamatan_classification c ON c.request_id=p.id WHERE p.id=?",[$id])->fetch(PDO::FETCH_ASSOC);
        if (!$row || $row['status']!=='Selesai / Diterbitkan') return false;
        $identity=sp_identity($row); $extra=json_decode($row['classification_json']??'',true);
        if (!is_array($extra)) $extra=[];
        $count=0;
        foreach(sp_choices() as $key=>$options) {
            if (in_array($identity[$key]??null,$options,true) || !isset($post[$key]) || $post[$key]==='') continue;
            if (!is_string($post[$key]) || !in_array($post[$key],$options,true)) return false;
            $extra[$key]=$post[$key]; $count++;
        }
        if (!$count) return false;
        sidia_query($pdo,'INSERT INTO sidia_pengamatan_classification(request_id,classification_json) VALUES (?,?) ON DUPLICATE KEY UPDATE classification_json=VALUES(classification_json)',[$id,json_encode($extra,JSON_UNESCAPED_UNICODE)]);
        return true;
    });
}
function sp_date() { $d=new DateTimeImmutable('today'); $m=['','Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember']; return $d->format('j').' '.$m[(int)$d->format('n')].' '.$d->format('Y'); }
function sp_notes($report) {
    $note='Dasar rekap: permohonan berstatus Selesai / Diterbitkan, berdasarkan tanggal pengajuan.';
    if(count($report['missing'])) $note.=' '.count($report['missing']).' permohonan belum lengkap klasifikasinya; jumlah kolom kategori pada rekap dapat berbeda dari total. Baris rincian tetap mencakup semua permohonan selesai.';
    return $note;
}
