<?php
require_once '../config/admin_session.php';
sidia_admin_guard();
require_once '../config/wilker.php';
$wilker_id=sidia_admin_wilker($pdo);
$page='kelola_voting.php?wilker_id='.$wilker_id;

// --- BLOK KHUSUS AJAX (AUTO REFRESH DATA SAJA) ---
if (isset($_GET['ajax'])) {
    $stmt_rekap = sidia_query($pdo,"SELECT p.*, w.nama_wilker, (SELECT COUNT(*) FROM voting_petugas v WHERE v.petugas_id=p.id) AS total_suara FROM petugas p LEFT JOIN wilayah_kerja w ON w.id=p.wilayah_kerja_id".($wilker_id?' WHERE p.wilayah_kerja_id=?':'')." ORDER BY total_suara DESC, p.id",$wilker_id?[$wilker_id]:[]);
    $rekap_voting = $stmt_rekap->fetchAll();
    
    if (empty($rekap_voting)) {
        echo '<tr><td colspan="5" style="text-align: center; color: #777;">Belum ada data petugas.</td></tr>';
    } else {
        $no = 1; 
        foreach ($rekap_voting as $row) {
            ?>
            <tr>
                <td><strong>#<?= $no++; ?>. <?= htmlspecialchars($row['nama_petugas']); ?></strong></td>
                <td><?= htmlspecialchars($row['jabatan']); ?></td>
                <td><?= sidia_h($row['nama_wilker']); ?></td>
                <td>
                    <span style="font-weight: bold; color: #e83e8c; font-size: 1.1rem;"><?= $row['total_suara']; ?> Suara</span>
                    <div style="background: #e9ecef; border-radius: 4px; margin-top: 5px; height: 10px; width: 100%; overflow: hidden;">
                        <div style="background: #e83e8c; height: 100%; width: <?= min($row['total_suara'] * 10, 100); ?>%;"></div>
                    </div>
                </td>
                <td>
                    <form method="POST" action="<?= sidia_h($page) ?>" onsubmit="return confirm('Hapus petugas ini?');"><input type="hidden" name="csrf" value="<?= sidia_h(sidia_csrf()) ?>"><input type="hidden" name="id" value="<?= $row['id'] ?>"><button type="submit" name="hapus" class="btn btn-danger">Hapus</button></form>
                </td>
            </tr>
            <?php
        }
    }
    exit; // Stop render HTML lain saat AJAX
}
// --- AKHIR BLOK AJAX ---

