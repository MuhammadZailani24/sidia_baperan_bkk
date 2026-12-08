<?php
require_once '../config/admin_session.php';
sidia_admin_guard();

require_once '../config/berkas_permohonan.php';
$wilker_id=sidia_admin_wilker($pdo);
$period_options=['semua'=>'Semua Data','hari_ini'=>'Hari Ini','bulan_ini'=>'Bulan Ini','tahun_ini'=>'Tahun Ini','custom'=>'Custom Tanggal'];
$_GET['filter_waktu']=$_GET['filter_waktu']??'bulan_ini';
[$start,$end]=sidia_report_period($_GET);
$filter=['wilker_id'=>$wilker_id,'filter_waktu'=>$_GET['filter_waktu']];
if ($filter['filter_waktu']==='custom') {
    $filter['tgl_mulai']=$start->format('Y-m-d');
    $filter['tgl_akhir']=$end->modify('-1 day')->format('Y-m-d');
}
$page='kelola_jenazah.php?'.http_build_query($filter);

// --- BLOK KHUSUS AJAX (AUTO REFRESH DATA SAJA) ---
if (isset($_GET['ajax'])) {
    $stmt = sidia_report($pdo,'permohonan_jenazah',$wilker_id,true);
    $data = $stmt->fetchAll();
    
    if (empty($data)) {
        echo '<tr><td colspan="4" style="text-align: center; color: #777;">Tidak ada permohonan pada periode dan wilayah kerja yang dipilih.</td></tr>';
    } else {
        foreach ($data as $row) {
            ?>
            <tr>
                <td>
                    <strong style="color: #059669; font-size: 1.1rem;"><?= htmlspecialchars($row['kode_unik']); ?></strong><br>
                    <span class="badge badge-info" style="margin-top: 5px; display: inline-block;"><?= htmlspecialchars($row['nama_wilker']); ?></span>
                </td>
                <td>
                    <strong><?= htmlspecialchars($row['nama_pemohon_cargo']); ?></strong><br>
                    <small style="color: #64748b;">Tanggal: <?= date('d/m/Y H:i', strtotime($row['created_at'])); ?></small>
                </td>
                <td>
                    <strong>Telp/HP:</strong> <?= htmlspecialchars($row['no_hp_pemohon']); ?><br>
                    <small style="color: #64748b;"><strong>Perusahaan:</strong> <?= htmlspecialchars($row['perusahaan_cargo']); ?></small>
                </td>
                <td>
                    <a class="sb-detail-link input-interaktif" href="detail_permohonan.php?<?= sidia_h(http_build_query(['service'=>'jenazah','id'=>(int)$row['id']]+$filter)) ?>">Lihat Detail &amp; Berkas Pemohon</a>
                    <form action="<?= sidia_h($page) ?>" method="POST" enctype="multipart/form-data" class="request-row-form">
                        <input type="hidden" name="id" value="<?= $row['id']; ?>">
                        <input type="hidden" name="csrf" value="<?= sidia_h(sidia_csrf()) ?>">
                        <input type="hidden" name="snapshot" value="<?= sidia_h(sidia_doc_snapshot($row)) ?>">
                        <div style="margin-bottom: 10px;">
                            <select name="status" class="input-interaktif" style="padding: 6px; font-size: 0.8rem; border-radius: 6px; width: 100%;">
                                <option value="Pending" <?= $row['status'] === 'Pending' ? 'selected' : ''; ?>>Pending</option>
                                <option value="Sedang Ditinjau" <?= $row['status'] === 'Sedang Ditinjau' ? 'selected' : ''; ?>>Sedang Ditinjau</option>
                                <option value="Selesai / Diterbitkan" <?= $row['status'] === 'Selesai / Diterbitkan' ? 'selected' : ''; ?>>Selesai / Diterbitkan</option>
                            </select>
                        </div>
                        <div style="margin-bottom: 10px;">
                            <label style="font-size: 0.75rem; color: var(--muted); display:block; margin-bottom: 3px;">Upload PDF (opsional):</label><small style="display:block;color:var(--muted);margin-bottom:5px;white-space:normal;">Status dapat diselesaikan tanpa PDF.</small>
                            <input type="file" name="file_pdf" class="input-interaktif" accept="application/pdf" style="font-size: 0.75rem; padding: 5px; width: 100%; box-sizing: border-box;">
                            <?php if (!empty($row['file_pdf'])): ?>
                                <div style="margin-top: 5px;">
                                    <a href="../assets/uploads/<?= rawurlencode(basename((string)$row['file_pdf'])); ?>" target="_blank" style="font-size: 0.75rem; color: #0ea5e9; font-weight: bold; text-decoration: none;">📄 Lihat PDF Saat Ini</a>
                                </div>
                            <?php endif; ?>
                        </div>
                        <button type="submit" class="btn btn-success input-interaktif" style="width: 100%; border-radius: 6px; padding: 8px; font-size: 0.8rem; cursor: pointer;">Simpan Perubahan</button>
                    </form>
                    <a class="btn btn-danger row-delete input-interaktif" href="hapus_permohonan.php?<?= sidia_h(http_build_query(['scope'=>'one','id'=>(int)$row['id']]+$filter)) ?>">Hapus Data</a>
                </td>
            </tr>
            <?php
        }
    }
    exit;
}
// --- AKHIR BLOK AJAX ---

