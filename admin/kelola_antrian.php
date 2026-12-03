<?php
require_once '../config/admin_session.php';
sidia_admin_guard();
require_once '../config/wilker.php'; 

$wilker_id=sidia_admin_wilker($pdo,false);
$wilker=sidia_wilkers($pdo)[$wilker_id];
$current_page='kelola_antrian.php?wilker_id='.$wilker_id;

// --- BLOK KHUSUS AJAX (AUTO REFRESH DATA SAJA) ---
if (isset($_GET['ajax'])) {
    $stmt_list = sidia_query($pdo,'SELECT * FROM antrian WHERE wilayah_kerja_id=? ORDER BY id ASC',[$wilker_id]);
    $data_antrian = $stmt_list->fetchAll();

    // Cek apakah ada yang sedang dilayani di loket
    $is_serving = false;
    foreach ($data_antrian as $row) {
        if ($row['status'] == 'Sedang dilayani') {
            $is_serving = true;
            break;
        }
    }

    if (count($data_antrian) > 0) {
        foreach ($data_antrian as $row) {
            ?>
            <tr>
                <td style="font-size: 1.3rem; font-weight: bold; color: #0f766e;"><?= $row['nomor_antrian']; ?></td>
                <td><?= date('d-m-Y H:i', strtotime($row['waktu_ambil'])); ?> WITA</td>
                <td>
                    <?php if ($row['status'] == 'Sedang dalam antrian'): ?>
                        <span class="badge-wait">⏳ Menunggu</span>
                    <?php elseif ($row['status'] == 'Sedang dilayani'): ?>
                        <span class="badge-process">📢 Sedang Dilayani</span>
                    <?php else: ?>
                        <span class="badge-done">✅ Selesai</span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if ($row['status'] == 'Sedang dalam antrian'): ?>
                        
                        <?php if ($is_serving): ?>
                            <!-- Loket penuh, tombol panggil mati -->
                            <span class="btn-action btn-disabled" onclick="alert('⚠ Loket penuh! Selesaikan dulu nomor yang sedang dilayani.');">📢 Panggil</span>
                        <?php else: ?>
                            <!-- Loket kosong (misal baru buka / baru reset), PANGGIL MANUAL -->
                            <form method="POST" action="<?= sidia_h($current_page) ?>"><input type="hidden" name="csrf" value="<?= sidia_h(sidia_csrf()) ?>"><input type="hidden" name="id" value="<?= $row['id'] ?>"><button name="action" value="panggil" class="btn-action btn-panggil" type="submit">📢 Panggil Manual</button></form>
                        <?php endif; ?>

                    <?php elseif ($row['status'] == 'Sedang dilayani'): ?>
                        <!-- Tombol Sakti: Selesaikan yang ini, dan langsung tarik yang berikutnya -->
                        <form method="POST" action="<?= sidia_h($current_page) ?>"><input type="hidden" name="csrf" value="<?= sidia_h(sidia_csrf()) ?>"><input type="hidden" name="id" value="<?= $row['id'] ?>"><button name="action" value="selesai" class="btn-action btn-selesai" type="submit">✔ Selesai & Panggil Berikutnya</button></form>
                    <?php else: ?>
                        <span style="color: #94a3b8; font-size: 0.9rem; font-weight: 500;">Tuntas</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php
        }
    } else {
        echo '<tr><td colspan="4" style="text-align: center; color: #64748b; padding: 40px 0;">Belum ada antrian untuk wilker ini.</td></tr>';
    }
    exit; 
}
// --- AKHIR BLOK AJAX ---


