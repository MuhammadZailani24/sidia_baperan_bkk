<?php
require_once '../config/admin_session.php';
sidia_admin_guard();

require_once '../config/berkas_permohonan.php';
$wilker_id=sidia_admin_wilker($pdo);
$page='kelola_clearance.php?wilker_id='.$wilker_id;

// --- BLOK KHUSUS AJAX (AUTO REFRESH DATA SAJA) ---
if (isset($_GET['ajax'])) {
    $stmt = sidia_report($pdo,'permohonan_clearance',$wilker_id);
    $data = $stmt->fetchAll();
    
    if (empty($data)) {
        echo '<tr><td colspan="5" style="text-align: center; color: #777;">Belum ada permohonan masuk.</td></tr>';
    } else {
        foreach ($data as $row) {
            ?>
            <tr>
                <td>
                    <strong style="color: #059669; font-size: 1.1rem;"><?= htmlspecialchars($row['kode_unik']); ?></strong><br>
                    <span class="badge badge-info" style="margin-top: 5px; display: inline-block;"><?= htmlspecialchars($row['nama_wilker']); ?></span>
                </td>
                <td>
                    <strong><?= htmlspecialchars($row['keagenan_pelayaran']); ?></strong><br>
                    <small style="color: #64748b;">Petugas: <?= htmlspecialchars($row['nama_petugas_keagenan']); ?></small>
                </td>
                <td>
                    <strong><?= htmlspecialchars($row['nama_kapal']); ?></strong><br>
                    <span class="badge badge-warning" style="margin-top: 3px; display: inline-block; font-size: 0.7rem;"><?= htmlspecialchars($row['besar_kapal_grt']); ?> GRT</span><br>
                    <small style="color: #64748b;">ABK: <?= $row['jumlah_abk']; ?> | Pnp: <?= $row['jumlah_penumpang']; ?></small>
                </td>
                <td style="line-height: 1.4;">
                    <small><strong>Tiba:</strong> <?= date('d/m/Y', strtotime($row['tanggal_kedatangan'])); ?> (<?= date('H:i', strtotime($row['jam_kedatangan'])); ?>)</small><br>
                    <small><strong>Asal:</strong> <?= htmlspecialchars($row['pelabuhan_asal']); ?></small><br>
                    <small><strong>Posisi:</strong> <?= htmlspecialchars($row['posisi_kapal']); ?></small><br>
                    <small><strong>SSCEC:</strong> <?= date('d/m/Y', strtotime($row['tanggal_terbit_sscec'])); ?></small> | 
                    <small><strong>SP3K:</strong> <?= date('d/m/Y', strtotime($row['tanggal_terbit_sp3k'])); ?></small>
                </td>
                <td>
                    <a class="sb-detail-link input-interaktif" href="detail_permohonan.php?service=clearance&amp;id=<?= (int)$row['id'] ?>&amp;wilker_id=<?= (int)$wilker_id ?>">Lihat Detail &amp; Berkas Pemohon</a>
                    <form action="<?= sidia_h($page) ?>" method="POST" enctype="multipart/form-data" style="background: #f8fafc; padding: 12px; border-radius: 8px; border: 1px solid #e2e8f0;">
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
                            <label style="font-size: 0.75rem; color: #475569; display:block; margin-bottom: 3px;">Upload PDF:</label>
                            <input type="file" name="file_pdf" class="input-interaktif" accept="application/pdf" style="font-size: 0.75rem; padding: 5px; width: 100%; box-sizing: border-box;">
                            <?php if (!empty($row['file_pdf'])): ?>
                                <div style="margin-top: 5px;">
                                    <a href="../assets/uploads/<?= rawurlencode(basename((string)$row['file_pdf'])); ?>" target="_blank" style="font-size: 0.75rem; color: #0ea5e9; font-weight: bold; text-decoration: none;">📄 Lihat PDF Saat Ini</a>
                                </div>
                            <?php endif; ?>
                        </div>
                        <button type="submit" class="btn btn-success input-interaktif" style="width: 100%; border-radius: 6px; padding: 8px; font-size: 0.8rem; cursor: pointer;">Simpan Perubahan</button>
                    </form>
                </td>
            </tr>
            <?php
        }
    }
    exit; // Berhenti di sini agar HTML layout tidak ikut ter-load saat AJAX
}
// --- AKHIR BLOK AJAX ---

