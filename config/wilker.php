<?php
// Bootstrap tambahan: konfigurasi/kredensial asli tetap digunakan.
require_once __DIR__ . '/database.php';
date_default_timezone_set('Asia/Makassar');

function sidia_h($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function sidia_query($pdo, $sql, $params = []) {
    $stmt = $pdo->prepare($sql); $stmt->execute($params); return $stmt;
}
function sidia_lock($pdo, $scope, callable $work) {
    $key = 'sidia:' . sha1($pdo->query('SELECT DATABASE()')->fetchColumn() . ':' . $scope);
    if ((int)sidia_query($pdo, 'SELECT GET_LOCK(?, 10)', [$key])->fetchColumn() !== 1) {
        throw new RuntimeException('Sistem sedang sibuk. Silakan coba kembali.');
    }
    try { return $work(); }
    finally { sidia_query($pdo, 'SELECT RELEASE_LOCK(?)', [$key]); }
}
// Empat Wilker aktif; nama lama hanya dipakai untuk mengenali data saat migrasi.
function sidia_names() { return ['Pelabuhan Banjarmasin','Bandara Syamsudinnoor','Bandara/Pelabuhan Kotabaru','Bandara/Pelabuhan Batulicin']; }
function sidia_normalize($name) {
    $name = strtolower(trim(preg_replace('/^(wilayah\s+kerja|wilker)\s+/i', '', trim($name))));
    $name = trim(preg_replace('/\s+/', ' ', $name));
    $name = preg_replace('/\s*\/\s*/', '/', $name);
    if (in_array($name, ['induk','banjarmasin','pelabuhan banjarmasin'], true)) return 'pelabuhan banjarmasin';
    if (preg_match('/^(?:bsn(?:\s*\(.*\))?|(?:bandara\s+)?syams[uo]dd?in\s*noor(?:\s*\(bsn\))?)$/i', $name)) return 'bandara syamsudinnoor';
    if (preg_match('/^(?:(?:bandara\/pelabuhan|pelabuhan\/bandara|bandara|pelabuhan)\s+)?(kotabaru|batulicin)$/', $name, $m)) return 'bandara/pelabuhan '.$m[1];
    return $name;
}
function sidia_wilkers($pdo) {
    $rows = $pdo->query('SELECT id, nama_wilker FROM wilayah_kerja ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $result = [];
    foreach (sidia_names() as $name) {
        foreach ($rows as $row) {
            if ($row['nama_wilker'] === $name) {
                $result[(int)$row['id']] = ['id'=>(int)$row['id'], 'nama_wilker'=>$name];
                break;
            }
        }
    }
    return $result;
}
// Tetap pakai ID Induk lama untuk identitas voting lama.
function sidia_induk($pdo) {
    foreach (sidia_wilkers($pdo) as $row) if ($row['nama_wilker'] === 'Pelabuhan Banjarmasin') return $row['id'];
    throw new RuntimeException('Wilker Pelabuhan Banjarmasin tidak ditemukan.');
}
function sidia_patch($pdo) {
    $version = 'wilker_empat_20261203_1';
    try {
        if (sidia_query($pdo, 'SELECT 1 FROM sidia_schema_patch WHERE patch_key=?', [$version])->fetchColumn()) return;
    } catch (PDOException $e) { if ($e->getCode() !== '42S02') throw $e; }
    sidia_lock($pdo, 'schema', function () use ($pdo, $version) {
        $pdo->exec('CREATE TABLE IF NOT EXISTS sidia_schema_patch (patch_key VARCHAR(100) PRIMARY KEY, applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');
        if (sidia_query($pdo, 'SELECT 1 FROM sidia_schema_patch WHERE patch_key=?', [$version])->fetchColumn()) return;
        $rows = $pdo->query('SELECT id, nama_wilker FROM wilayah_kerja ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        // Jangan menghapus atau menggabungkan ID: relasi permohonan, antrian,
        // petugas, voting dan arsip Clearance In harus tetap utuh.
        // Bila ada nama ganda, pertahankan ID lama yang lain sebagai arsip.
        $pdo->beginTransaction();
        try {
            foreach (sidia_names() as $name) {
                $matches = array_values(array_filter($rows, function ($row) use ($name) {
                    return sidia_normalize($row['nama_wilker']) === strtolower($name);
                }));
                $chosen = null;
                foreach ($matches as $row) if ($row['nama_wilker'] === $name) { $chosen = $row; break; }
                if (!$chosen && $matches) $chosen = $matches[0];
                if (!$chosen) {
                    sidia_query($pdo, 'INSERT INTO wilayah_kerja (nama_wilker) VALUES (?)', [$name]);
                } elseif ($chosen['nama_wilker'] !== $name) {
                    sidia_query($pdo, 'UPDATE wilayah_kerja SET nama_wilker=? WHERE id=?', [$name, $chosen['id']]);
                }
                if (count($matches)>1) error_log('SIDIA: beberapa ID cocok dengan '.$name.'; ID lain dipertahankan sebagai arsip, tanpa penggabungan otomatis.');
            }
            $pdo->commit();
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
        if (count(sidia_wilkers($pdo)) !== 4) throw new RuntimeException('Empat Wilker aktif belum tersedia.');
        $induk = sidia_induk($pdo);
        foreach (['petugas'] as $table) {
            $column = $pdo->query("SHOW COLUMNS FROM `$table` LIKE 'wilayah_kerja_id'")->fetch();
            if (!$column) $pdo->exec("ALTER TABLE `$table` ADD COLUMN wilayah_kerja_id INT NOT NULL DEFAULT $induk");
            $pdo->exec("UPDATE `$table` SET wilayah_kerja_id=$induk WHERE wilayah_kerja_id IS NULL OR wilayah_kerja_id=0");
        }
        sidia_query($pdo, 'INSERT INTO sidia_schema_patch (patch_key) VALUES (?)', [$version]);
    });
}
try { sidia_patch($pdo); }
catch (Throwable $e) { error_log('SIDIA auto patch: '.$e->getMessage()); http_response_code(503); exit('Auto patch database belum berhasil. Periksa log PHP dan hak akses database (CREATE/ALTER/INSERT/UPDATE).'); }

function sidia_get_wilker($pdo, $value, $allowAll=false) {
    $id = filter_var($value, FILTER_VALIDATE_INT);
    if ($allowAll && ($value === null || $value === '' || $value === '0' || $value === 0)) return 0;
    $rows = sidia_wilkers($pdo);
    if ($id !== false && isset($rows[$id])) return (int)$id;
    return null;
}
function sidia_options($pdo, $selected=0, $all=false) {
    if ($all) echo '<option value="0"'.($selected===0?' selected':'').'>Semua Wilker</option>';
    foreach (sidia_wilkers($pdo) as $row) echo '<option value="'.$row['id'].'"'.($selected===$row['id']?' selected':'').'>'.sidia_h($row['nama_wilker']).'</option>';
}
function sidia_public_wilker($pdo, $service, $target) {
    $id = sidia_get_wilker($pdo, $_GET['wilker_id'] ?? null);
    if ($id !== null) return sidia_wilkers($pdo)[$id];
    if (isset($_GET['ajax']) || $_SERVER['REQUEST_METHOD']==='POST') { http_response_code(400); exit('Pilih wilayah kerja yang valid.'); }
    ?>
    <!doctype html><html lang="id"><head><link rel="icon" type="image/png" href="../../assets/img/favicon-sidia.png?v=20261203"><link rel="shortcut icon" href="../../favicon.ico?v=20261203"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Pilih Wilayah Kerja</title><link rel="stylesheet" href="../../assets/css/jenazah.css"></head><body>
    <script>try {if(localStorage.getItem('sidia_theme')==='dark') document.body.classList.add('dark-mode');}catch(e){}</script>
    <div class="container"><div class="card"><h2><?= sidia_h($service) ?></h2><p class="wilker-note">Silakan pilih wilayah kerja tujuan layanan Anda:</p><div class="wilker-grid">
    <?php foreach(sidia_wilkers($pdo) as $row): ?><a class="wilker-card" href="<?= sidia_h($target) ?>?wilker_id=<?= $row['id'] ?>"><?= sidia_h($row['nama_wilker']) ?></a><?php endforeach; ?>
    </div><div class="back-wrap"><a class="btn-back" href="../../index.php">&larr; Kembali ke Beranda</a></div></div></div></body></html>
    <?php exit;
}
function sidia_admin_wilker($pdo, $all=true) {
    $id = sidia_get_wilker($pdo, $_GET['wilker_id'] ?? ($all ? '0' : sidia_induk($pdo)), $all);
    if ($id === null) { http_response_code(400); exit('Wilayah kerja tidak valid.'); }
    return $id;
}
function sidia_filter_form($pdo, $selected, $all=true) { ?>
    <form method="GET" class="filter-panel" style="background:#f1f5f5;padding:15px 20px;border:1px solid #d3e1e2;border-radius:8px;margin:0 0 20px;display:flex;gap:12px;align-items:center;flex-wrap:wrap;">
        <label for="data-wilker" style="font-weight:700;color:#334155;">Filter Data:</label>
        <select id="data-wilker" name="wilker_id" style="flex:1;min-width:160px;padding:10px;border:1px solid #cbd5e1;border-radius:6px;" onchange="this.form.submit()"><?php sidia_options($pdo,$selected,$all); ?></select>
        <button type="submit" style="background:#0a6b67;color:white;padding:10px 16px;border:0;border-radius:6px;cursor:pointer;">Tampilkan</button>
    </form><?php }
function sidia_report_period($query) {
        $now = new DateTimeImmutable('today'); $start=$end=null;
        switch ($query['filter_waktu'] ?? 'semua') {
            case 'semua': break;
            case 'hari_ini': $start=$now; $end=$now->modify('+1 day'); break;
            case 'bulan_ini': $start=$now->modify('first day of this month'); $end=$start->modify('+1 month'); break;
            case 'tahun_ini': $start=$now->setDate((int)$now->format('Y'),1,1); $end=$start->modify('+1 year'); break;
            case 'custom':
                $a=$query['tgl_mulai']??''; $b=$query['tgl_akhir']??'';
                $start=is_string($a)?DateTimeImmutable::createFromFormat('!Y-m-d',$a):false;
                $last=is_string($b)?DateTimeImmutable::createFromFormat('!Y-m-d',$b):false;
                if (!$start || !$last || $start->format('Y-m-d')!==$a || $last->format('Y-m-d')!==$b || $start>$last) { http_response_code(400); exit('Rentang tanggal tidak valid.'); }
                $end=$last->modify('+1 day'); break;
            default: http_response_code(400); exit('Filter waktu tidak valid.');
        }
        return [$start,$end];
}
function sidia_period_label($start,$end) {
    if (!$start || !$end) return 'SEMUA DATA';
    $months=['','Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    $fmt=function($d) use($months) {return $d->format('j').' '.$months[(int)$d->format('n')].' '.$d->format('Y');};
    if ($start->modify('+1 day') == $end) return 'HARI: '.$fmt($start);
    if ($start->format('d')==='01' && $start->modify('+1 month') == $end) return 'BULAN: '.strtoupper($months[(int)$start->format('n')]).' '.$start->format('Y');
    if ($start->format('m-d')==='01-01' && $start->modify('+1 year') == $end) return 'TAHUN: '.$start->format('Y');
    return 'PERIODE: '.$fmt($start).' s/d '.$fmt($end->modify('-1 day'));
}
function sidia_report($pdo, $table, $wilkerId, $dateFilter=false) {
    if (!in_array($table,['permohonan_jenazah'],true)) throw new InvalidArgumentException('Tabel tidak valid');
    $where=[]; $params=[];
    if ($wilkerId) { $where[]='p.wilayah_kerja_id=?'; $params[]=$wilkerId; }
    if ($dateFilter) {
        [$start,$end]=sidia_report_period($_GET);
        if ($start && $end) { $where[]='p.created_at>=? AND p.created_at<?'; $params[]=$start->format('Y-m-d H:i:s'); $params[]=$end->format('Y-m-d H:i:s'); }
    }
    return sidia_query($pdo,"SELECT p.*, w.nama_wilker FROM `$table` p LEFT JOIN wilayah_kerja w ON p.wilayah_kerja_id=w.id".($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY p.created_at DESC, p.id DESC',$params);
}
function sidia_next_request($pdo,$table,$prefix) {
    if (!in_array($table,['permohonan_jenazah'],true)) throw new InvalidArgumentException('Tabel tidak valid');
    $max=sidia_query($pdo,"SELECT MAX(CAST(SUBSTRING(id_permohonan, ?) AS UNSIGNED)) FROM `$table` WHERE id_permohonan LIKE ?",[strlen($prefix)+1,$prefix.'%'])->fetchColumn();
    $deletedMax=sidia_query($pdo,"SELECT MAX(CAST(SUBSTRING(request_code, ?) AS UNSIGNED)) FROM sidia_jenazah_deleted_codes WHERE request_code LIKE ?",[strlen($prefix)+1,$prefix.'%'])->fetchColumn();
    return $prefix.str_pad((string)(max((int)$max,(int)$deletedMax)+1),3,'0',STR_PAD_LEFT);
}
function sidia_doc_snapshot($row) { return hash('sha256',json_encode([(string)$row['status'],(string)($row['file_pdf']??'')])); }
function sidia_update_document($pdo,$table,$wid,$post,$files) {
    if (!in_array($table,['permohonan_jenazah'],true)) throw new InvalidArgumentException('Tabel tidak valid');
    $status=$post['status']??''; $id=(int)($post['id']??0);
    if (!in_array($status,['Pending','Sedang Ditinjau','Selesai / Diterbitkan'],true)) return 'invalid';
    // PDF hasil penerbitan bersifat opsional; status selesai tidak bergantung pada unggahan.
    $newFile=null; $dir=__DIR__.'/../assets/uploads/';
    $file=$files['file_pdf']??null;
    if ($file && $file['error']!==UPLOAD_ERR_NO_FILE) {
        if ($file['error']!==UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) || (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name'])!=='application/pdf') return 'upload';
        if (!is_dir($dir) && !mkdir($dir,0755,true) && !is_dir($dir)) return 'upload';
        $newFile=bin2hex(random_bytes(16)).'.pdf';
        if (!move_uploaded_file($file['tmp_name'],$dir.$newFile)) return 'upload';
    }
    try {
        $pdo->beginTransaction();
        $row=sidia_query($pdo,"SELECT id,status,file_pdf,wilayah_kerja_id FROM `$table` WHERE id=? FOR UPDATE",[$id])->fetch();
        if (!$row || ($wid && (int)$row['wilayah_kerja_id']!==$wid) || !is_string($post['snapshot']??null) || !hash_equals(sidia_doc_snapshot($row),$post['snapshot'])) {
            $pdo->rollBack(); if($newFile) unlink($dir.$newFile); return 'conflict';
        }
        // Compare-and-swap juga melindungi tabel lama yang belum menggunakan InnoDB.
        if ($newFile || $status!==$row['status']) {
            $stmt=sidia_query($pdo,"UPDATE `$table` SET status=?, file_pdf=? WHERE id=? AND status <=> ? AND file_pdf <=> ?",[$status,$newFile??$row['file_pdf'],$id,$row['status'],$row['file_pdf']]);
            if ($stmt->rowCount()!==1) { $pdo->rollBack(); if($newFile) unlink($dir.$newFile); return 'conflict'; }
        }
        $pdo->commit(); return 'saved';
    } catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); if($newFile && is_file($dir.$newFile))unlink($dir.$newFile); error_log('SIDIA update: '.$e->getMessage()); return 'error'; }
}
function sidia_doc_message() {
    $messages=['saved'=>'Perubahan berhasil disimpan.','conflict'=>'Data telah berubah atau tidak tersedia. Muat ulang dan periksa data terbaru sebelum menyimpan kembali.','upload'=>'Upload gagal. Pastikan berkas PDF valid dan ukuran sesuai batas server.','invalid'=>'Status tidak valid.','error'=>'Perubahan gagal disimpan. Silakan coba kembali.'];
    $key=$_GET['msg']??''; if(is_string($key)&&isset($messages[$key])) echo '<p role="status" style="padding:12px;border:1px solid #cbd5e1;border-radius:6px;">'.sidia_h($messages[$key]).'</p>';
}