// Semua aksi loket dikunci per wilker untuk mencegah dua admin memanggil sekaligus.
if ($_SERVER['REQUEST_METHOD']==='POST') {
    sidia_check_csrf();
    $action=isset($_POST['reset_antrian'])?'reset':($_POST['action']??'');
    $id=(int)($_POST['id']??0);
    $msg=sidia_lock($pdo,'antrian:'.$wilker_id,function() use($pdo,$wilker_id,$action,$id) {
        $pdo->beginTransaction();
        try {
            $msg='stale';
            if ($action==='reset') {
                sidia_query($pdo,'DELETE FROM antrian WHERE wilayah_kerja_id=?',[$wilker_id]); $msg='reset';
            } elseif ($action==='panggil') {
                $busy=sidia_query($pdo,"SELECT COUNT(*) FROM antrian WHERE wilayah_kerja_id=? AND status='Sedang dilayani'",[$wilker_id])->fetchColumn();
                if ($busy) $msg='error_panggil';
                else if (sidia_query($pdo,"UPDATE antrian SET status='Sedang dilayani' WHERE id=? AND wilayah_kerja_id=? AND status='Sedang dalam antrian'",[$id,$wilker_id])->rowCount()===1) $msg='panggil';
            } elseif ($action==='selesai') {
                if (sidia_query($pdo,"UPDATE antrian SET status='Sudah Dilayani' WHERE id=? AND wilayah_kerja_id=? AND status='Sedang dilayani'",[$id,$wilker_id])->rowCount()===1) {
                    $next=sidia_query($pdo,"SELECT id FROM antrian WHERE wilayah_kerja_id=? AND status='Sedang dalam antrian' ORDER BY id ASC LIMIT 1",[$wilker_id])->fetchColumn();
                    if ($next) { sidia_query($pdo,"UPDATE antrian SET status='Sedang dilayani' WHERE id=? AND wilayah_kerja_id=? AND status='Sedang dalam antrian'",[$next,$wilker_id]); $msg='selesai_auto_panggil'; }
                    else $msg='selesai_habis';
                }
            }
            $pdo->commit(); return $msg;
        } catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); throw $e; }
    });
    header('Location: '.$current_page.'&msg='.$msg); exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head><link rel="icon" type="image/png" href="../assets/img/favicon-sidia.png?v=20261203"><link rel="shortcut icon" href="../favicon.ico?v=20261203">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Antrian - Admin SIDIA BAPERAN</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #f1f5f9; padding: 30px; margin: 0; }
        .container { max-width: 1000px; margin: 0 auto; background: white; padding: 30px; border-radius: 12px; box-shadow: 0 10px 25px rgba(0,0,0,0.05); border-top: 6px solid #0f766e; }
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; padding-bottom: 20px; border-bottom: 2px solid #e2e8f0; }
        h2 { margin: 0; color: #0f766e; font-size: 1.8rem; }
        
        .btn-reset { background-color: #ef4444; color: white; border: none; padding: 12px 20px; border-radius: 8px; font-weight: 600; cursor: pointer; transition: 0.3s; box-shadow: 0 4px 10px rgba(239, 68, 68, 0.2); }
        .btn-reset:hover { background-color: #dc2626; transform: translateY(-2px); }
        
        table { width: 100%; border-collapse: separate; border-spacing: 0; margin-top: 10px; }
        th, td { padding: 16px 15px; text-align: left; border-bottom: 1px solid #e2e8f0; }
        th { background-color: #f8fafc; color: #475569; font-weight: 600; text-transform: uppercase; font-size: 0.85rem; letter-spacing: 0.5px; }
        
        .badge-wait { background-color: #fef3c7; color: #b45309; padding: 6px 12px; border-radius: 50px; font-size: 0.85rem; font-weight: 700; display: inline-block;}
        .badge-process { background-color: #e0f2fe; color: #0369a1; padding: 6px 12px; border-radius: 50px; font-size: 0.85rem; font-weight: 700; display: inline-block;}
        .badge-done { background-color: #dcfce7; color: #15803d; padding: 6px 12px; border-radius: 50px; font-size: 0.85rem; font-weight: 700; display: inline-block;}
        
        .btn-action { text-decoration: none; padding: 8px 16px; border-radius: 6px; font-size: 0.9rem; font-weight: 600; display: inline-block; transition: 0.2s; box-shadow: 0 2px 4px rgba(0,0,0,0.1); cursor: pointer;}
        .btn-panggil { background-color: #0ea5e9; color: white; }
        .btn-panggil:hover { background-color: #0284c7; }
        .btn-selesai { background-color: #10b981; color: white; border: 2px solid #059669; }
        .btn-selesai:hover { background-color: #059669; transform: scale(1.03); }
        .btn-disabled { background-color: #cbd5e1; color: #64748b; cursor: not-allowed; box-shadow: none; }
        
        .alert { padding: 15px 20px; border-radius: 8px; margin-bottom: 25px; font-weight: 500; }
        .alert-info { background-color: #f0fdfa; color: #0f766e; border: 1px solid #ccfbf1; }
        .alert-auto { background-color: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; }
        .alert-error { background-color: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <div>
                <h2>Loket Admin Antrian — <?= sidia_h($wilker['nama_wilker']) ?></h2>
                <span id="status-refresh" style="font-size: 0.85rem; color: #10b981; font-weight: bold;">(🟢 Live Auto-Refresh Aktif)</span>
            </div>
            
            <form action="" method="POST" onsubmit="return confirm('PERINGATAN: Apakah Anda yakin ingin mereset antrian?\n\nSemua antrian di wilker terpilih akan dihapus. Nomor berikutnya dimulai dari A-001.');">
                <input type="hidden" name="csrf" value="<?= sidia_h(sidia_csrf()) ?>">
                <button type="submit" name="reset_antrian" class="btn-reset">🔄 Reset & Tutup Loket</button>
            </form>
        </div>

        <?php sidia_filter_form($pdo,$wilker_id,false); ?>
        <p><a href="cetak_qr_antrian.php?wilker_id=<?= $wilker_id ?>" target="_blank">Cetak QR Antrian Wilker Ini</a></p>
        <?php if (isset($_GET['msg'])): ?>
            <?php if ($_GET['msg'] == 'error_panggil'): ?>
                <div class="alert alert-error">
                    ⚠️ <b>GAGAL MEMANGGIL:</b> Selesaikan terlebih dahulu nomor antrian yang <b>Sedang Dilayani</b> sebelum memanggil nomor baru!
                </div>
            <?php elseif ($_GET['msg'] == 'selesai_auto_panggil'): ?>
                <div class="alert alert-auto">
                    🚀 <b>SELESAI & OTOMATIS PANGGIL:</b> Layanan tuntas. Sistem langsung memanggil nomor urut selanjutnya ke loket!
                </div>
            <?php elseif ($_GET['msg'] == 'selesai_habis'): ?>
                <div class="alert alert-info">
                    ✅ <b>PELAYANAN TUNTAS:</b> Semua antrean saat ini sudah habis dilayani. Menunggu pengunjung baru...
                </div>
            <?php else: ?>
                <div class="alert alert-info">
                    <?php 
                        if ($_GET['msg'] == 'panggil') echo "📢 Panggilan manual berhasil dikirim ke layar pengunjung.";
                        if ($_GET['msg'] == 'stale') echo 'Data antrian sudah berubah. Periksa daftar terbaru.';
                        if ($_GET['msg'] == 'reset') echo "♻️ Antrian berhasil di-reset ke kondisi awal (A-001).";
                    ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <table>
            <thead>
                <tr>
                    <th>No. Antrian</th>
                    <th>Waktu Pengambilan</th>
                    <th>Status</th>
                    <th>Aksi Admin</th>
                </tr>
            </thead>
            <tbody id="data-tabel">
                <!-- Data akan dimuat oleh AJAX di sini -->
            </tbody>
        </table>
        
        <br><br>
        <a href="dashboard.php" style="color: #64748b; text-decoration: none; font-weight: 500;">&larr; Kembali ke Dashboard Utama Admin</a>
    </div>

    <!-- SCRIPT AJAX ANTRIAN -->
    <script>
        function muatData() {
            var xhr = new XMLHttpRequest();
            xhr.open('GET', '<?= $current_page; ?>&ajax=1', true);
            xhr.onload = function() {
                if (this.status == 200) {
                    document.getElementById('data-tabel').innerHTML = this.responseText;
                }
            }
            xhr.send();
        }
        
        muatData();
        setInterval(muatData, 2000); // Polling antrian secara cepat (2 detik)
    </script>
</body>
</html>