if ($_SERVER['REQUEST_METHOD']==='POST') {
    sidia_check_csrf();
    if (isset($_POST['tambah_petugas'])) {
        $wid=sidia_get_wilker($pdo,$_POST['petugas_wilker']??null);
        $nama=trim($_POST['nama_petugas']??''); $jabatan=trim($_POST['jabatan']??'');
        if ($wid===null || $nama==='' || $jabatan==='') { http_response_code(400); exit('Lengkapi data petugas dan wilker.'); }
        sidia_lock($pdo,'voting:'.$wid,function()use($pdo,$wid,$nama,$jabatan){sidia_query($pdo,'INSERT INTO petugas (nama_petugas,jabatan,wilayah_kerja_id) VALUES (?,?,?)',[$nama,$jabatan,$wid]);});
        header('Location: kelola_voting.php?wilker_id='.$wid); exit;
    }
    if (isset($_POST['hapus'])) {
        $id=(int)($_POST['id']??0);
        $wid=(int)sidia_query($pdo,'SELECT wilayah_kerja_id FROM petugas WHERE id=?',[$id])->fetchColumn();
        if ($wid && (!$wilker_id || $wid===$wilker_id)) {
            try { sidia_lock($pdo,'voting:'.$wid,function()use($pdo,$wid,$id){sidia_query($pdo,'DELETE FROM petugas WHERE id=? AND wilayah_kerja_id=?',[$id,$wid]);}); }
            catch(PDOException $e) {header('Location: '.$page.'&msg=hapus_gagal');exit;}
        }
        header('Location: '.$page); exit;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head><link rel="icon" type="image/png" href="../assets/img/favicon-sidia.png?v=20261203"><link rel="shortcut icon" href="../favicon.ico?v=20261203">
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Kelola Voting Petugas - Admin</title>
    <link rel="stylesheet" href="../assets/css/admin.css?v=<?= time(); ?>">
</head>
<body class="admin-app"><script src="../assets/js/admin_ui.js?v=20261208-3" defer></script>
    <div class="container">
        <div class="nav-admin">
            <div>
                <strong>Kelola Petugas & Grafik Voting</strong>
                <span id="status-refresh" style="font-size: 0.8rem; color: #10b981; margin-left: 10px;">(🟢 Live Auto-Refresh Aktif)</span>
            </div>
            <div><a href="dashboard.php">&larr; Kembali ke Dashboard</a></div>
        </div>

        <div class="card" style="margin-bottom: 20px;">
            <h2>Tambah Petugas Baru</h2>
            <form action="<?= sidia_h($page) ?>" method="POST" style="margin-top: 15px;">
                <input type="hidden" name="csrf" value="<?= sidia_h(sidia_csrf()) ?>">
                <div class="form-group"><label>Wilayah Kerja</label><select name="petugas_wilker" required><option value="">Pilih Wilker</option><?php sidia_options($pdo,$wilker_id); ?></select></div>
                <div class="form-group">
                    <label>Nama Petugas & Gelar</label>
                    <input type="text" name="nama_petugas" class="input-ketik" required placeholder="Contoh: Dr. Ahmad Fauzi">
                </div>
                <div class="form-group">
                    <label>Jabatan / Peran</label>
                    <input type="text" name="jabatan" class="input-ketik" required placeholder="Contoh: Analis Kekarantinaan">
                </div>
                <button type="submit" name="tambah_petugas" class="btn btn-primary">Simpan Petugas Baru</button>
            </form>
        </div>

        <div class="card">
            <h2>Rekapitulasi Poin Voting Petugas (Real-Time)</h2>
            <?php sidia_filter_form($pdo,$wilker_id); ?>
            <?php if (($_GET['msg']??'')==='hapus_gagal'): ?><p>Petugas tidak dapat dihapus karena masih memiliki data terkait.</p><?php endif; ?>
            <table class="table">
                <thead>
                    <tr>
                        <th>Peringkat / Nama Petugas</th>
                        <th>Jabatan</th>
                        <th>Wilker</th>
                        <th>Total Poin Suara</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody id="data-tabel">
                    <!-- Data akan dimuat oleh AJAX di sini -->
                </tbody>
            </table>
        </div>
    </div>

    <!-- SCRIPT AJAX VOTING -->
    <script>
        let isEditing = false;
        const statusRefresh = document.getElementById('status-refresh');

        // Hentikan refresh jika admin sedang mengetik
        document.addEventListener('focusin', function(e) {
            if(e.target.classList.contains('input-ketik')) {
                isEditing = true;
                statusRefresh.innerHTML = '(⏸️ Mengetik...)';
                statusRefresh.style.color = '#f59e0b';
            }
        });

        // Lanjutkan refresh setelah form kosong/admin tidak fokus
        document.addEventListener('focusout', function(e) {
            setTimeout(() => {
                let inputs = document.querySelectorAll('.input-ketik');
                let hasValue = false;
                inputs.forEach(input => { if(input.value.trim() !== '') hasValue = true; });
                
                if (!hasValue) {
                    isEditing = false;
                    statusRefresh.innerHTML = '(🟢 Live Auto-Refresh Aktif)';
                    statusRefresh.style.color = '#10b981';
                }
            }, 500);
        });

        function muatData() {
            if(isEditing) return; // Abaikan request jika sedang mengetik
            
            var xhr = new XMLHttpRequest();
            xhr.open('GET', '<?= $page ?>&ajax=1', true);
            xhr.onload = function() {
                if (this.status == 200) {
                    document.getElementById('data-tabel').innerHTML = this.responseText;
                }
            }
            xhr.send();
        }

        muatData();
        setInterval(muatData, 4000); // Polling grafik voting setiap 4 detik
    </script>
</body>
</html>