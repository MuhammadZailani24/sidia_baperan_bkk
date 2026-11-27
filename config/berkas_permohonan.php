<?php
// Penyimpanan persyaratan pemohon terpisah dari PDF hasil penerbitan.
require_once __DIR__ . '/wilker.php';

function sb_patch($pdo) {
    $version = 'submission_documents_20261127_1';
    if (sidia_query($pdo, 'SELECT 1 FROM sidia_schema_patch WHERE patch_key=?', [$version])->fetchColumn()) return;
    sidia_lock($pdo, 'schema', function () use ($pdo, $version) {
        if (sidia_query($pdo, 'SELECT 1 FROM sidia_schema_patch WHERE patch_key=?', [$version])->fetchColumn()) return;
        $pdo->exec("CREATE TABLE IF NOT EXISTS sidia_submission_details (
            service VARCHAR(16) NOT NULL, request_code VARCHAR(100) NOT NULL,
            identity_json TEXT NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY(service,request_code)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS sidia_submission_files (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, service VARCHAR(16) NOT NULL,
            request_code VARCHAR(100) NOT NULL, document_key VARCHAR(64) NOT NULL,
            original_name VARCHAR(255) NOT NULL, mime_type VARCHAR(80) NOT NULL,
            size_bytes INT UNSIGNED NOT NULL,
            UNIQUE KEY sidia_document_unique(service,request_code,document_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS sidia_submission_chunks (
            file_id BIGINT UNSIGNED NOT NULL, chunk_no INT UNSIGNED NOT NULL,
            payload MEDIUMBLOB NOT NULL, PRIMARY KEY(file_id,chunk_no),
            FOREIGN KEY(file_id) REFERENCES sidia_submission_files(id) ON DELETE CASCADE
        ) ENGINE=InnoDB");
        sidia_query($pdo, 'INSERT INTO sidia_schema_patch(patch_key) VALUES (?)', [$version]);
    });
}
try { sb_patch($pdo); } catch (Throwable $e) { error_log('SIDIA berkas patch: '.$e->getMessage()); http_response_code(503); exit('Pembaruan database berkas belum berhasil. Periksa hak akses CREATE dan INSERT database.'); }

function sb_docs($service) {
    if ($service === 'clearance') return [
        'mdh'=>['Maritime Declaration Health (MDH)','Tanggal_MDH_Nama Kapal'],
        'crew_list'=>['Crew List','Tanggal_CL_Nama Kapal'],
        'sscec'=>['SSCEC','Tanggal_SSCEC_Nama Kapal'],
        'sp3k'=>['SP3K','Tanggal_SP3K_Nama Kapal'],
        'phqc'=>['PHQC Pelabuhan Sebelumnya','Tanggal_PHQC_Nama Kapal'],
    ];
    if ($service === 'jenazah') return [
        'surat_permohonan'=>['Surat Permohonan'],
        'surat_kematian'=>['Surat Kematian dari RS/PKM/Klinik'],
        'surat_nonmenular'=>['Surat Keterangan Bukan Penyakit Menular dari RS/PKM/Klinik'],
        'surat_kepolisian'=>['Surat Keterangan Kematian dari Kepolisian'],
        'surat_pengawetan'=>['Surat Keterangan Pengawetan Jenazah dengan Formalin dari RS'],
        'surat_pengepakan'=>['Surat Keterangan Pengepakan Jenazah'],
        'identitas_jenazah'=>['FC Identitas Jenazah (KTP/SIM/KK/Kartu Pelajar)'],
        'ktp_pendamping'=>['FC KTP Pendamping Jenazah (apabila ada keluarga/pendamping)'],
        'foto_peti'=>['Foto Peti Pengepakan Jenazah'],
    ];
    throw new InvalidArgumentException('Layanan tidak valid.');
}
function sb_fields() {
    // key => label, tipe, wajib, pilihan atau contoh
    return [
        'nama_jenazah'=>['Identitas Jenazah/Kerangka/Abu (Nama)','text',true],
        'jenis_angkutan'=>['Untuk Mengangkut','select',true,['Jenazah','Kerangka Jenazah','Abu Jenazah']],
        'jenis_kelamin'=>['Jenis Kelamin','select',true,['Laki-laki','Perempuan']],
        'tanggal_lahir'=>['Tanggal Lahir','date',true],
        'kebangsaan'=>['Kebangsaan','select',true,['Indonesia','Yang lain']],
        'kebangsaan_lain'=>['Kebangsaan Lainnya','text',false],
        'alamat_domisili'=>['Alamat Domisili / Alamat Terakhir','textarea',true],
        'fasilitas_meninggal'=>['Tempat Meninggal (RS/PKM/Klinik)','text',true,'Contoh: RSUD Ratu Zalecha Martapura'],
        'sebab_kematian'=>['Sebab Kematian','select',true,['Menular','Tidak Menular']],
        'tujuan_jenazah'=>['Jenazah Akan Dibawa ke','text',true,'Contoh: Surabaya - Bandara Juanda'],
        'pesawat'=>['Dibawa Menggunakan Pesawat','text',true,'Contoh: Lion Air - JT318'],
        'tanggal_berangkat'=>['Tanggal Jenazah Diberangkatkan','date',true],
        'nama_pendamping'=>['Nama Keluarga/Pendamping','text',false],
        'hp_pendamping'=>['No Handphone Keluarga/Pendamping','tel',false],
        'tempat_meninggal'=>['Tempat Meninggal','text',true],
        'penyebab_kematian'=>['Penyebab Kematian','textarea',true],
    ];
}
function sb_old($key) { return is_string($_POST[$key]??null) ? trim($_POST[$key]) : ''; }
function sb_has_companion($data) { return !empty($data['nama_pendamping']) || !empty($data['hp_pendamping']); }
function sb_required($service,$key,$data) { return $service !== 'jenazah' || $key !== 'ktp_pendamping' || sb_has_companion($data); }
function sb_validate_identity() {
    $data=[];
    foreach (sb_fields() as $key=>$field) {
        [$label,$type,$required]=$field;
        $value=sb_old($key);
        if ($key==='kebangsaan_lain') $required=sb_old('kebangsaan')==='Yang lain';
        if ($key==='kebangsaan_lain' && !$required) $value='';
        if ($required && $value==='') throw new DomainException($label.' wajib diisi.');
        if (strlen($value)>($type==='textarea'?4000:1000) || !preg_match('//u',$value)) throw new DomainException($label.' tidak valid atau terlalu panjang.');
        if ($value!=='' && $type==='select' && !in_array($value,$field[3],true)) throw new DomainException($label.' tidak valid.');
        if ($value!=='' && $type==='date') {
            $d=DateTimeImmutable::createFromFormat('!Y-m-d',$value);
            if (!$d || $d->format('Y-m-d')!==$value) throw new DomainException($label.' tidak valid.');
        }
        $data[$key]=$value;
    }
    return $data;
}
function sb_validate_base($service) {
    $required=$service==='clearance'?['email_pemohon','tanggal_kedatangan','jam_kedatangan','keagenan_pelayaran','nama_petugas_keagenan','nama_kapal','besar_kapal_grt','jumlah_abk','tanggal_terbit_sscec','tanggal_terbit_sp3k','pelabuhan_asal','posisi_kapal']:['email_pemohon','nama_pemohon_cargo','no_hp_pemohon','perusahaan_cargo'];
    foreach ($required as $k) if (sb_old($k)==='') throw new DomainException('Lengkapi data pemohon dan data layanan yang wajib diisi.');
    if (!filter_var(sb_old('email_pemohon'),FILTER_VALIDATE_EMAIL) || !preg_match('/@gmail\.com$/i',sb_old('email_pemohon'))) throw new DomainException('Masukkan alamat Gmail yang valid.');
    if ($service==='clearance') {
        foreach (['tanggal_kedatangan','tanggal_terbit_sscec','tanggal_terbit_sp3k'] as $k) {
            $v=sb_old($k); $date=DateTimeImmutable::createFromFormat('!Y-m-d',$v);
            if (!$date || $date->format('Y-m-d')!==$v) throw new DomainException('Tanggal dokumen atau kedatangan tidak valid.');
        }
        if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/',sb_old('jam_kedatangan'))) throw new DomainException('Jam kedatangan tidak valid.');
        foreach (['pelabuhan_asal','posisi_kapal'] as $k) if (sb_old($k)==='Yang lain' && sb_old($k.'_lain')==='') throw new DomainException('Isi pilihan Yang lain untuk pelabuhan asal/posisi kapal.');
        foreach (['jumlah_abk','jumlah_penumpang'] as $k) if (sb_old($k)!=='' && filter_var(sb_old($k),FILTER_VALIDATE_INT,['options'=>['min_range'=>0]])===false) throw new DomainException('Jumlah ABK/penumpang harus berupa bilangan bulat nonnegatif.');
    }
}
function sb_validate_uploads($service,$data) {
    $max=($service==='clearance'?10:1)*1024*1024;
    $allowed=['application/pdf','image/jpeg','image/png','image/webp'];
    $files=[]; $finfo=new finfo(FILEINFO_MIME_TYPE);
    foreach (sb_docs($service) as $key=>$doc) {
        $f=$_FILES['doc_'.$key]??null;
        if (!$f || ($f['error']??null)===UPLOAD_ERR_NO_FILE) {
            if (sb_required($service,$key,$data)) throw new DomainException($doc[0].' wajib diunggah.');
            continue;
        }
        if (!is_array($f) || !is_int($f['error']??null) || $f['error']!==UPLOAD_ERR_OK || !is_string($f['tmp_name']??null) || !is_uploaded_file($f['tmp_name'])) throw new DomainException('Unggah '.$doc[0].' gagal. Periksa ukuran berkas dan konfigurasi server.');
        $size=filesize($f['tmp_name']);
        if (!$size || $size>$max) throw new DomainException($doc[0].' harus berukuran maksimal '.($max/1048576).' MB dan tidak kosong.');
        $mime=$finfo->file($f['tmp_name']);
        if (!in_array($mime,$allowed,true) || ($mime!=='application/pdf' && !@getimagesize($f['tmp_name']))) throw new DomainException($doc[0].' harus berupa PDF, JPG, PNG, atau WebP yang valid.');
        $name=basename(str_replace('\\','/',(string)$f['name']));
        $name=preg_replace('/[\x00-\x1f\x7f]/','',$name);
        if (!preg_match('//u',$name) || strlen($name)>250 || $name==='') $name=$key.'.'.(['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime]);
        $files[$key]=['path'=>$f['tmp_name'],'name'=>$name,'mime'=>$mime,'size'=>$size];
    }
    return $files;
}
// Panggil dalam transaksi sebelum INSERT permohonan utama. BLOB dipotong 256 KiB
// agar tidak bergantung pada max_allowed_packet untuk unggahan berukuran besar.
function sb_store($pdo,$service,$code,$data,$files) {
    if (!$pdo->inTransaction()) throw new LogicException('Transaksi diperlukan.');
    sidia_query($pdo,'INSERT INTO sidia_submission_details(service,request_code,identity_json) VALUES(?,?,?)',[$service,$code,json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
    $meta=$pdo->prepare('INSERT INTO sidia_submission_files(service,request_code,document_key,original_name,mime_type,size_bytes) VALUES(?,?,?,?,?,?)');
    $chunk=$pdo->prepare('INSERT INTO sidia_submission_chunks(file_id,chunk_no,payload) VALUES(?,?,?)');
    foreach ($files as $key=>$file) {
        $meta->execute([$service,$code,$key,$file['name'],$file['mime'],$file['size']]);
        $id=$pdo->lastInsertId(); $fp=fopen($file['path'],'rb');
        if (!$fp) throw new RuntimeException('Berkas tidak terbaca.');
        try {
            $n=0; $total=0;
            while (!feof($fp)) {
                $bytes=fread($fp,262144);
                if ($bytes===false) throw new RuntimeException('Pembacaan berkas gagal.');
                if ($bytes==='') { if (!feof($fp)) throw new RuntimeException('Pembacaan berkas terhenti.'); break; }
                $chunk->bindValue(1,$id); $chunk->bindValue(2,$n++,PDO::PARAM_INT); $chunk->bindValue(3,$bytes,PDO::PARAM_LOB); $chunk->execute(); $total+=strlen($bytes);
            }
            if ($total!==$file['size']) throw new RuntimeException('Ukuran berkas berubah.');
        } finally { fclose($fp); }
    }
}
function sb_render_fields() {
    $sections=['nama_jenazah'=>'Identitas Jenazah','tujuan_jenazah'=>'Rencana Pengangkutan','nama_pendamping'=>'Keluarga / Pendamping','tempat_meninggal'=>'Keterangan Kematian'];
    foreach (sb_fields() as $key=>$field) {
        [$label,$type,$required]=$field;
        if (isset($sections[$key])) echo '<h3 class="sb-section">'.sidia_h($sections[$key]).'</h3>';
        $value=sb_old($key); $conditional=$key==='kebangsaan_lain';
        echo '<div class="form-group"'.($conditional?' id="sb-nationality-other"':'').'><label for="'.$key.'">'.sidia_h($label).($required||$conditional?' <span class="required">*</span>':'').'</label>';
        if ($type==='select') {
            echo '<select class="sb-control" id="'.$key.'" name="'.$key.'" required><option value="">Pilih '.sidia_h($label).'</option>';
            foreach ($field[3] as $option) echo '<option'.($value===$option?' selected':'').' value="'.sidia_h($option).'">'.sidia_h($option).'</option>';
            echo '</select>';
        } elseif ($type==='textarea') {
            echo '<textarea class="sb-control" id="'.$key.'" name="'.$key.'" rows="3" maxlength="1000"'.($required?' required':'').'>'.sidia_h($value).'</textarea>';
        } else {
            if (isset($field[3])) echo '<span class="help-text">'.sidia_h($field[3]).'</span>';
            echo '<input class="sb-control" id="'.$key.'" name="'.$key.'" type="'.$type.'" value="'.sidia_h($value).'" maxlength="250"'.($required?' required':'').'>';
        }
        echo '</div>';
    }
}
function sb_render_uploads($service) {
    $max=$service==='clearance'?10:1;
    echo '<h3 class="sb-section">'.($service==='clearance'?'Dokumen Kekarantinaan Kesehatan':'Upload Berkas Persyaratan').'</h3><p class="sb-muted">Unggah satu file per persyaratan. PDF, JPG, PNG atau WebP, maksimal '.$max.' MB per file. Pastikan dokumen terbaca dengan jelas.</p><div class="sb-upload-grid">';
    foreach (sb_docs($service) as $key=>$doc) {
        $conditional=$service==='jenazah'&&$key==='ktp_pendamping'; $id='doc_'.$key;
        echo '<div class="sb-upload"><label for="'.$id.'">'.sidia_h($doc[0]).($conditional?' <span class="required" id="sb-companion-star" hidden>*</span>':' <span class="required">*</span>').'</label><small>Format nama: '.sidia_h($doc[1]??'Tanggal Jenazah Berangkat_Nama Jenazah').'</small><input id="'.$id.'" name="'.$id.'" type="file" accept="application/pdf,image/jpeg,image/png,image/webp" data-max="'.($max*1048576).'"'.($conditional?'':' required').'>';
        if ($conditional) echo '<small>Wajib apabila terdapat keluarga/pendamping.</small>';
        echo '</div>';
    }
    echo '</div><p class="sb-muted">Berkas persyaratan hanya dapat diakses oleh admin yang telah login.</p>';
}