if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['id'])) {
    sidia_check_csrf();
    $result=sidia_update_document($pdo,'permohonan_jenazah',$wilker_id,$_POST,$_FILES);
    // Flash per penyimpanan: hanya tampil setelah hasil dari server, bukan saat tombol diklik.
    $token=bin2hex(random_bytes(16));
    sidia_session_start();
    $notices=is_array($_SESSION['sidia_doc_notices']??null)?$_SESSION['sidia_doc_notices']:[];
    foreach($notices as $key=>$item)if(!is_array($item)||($item['expires']??0)<time())unset($notices[$key]);
    $notices[$token]=['result'=>$result,'status'=>$result==='saved'?(string)$_POST['status']:'','expires'=>time()+300];
    $_SESSION['sidia_doc_notices']=array_slice($notices,-10,null,true);
    session_write_close();
    header('Location: '.$page.'&notice='.$token,true,303);exit;
}
$notice=null;
$noticeToken=$_GET['notice']??null;
if($_SERVER['REQUEST_METHOD']==='GET'&&is_string($noticeToken)&&preg_match('/^[a-f0-9]{32}$/D',$noticeToken)){
    sidia_session_start();
    $item=$_SESSION['sidia_doc_notices'][$noticeToken]??null;
    unset($_SESSION['sidia_doc_notices'][$noticeToken]);
    session_write_close();
    if(is_array($item)&&($item['expires']??0)>=time())$notice=$item;
}
$noticeMessages=[
    'saved'=>['Berhasil Disimpan!','Perubahan permohonan berhasil disimpan.'],
    'conflict'=>['Data Sudah Berubah','Permohonan sudah berubah atau tidak tersedia. Periksa data terbaru sebelum menyimpan kembali.'],
    'upload'=>['Unggah PDF Gagal','Pastikan berkas PDF valid dan ukurannya sesuai batas server. Perubahan belum disimpan.'],
    'invalid'=>['Status Tidak Valid','Silakan pilih status permohonan yang tersedia.'],
    'error'=>['Gagal Menyimpan','Perubahan belum berhasil disimpan. Silakan coba kembali.']
];
$noticeCode=is_array($notice)&&is_string($notice['result']??null)&&isset($noticeMessages[$notice['result']])?$notice['result']:null;
?>
<!DOCTYPE html>
<html lang="id">
<head><link rel="icon" type="image/png" href="../assets/img/favicon-sidia.png?v=20261203"><link rel="shortcut icon" href="../favicon.ico?v=20261203">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kelola Izin Angkut Jenazah - Admin</title>
    <link rel="stylesheet" href="../assets/css/admin.css?v=<?= time(); ?>">
    <style>
        .filter-panel {
            background: #f8fafc;
            padding: 15px 20px;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
        }
        .filter-title {
            font-size: 0.95rem;
            font-weight: bold;
            color: #334155;
            margin: 0;
            margin-right: 10px;
        }
        .btn-unduh {
            padding: 8px 15px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-weight: bold;
            color: white;
            transition: 0.2s;
        }
        .btn-unduh-pdf { background: #0ea5e9; }
        .btn-unduh-pdf:hover { background: #0284c7; }
        .btn-unduh-excel { background: #10b981; }
        .btn-unduh-excel:hover { background: #059669; }
    </style>
    <link rel="stylesheet" href="../assets/css/berkas_permohonan.css?v=1">
</head>
<body class="admin-app">
    <script src="../assets/js/admin_ui.js?v=20261208-4" defer></script>
    <div class="container">
        <div class="nav-admin">
            <div><strong>Kelola Permohonan Izin Angkut Jenazah</strong> <span id="status-refresh" style="font-size: 0.8rem; color: #10b981; margin-left: 10px;">(🟢 Auto-Refresh Aktif)</span></div>
            <div><a href="dashboard.php">&larr; Kembali ke Dashboard</a></div>
        </div>

        <div class="card request-card">
            <h2>Daftar Permohonan Izin Angkut Jenazah</h2>
            <div class="request-toolbar">
                <div><strong>Pengelolaan data</strong><small>Filter data, periksa berkas, dan perbarui status permohonan.</small></div>
                <a href="hapus_permohonan.php?<?= sidia_h(http_build_query(['scope'=>'all']+$filter)) ?>" class="btn btn-danger">Hapus Semua Data</a>
            </div>
            
            <!-- PANEL FILTER UNDUH LAPORAN -->
            <form id="form-filter" method="GET" target="_blank" class="filter-panel">
                <p class="filter-title">Laporan Data Permohonan</p>
                
                <select name="filter_waktu" id="filter_waktu" class="input-interaktif" style="padding: 8px; border-radius: 5px; border: 1px solid #cbd5e1;" onchange="toggleCustomDate()">
                    <?php foreach($period_options as $key=>$label): ?><option value="<?= $key ?>" <?= $filter['filter_waktu']===$key?'selected':'' ?>><?= sidia_h($label) ?></option><?php endforeach; ?>
                </select>
                <label for="download-wilker">Wilker Unduhan:</label>
                <select id="download-wilker" name="wilker_id" class="input-interaktif"><?php sidia_options($pdo,$wilker_id,true); ?></select>

                <div id="custom-date" class="report-dates" style="display:none;">
                    <input type="date" name="tgl_mulai" value="<?= sidia_h($filter['tgl_mulai']??'') ?>" aria-label="Tanggal awal unduhan" class="input-interaktif" style="padding: 8px; border-radius: 5px; border: 1px solid #cbd5e1;">
                    <span style="font-size: 0.9rem; color: #64748b;">s/d</span>
                    <input type="date" name="tgl_akhir" value="<?= sidia_h($filter['tgl_akhir']??'') ?>" aria-label="Tanggal akhir unduhan" class="input-interaktif" style="padding: 8px; border-radius: 5px; border: 1px solid #cbd5e1;">
                </div>

                <div class="report-actions">
                    <button type="button" onclick="submitUnduh('pdf')" class="btn-unduh btn-unduh-pdf input-interaktif">📄 Unduh PDF</button>
                    <button type="button" onclick="submitUnduh('excel')" class="btn-unduh btn-unduh-excel input-interaktif">📊 Unduh Excel</button>
                </div>
            </form>
            <div class="report-actions report-link"><a class="btn btn-primary" href="laporan_pengamatan.php">Laporan Pengamatan Pengangkutan/Pengiriman Jenazah</a></div>
            <form method="GET" id="list-filter" class="filter-panel list-filter-panel">
                <p class="filter-title">Filter Data Permohonan</p>
                <div class="list-filter-fields">
                    <label>Wilayah Kerja<select name="wilker_id" id="data-wilker"><?php sidia_options($pdo,$wilker_id,true); ?></select></label>
                    <label>Periode<select name="filter_waktu" id="list-period"><?php foreach($period_options as $key=>$label): ?><option value="<?= $key ?>" <?= $filter['filter_waktu']===$key?'selected':'' ?>><?= sidia_h($label) ?></option><?php endforeach; ?></select></label>
                    <div class="list-filter-dates" id="list-dates" <?= $filter['filter_waktu']==='custom'?'':'hidden' ?>>
                        <label>Tanggal Awal<input type="date" name="tgl_mulai" value="<?= sidia_h($filter['tgl_mulai']??'') ?>"></label>
                        <label>Tanggal Akhir<input type="date" name="tgl_akhir" value="<?= sidia_h($filter['tgl_akhir']??'') ?>"></label>
                    </div>
                    <button class="btn btn-primary" type="submit">Tampilkan</button>
                </div>
                <small class="list-period-label">Periode data: <?= sidia_h(sidia_period_label($start,$end)) ?></small>
            </form>
            <?php if($noticeCode):
                [$noticeTitle,$noticeDescription]=$noticeMessages[$noticeCode];
                $noticeSuccess=$noticeCode==='saved';
                $noticeStatus=$noticeSuccess&&in_array($notice['status']??null,['Pending','Sedang Ditinjau','Selesai / Diterbitkan'],true)?$notice['status']:'';
            ?>
            <div id="status-notice-fallback" class="admin-alert <?= $noticeSuccess?'alert-success':'alert-error' ?>" role="status">
                <strong><?= sidia_h($noticeTitle) ?></strong> <?= sidia_h($noticeDescription) ?>
                <?php if($noticeStatus): ?> Status: <strong><?= sidia_h($noticeStatus) ?></strong><?php endif;?>
            </div>
            <dialog id="status-notice" class="status-notice-dialog <?= $noticeSuccess?'notice-success':'notice-error' ?>" aria-labelledby="status-notice-title" aria-describedby="status-notice-description">
                <div class="status-notice-body">
                    <div class="status-notice-icon" aria-hidden="true">
                        <?php if($noticeSuccess): ?><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 4 4L19 6"/></svg>
                        <?php else: ?><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round"><path d="M12 5v9M12 18h.01"/></svg><?php endif;?>
                    </div>
                    <p class="status-notice-kicker"><?= $noticeSuccess?'PEMBARUAN PERMOHONAN':'PEMBARUAN BELUM BERHASIL' ?></p>
                    <h3 id="status-notice-title"><?= sidia_h($noticeTitle) ?></h3>
                    <p id="status-notice-description"><?= sidia_h($noticeDescription) ?></p>
                    <?php if($noticeStatus): ?><div class="status-notice-label"><span>Status saat ini</span><strong><?= sidia_h($noticeStatus) ?></strong></div><?php endif;?>
                    <form method="dialog"><button type="submit" class="btn btn-primary status-notice-button" autofocus>OK, Mengerti</button></form>
                </div>
            </dialog>
            <?php else: sidia_doc_message(); endif; ?>
            <?php if(($_GET['msg']??'')==='delete_ok'): ?><p class="admin-alert <?= ((int)($_GET['cleanup']??0))>0?'alert-error':'alert-success' ?>" role="status"><?= (int)($_GET['deleted']??0) ?> permohonan berhasil dihapus. <?= ((int)($_GET['cleanup']??0))>0?'Sebagian PDF fisik perlu diperiksa pada server.':'' ?></p><?php endif; ?>

            <div style="overflow-x: auto;">
                <table class="table" style="min-width: 800px;">
                    <thead>
                        <tr>
                            <th>Kode & Wilker</th>
                            <th>Pemohon (Cargo)</th>
                            <th>Kontak & Perusahaan</th>
                            <th style="width: 220px;">Status & Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="data-tabel">
                        <!-- Data akan di-load oleh AJAX di sini -->
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- SCRIPT AJAX AUTO REFRESH & FILTER -->
    <script>
        // --- LOGIKA FILTER TANGGAL ---
        function toggleCustomDate() {
            var filter = document.getElementById('filter_waktu').value;
            var customDiv = document.getElementById('custom-date');
            if (filter === 'custom') {
                customDiv.style.display = 'flex';
            } else {
                customDiv.style.display = 'none';
            }
        }

        function submitUnduh(jenis) {
            var form = document.getElementById('form-filter');
            if (jenis === 'pdf') {
                form.action = 'cetak_laporan_jenazah.php';
            } else if (jenis === 'excel') {
                form.action = 'export_excel_jenazah.php';
            }
            if (document.getElementById('filter_waktu').value === 'custom') {
                const start=form.elements.tgl_mulai.value, end=form.elements.tgl_akhir.value;
                if (!start || !end || start > end) { alert('Lengkapi rentang tanggal yang valid.'); return; }
            }
            form.submit();
        }

        toggleCustomDate();
        const listPeriod=document.getElementById('list-period'), listDates=document.getElementById('list-dates');
        const listInputs=listDates.querySelectorAll('input');
        function syncListDates(){
            const custom=listPeriod.value==='custom'; listDates.hidden=!custom;
            listInputs.forEach(x=>{x.disabled=!custom;x.required=custom;});
            listInputs[1].setCustomValidity(custom&&listInputs[0].value&&listInputs[1].value&&listInputs[0].value>listInputs[1].value?'Tanggal akhir harus sama atau setelah tanggal awal.':'');
        }
        listPeriod.addEventListener('change',syncListDates);
        listInputs.forEach(x=>x.addEventListener('change',syncListDates));syncListDates();

        // --- LOGIKA AJAX AUTO REFRESH ---
        let isEditing = false;
        let rowChanged = false;
        document.addEventListener('change', e => { if(e.target.closest('#data-tabel')) { rowChanged=true; isEditing=true; } });
        const statusRefresh = document.getElementById('status-refresh');

        document.addEventListener('focusin', function(e) {
            if(e.target.classList.contains('input-interaktif')) {
                isEditing = true;
                statusRefresh.innerHTML = '(⏸️ Interaksi Aktif...)';
                statusRefresh.style.color = '#f59e0b';
            }
        });

        document.addEventListener('focusout', function(e) {
            setTimeout(() => {
                let fileInputs = document.querySelectorAll('input[type="file"]');
                let hasFile = false;
                fileInputs.forEach(input => { if(input.files.length > 0) hasFile = true; });
                
                let filterFocused = document.activeElement && document.activeElement.classList.contains('input-interaktif');
                
                if (!rowChanged && !hasFile && !filterFocused) {
                    isEditing = false;
                    statusRefresh.innerHTML = '(🟢 Auto-Refresh Aktif)';
                    statusRefresh.style.color = '#10b981';
                }
            }, 500);
        });

        function muatData() {
            if(isEditing) return; 
            
            var xhr = new XMLHttpRequest();
            xhr.open('GET', <?= json_encode($page.'&ajax=1',JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) ?>, true);
            xhr.onload = function() {
                if (this.status == 200 && !isEditing) {
                    document.getElementById('data-tabel').innerHTML = this.responseText;
                }
            }
            xhr.send();
        }

        muatData();
        setInterval(muatData, 4000); 
    </script>
</body>
</html>