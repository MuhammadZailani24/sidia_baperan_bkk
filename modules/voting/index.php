<?php
require_once '../../config/wilker.php';
$wilker=sidia_public_wilker($pdo,'Voting Petugas','index.php');
$wilker_id=$wilker['id'];
// Tetap menggunakan kebijakan IP lama; pisahkan hak suara per wilker.
$ip=$_SERVER['REMOTE_ADDR'] ?? '';
$identifier=$wilker_id===sidia_induk($pdo) ? $ip : sha1($wilker_id.':'.$ip);
$success_vote=false; $error_vote='';
function sidia_my_vote($pdo,$wid,$identifier) {
    return sidia_query($pdo,'SELECT p.nama_petugas FROM voting_petugas v JOIN petugas p ON p.id=v.petugas_id WHERE p.wilayah_kerja_id=? AND v.identifier_user=? LIMIT 1',[$wid,$identifier])->fetch();
}
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['petugas_id'])) {
    $petugas_id=(int)$_POST['petugas_id'];
    $result=sidia_lock($pdo,'voting:'.$wilker_id,function() use($pdo,$wilker_id,$identifier,$petugas_id) {
        if (!sidia_query($pdo,'SELECT id FROM petugas WHERE id=? AND wilayah_kerja_id=?',[$petugas_id,$wilker_id])->fetchColumn()) return 'invalid';
        if (sidia_my_vote($pdo,$wilker_id,$identifier)) return 'duplicate';
        sidia_query($pdo,'INSERT INTO voting_petugas (petugas_id,identifier_user) VALUES (?,?)',[$petugas_id,$identifier]);
        return 'ok';
    });
    if ($result==='ok') $success_vote='Terima kasih! Vote Anda telah berhasil disimpan.';
    else $error_vote=$result==='duplicate' ? 'Anda sudah melakukan voting untuk wilker ini dari perangkat/jaringan ini!' : 'Petugas tidak tersedia di wilayah kerja ini.';
}
$petugas_list=sidia_query($pdo,'SELECT * FROM petugas WHERE wilayah_kerja_id=? ORDER BY nama_petugas',[$wilker_id])->fetchAll();
$my_voted=sidia_my_vote($pdo,$wilker_id,$identifier);
?>
<!DOCTYPE html>
<html lang="id">
<head><link rel="icon" type="image/png" href="../../assets/img/favicon-sidia.png?v=20261203"><link rel="shortcut icon" href="../../favicon.ico?v=20261203">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Voting Petugas Terbaik - SIDIA BAPERAN</title>
    <link rel="stylesheet" href="../../assets/css/voting.css?v=<?= time(); ?>">
</head>
<body>
    <script>
        // Ikuti tema (terang/gelap) yang dipilih di halaman beranda
        try { if (localStorage.getItem('sidia_theme') === 'dark') document.body.classList.add('dark-mode'); } catch (e) {}
    </script>

    <div class="container">
        <div class="card">
            <h2>Voting Petugas Terbaik</h2>
            <p class="wilker-note">Wilayah Kerja: <strong><?= sidia_h($wilker['nama_wilker']) ?></strong> · <a href="index.php">Ganti Wilker</a> — Pilih petugas teladan dengan pelayanan terbaik.</p>

            <?php if ($success_vote): ?>
                <div class="alert-success"><?= $success_vote; ?></div>
            <?php endif; ?>

            <?php if ($error_vote): ?>
                <div class="alert-error">
                    <?= $error_vote; ?>
                </div>
            <?php endif; ?>

            <?php if ($my_voted): ?>
                <div class="alert-info">
                    Anda telah memberikan suara untuk: <strong><?= htmlspecialchars($my_voted['nama_petugas']); ?></strong>
                </div>
            <?php endif; ?>

            <?php if (empty($petugas_list)): ?>
                <p class="empty-state">Belum ada data petugas yang ditambahkan oleh admin.</p>
            <?php else: ?>
                <div class="petugas-grid">
                    <?php foreach ($petugas_list as $p): ?>
                        <div class="petugas-card">
                            <h3><?= htmlspecialchars($p['nama_petugas']); ?></h3>
                            <p><?= htmlspecialchars($p['jabatan']); ?></p>
                            
                            <?php if (!$my_voted): ?>
                                <form action="" method="POST">
                                    <input type="hidden" name="petugas_id" value="<?= $p['id']; ?>">
                                    <button type="submit" class="btn-vote" onclick="return confirm('Yakin ingin memilih petugas ini?');">Pilih / Vote</button>
                                </form>
                            <?php else: ?>
                                <button type="button" class="btn-vote" disabled>Sudah Voting</button>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="back-wrap">
                <a href="../../index.php" class="btn-back">&larr; Kembali ke Beranda</a>
            </div>
        </div>
    </div>
</body>
</html>