// Proses update status dan upload PDF (Normal)
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['id'])) {
    sidia_check_csrf();
    $result=sidia_update_document($pdo,'permohonan_clearance',$wilker_id,$_POST,$_FILES);
    header('Location: '.$page.'&msg='.$result); exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Kelola Clearance In - Admin</title>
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
<body>
    <div class="container">
        <div class="nav-admin">
            <div><strong>Kelola Permohonan Clearance In</strong> <span id="status-refresh" style="font-size: 0.8rem; color: #10b981; margin-left: 10px;">(🟢 Auto-Refresh Aktif)</span></div>
            <div><a href="dashboard.php">&larr; Kembali ke Dashboard</a></div>
        </div>

        <div class="card" style="padding: 30px;">
            <h2>Daftar Permohonan Clearance In</h2>
            
            <!-- PANEL FILTER UNDUH LAPORAN -->
            <form id="form-filter" method="GET" target="_blank" class="filter-panel">
                <p class="filter-title">Filter Unduhan:</p>
                
                <select name="filter_waktu" id="filter_waktu" class="input-interaktif" style="padding: 8px; border-radius: 5px; border: 1px solid #cbd5e1;" onchange="toggleCustomDate()">
                    <option value="semua">Semua Data</option>
                    <option value="hari_ini">Hari Ini</option>
                    <option value="bulan_ini">Bulan Ini</option>
                    <option value="tahun_ini">Tahun Ini</option>
                    <option value="custom">Custom Tanggal</option>
                </select>
                <label for="download-wilker">Wilker Unduhan:</label>
                <select id="download-wilker" name="wilker_id" class="input-interaktif"><?php sidia_options($pdo,$wilker_id,true); ?></select>

                <div id="custom-date" style="display: none; align-items: center; gap: 8px;">
                    <input type="date" name="tgl_mulai" class="input-interaktif" style="padding: 8px; border-radius: 5px; border: 1px solid #cbd5e1;">
                    <span style="font-size: 0.9rem; color: #64748b;">s/d</span>
                    <input type="date" name="tgl_akhir" class="input-interaktif" style="padding: 8px; border-radius: 5px; border: 1px solid #cbd5e1;">
                </div>

                <div style="margin-left: auto; display: flex; gap: 10px;">
                    <button type="button" onclick="submitUnduh('pdf')" class="btn-unduh btn-unduh-pdf input-interaktif">📄 Unduh PDF</button>
                    <button type="button" onclick="submitUnduh('excel')" class="btn-unduh btn-unduh-excel input-interaktif">📊 Unduh Excel</button>
                </div>
            </form>
            <?php sidia_filter_form($pdo,$wilker_id); sidia_doc_message(); ?>

            <div style="overflow-x: auto;">
                <table class="table" style="min-width: 900px;">
                    <thead>
                        <tr>
                            <th>Kode & Wilker</th>
                            <th>Keagenan & Petugas</th>
                            <th>Data Kapal</th>
                            <th>Rincian Pelayaran & Dokumen</th>
                            <th style="width: 200px;">Status & Aksi</th>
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
                form.action = 'cetak_laporan_clearance.php';
            } else if (jenis === 'excel') {
                form.action = 'export_excel_clearance.php';
            }
            if (document.getElementById('filter_waktu').value === 'custom') {
                const start=form.elements.tgl_mulai.value, end=form.elements.tgl_akhir.value;
                if (!start || !end || start > end) { alert('Lengkapi rentang tanggal yang valid.'); return; }
            }
            form.submit();
        }

        // --- LOGIKA AJAX AUTO REFRESH ---
        let isEditing = false;
        let rowChanged = false;
        document.addEventListener('change', e => { if(e.target.closest('#data-tabel')) { rowChanged=true; isEditing=true; } });
        const statusRefresh = document.getElementById('status-refresh');

        // Hentikan refresh jika admin sedang mengklik/fokus pada form tabel atau form filter
        document.addEventListener('focusin', function(e) {
            if(e.target.classList.contains('input-interaktif')) {
                isEditing = true;
                statusRefresh.innerHTML = '(⏸️ Interaksi Aktif...)';
                statusRefresh.style.color = '#f59e0b';
            }
        });

        // Lanjutkan refresh setelah admin selesai
        document.addEventListener('focusout', function(e) {
            setTimeout(() => {
                let fileInputs = document.querySelectorAll('input[type="file"]');
                let hasFile = false;
                fileInputs.forEach(input => { if(input.files.length > 0) hasFile = true; });
                
                // Cek juga jika dropdown filter sedang fokus
                let filterFocused = document.activeElement && document.activeElement.classList.contains('input-interaktif');
                
                if (!rowChanged && !hasFile && !filterFocused) {
                    isEditing = false;
                    statusRefresh.innerHTML = '(🟢 Auto-Refresh Aktif)';
                    statusRefresh.style.color = '#10b981';
                }
            }, 500);
        });

        function muatData() {
            if(isEditing) return; // Lewati refresh jika sedang mengedit/memfilter
            
            var xhr = new XMLHttpRequest();
            xhr.open('GET', '<?= sidia_h($page) ?>&ajax=1', true);
            xhr.onload = function() {
                if (this.status == 200 && !isEditing) {
                    document.getElementById('data-tabel').innerHTML = this.responseText;
                }
            }
            xhr.send();
        }

        // Jalankan pertama kali saat halaman dibuka
        muatData();

        // Ulangi otomatis setiap 4 detik (Background Polling)
        setInterval(muatData, 4000); 
    </script>
</body>
</html>