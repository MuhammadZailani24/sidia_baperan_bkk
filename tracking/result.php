<?php
require_once '../config/wilker.php';
header('Cache-Control: no-store');

$jenis = $_GET['jenis'] ?? 'jenazah';
if ($jenis !== 'jenazah') {
    header("Location: index.php");
    exit;
}

$data_surat = null;
$error_msg = '';
$kode_unik = '';
$pdf_pending = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $kode_unik = is_string($_POST['kode_unik']??null) ? trim($_POST['kode_unik']) : '';
} elseif (isset($_COOKIE[session_name()])) {
    require_once '../config/admin_session.php';
    sidia_session_start();
    if (is_string($_SESSION['sidia_tracking_retry']??null)) {
        $kode_unik=$_SESSION['sidia_tracking_retry'];
        unset($_SESSION['sidia_tracking_retry']);
        $pdf_pending=true;
    }
    session_write_close();
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' || $pdf_pending) {

        $stmt = $pdo->prepare("SELECT p.*, w.nama_wilker FROM permohonan_jenazah p JOIN wilayah_kerja w ON p.wilayah_kerja_id = w.id WHERE p.kode_unik = ?");
    
    $stmt->execute([$kode_unik]);
    $data_surat = $stmt->fetch();

    if (!$data_surat) {
        $error_msg = "Kode unik tidak ditemukan! Periksa kembali kode yang Anda masukkan.";
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head><link rel="icon" type="image/png" href="../assets/img/favicon-sidia.png?v=20261203"><link rel="shortcut icon" href="../favicon.ico?v=20261203">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tracking Izin Angkut Jenazah - SIDIA BAPERAN</title>
    <link rel="stylesheet" href="../assets/css/tracking.css?v=20261208">
</head>
<body>
    <div class="container">
        <div class="card">
            <h2>Tracking Status: Surat Izin Angkut Jenazah</h2>
            
            <form action="" method="POST" style="margin-top: 20px;">
                <div class="form-group">
                    <label>Masukkan Kode Unik Permohonan</label>
                    <input type="text" name="kode_unik" required value="<?= htmlspecialchars($kode_unik); ?>" placeholder="Contoh: JNZ-XXXXXX">
                </div>
                <button type="submit" class="btn-submit">Cari / Lacak Surat</button>
            </form>

            <?php if ($error_msg): ?>
                <div style="background: #fef2f2; color: #991b1b; padding: 15px; border-radius: 12px; border: 1px solid #fecaca; text-align: center; margin-top: 20px;">
                    <?= $error_msg; ?>
                </div>
            <?php endif; ?>

            <?php if ($data_surat): ?>
                <?php if ($pdf_pending): ?><p role="status" style="padding:12px;border:1px solid #d5a838;border-radius:8px;margin-top:15px;">PDF belum tersedia. Silakan coba kembali setelah admin mengunggah berkas.</p><?php endif; ?>
                <div class="tracking-result">
                    <h3>Detail Progress Surat</h3>
                    <hr style="margin: 10px 0; border: 0; border-top: 1px solid #a7f3d0;">
                    
                    <p><strong>Kode Unik:</strong> <?= htmlspecialchars($data_surat['kode_unik']); ?></p>
                    <p><strong>Wilayah Kerja:</strong> <?= htmlspecialchars($data_surat['nama_wilker']); ?></p>
                    
                    <?php $nama_tampil = $data_surat['nama_pemohon_cargo']; ?>
                    <p><strong>Pemohon:</strong> <?= htmlspecialchars($nama_tampil); ?></p>
                    
                    <p><strong>Tanggal Pengajuan:</strong> <?= $data_surat['created_at']; ?></p>
                    <p style="margin-top: 10px;"><strong>Status Terkini:</strong> 
                        <?php 
                            $st = $data_surat['status'];
                            $badge_class = 'status-pending';
                            if ($st === 'Sedang Ditinjau') $badge_class = 'status-proses';
                            if ($st === 'Selesai / Diterbitkan') $badge_class = 'status-selesai';
                        ?>
                        <span class="status-badge <?= $badge_class; ?>"><?= $st; ?></span>
                    </p>

                    <?php if ($st === 'Selesai / Diterbitkan' ): ?>
                        <div style="margin-top: 15px;">
                            <p style="font-size: 0.9rem; color: #064e3b; font-weight: bold;">Permohonan telah selesai. <?= !empty($data_surat['file_pdf']) ? 'Surat izin dapat diunduh.' : 'PDF menyusul apabila telah diunggah admin.' ?></p>
                            <form method="POST" action="unduh_pdf.php" class="tracking-download">
                                <input type="hidden" name="kode_unik" value="<?= sidia_h($kode_unik) ?>">
                                <button type="submit" class="btn-download">Unduh Surat (PDF)</button>
                            </form>
                        </div>
                    <?php endif; ?>

                    <!-- Catatan / Informasi Pelayanan Berwarna Merah (Lebih Sopan & Profesional) -->
                    <div style="margin-top: 20px; padding: 12px 15px; background: #fff5f5; border: 1px solid #feb2b2; border-radius: 8px; color: #c53030; font-size: 0.88rem; line-height: 1.5;">
                        <strong>HARAP PASTIKAN FILE LENGKAP DAN BENAR AGAR PROSES PENERBITAN CEPAT DAN LANCAR</strong>
                    </div>
                </div>
            <?php endif; ?>

            <div class="tracking-actions">
                <a href="index.php" class="btn-back">&larr; Kembali ke Pelacakan</a> 
                <a href="../index.php" class="btn-back">Beranda Utama</a>
            </div>
        </div>
    </div>
</body>
</html>