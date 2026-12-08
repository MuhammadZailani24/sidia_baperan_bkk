<?php
require_once '../config/admin_session.php';
sidia_admin_guard();
require_once '../config/wilker.php';
[$start,$end]=sidia_report_period(['filter_waktu'=>'bulan_ini']);
$stats=sidia_query($pdo,"SELECT COUNT(*) AS total, COALESCE(SUM(status='Pending'),0) AS pending, COALESCE(SUM(status='Sedang Ditinjau'),0) AS ditinjau, COALESCE(SUM(status='Selesai / Diterbitkan'),0) AS selesai FROM permohonan_jenazah WHERE created_at>=? AND created_at<?",[$start->format('Y-m-d H:i:s'),$end->format('Y-m-d H:i:s')])->fetch(PDO::FETCH_ASSOC);
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Dashboard Administrator · SIDIA BAPERAN</title><link rel="icon" href="../assets/img/favicon-sidia.png"><link rel="stylesheet" href="../assets/css/admin.css?v=20261208-3"></head><body class="admin-app">
<script src="../assets/js/admin_ui.js?v=20261208-3" defer></script>
<main class="container dashboard-shell">
<header class="admin-topbar">
    <a href="dashboard.php" class="admin-brand"><img src="../assets/img/logo_sidia_baperan.webp" alt=""><span>SIDIA BAPERAN<small>ADMINISTRATOR</small></span></a>
    <div class="topbar-actions"><button class="topbar-button" type="button" data-admin-theme aria-label="Ubah tema terang atau gelap" title="Ganti tema">Tema</button><a class="topbar-button" href="pengaturan_password.php">Pengaturan</a><a class="topbar-logout" href="logout.php" onclick="return confirm('Keluar dari panel administrator?')">Keluar &rarr;</a></div>
</header>
<section class="admin-hero">
    <div class="hero-copy"><p class="admin-kicker"><span></span> PANEL PENGELOLAAN LAYANAN</p><h1>Selamat datang, <?= sidia_h($_SESSION['admin_nama']??'Admin') ?>.</h1><p>Kelola permohonan, pantau laporan dan evaluasi pelayanan dalam satu panel.</p><a href="kelola_jenazah.php" class="hero-button">Kelola permohonan &rarr;</a></div>
    <div class="hero-org"><img src="../assets/img/logo_bkkside2.webp" alt="Logo BKK"><div>Balai Kekarantinaan Kesehatan<br><strong>Kelas I Banjarmasin</strong></div><img src="../assets/img/logo_karantina.webp" alt="Logo Karantina"></div>
</section>
<div class="dash-heading"><div><p class="admin-kicker">RINGKASAN PELAYANAN</p><h2>Statistik permohonan</h2></div><span class="period-pill"><?= sidia_h(sidia_period_label($start,$end)) ?></span></div>
<div class="admin-stat-grid">
<?php foreach([['total','Total permohonan','01','stat-teal'],['pending','Menunggu','02','stat-amber'],['ditinjau','Sedang ditinjau','03','stat-blue'],['selesai','Selesai','04','stat-green']] as $s):?>
<article class="admin-stat <?= $s[3] ?>"><span class="stat-number"><?= $s[2] ?></span><p><?= $s[1] ?></p><strong><?= number_format((int)$stats[$s[0]],0,',','.') ?></strong></article>
<?php endforeach;?>
</div>
<div class="dash-heading"><div><p class="admin-kicker">MODUL ADMINISTRATOR</p><h2>Pengelolaan sistem</h2></div></div>
<div class="admin-module-grid">
    <a href="kelola_jenazah.php" class="admin-module"><div class="module-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 3h9l4 4v14H6zM14 3v5h5M9 12h7M9 16h7"/></svg></div><h3>Permohonan Angkut Jenazah</h3><p>Verifikasi, unggah PDF, dan kelola status permohonan pemohon.</p><span>Kelola permohonan <b>&rarr;</b></span></a>
    <a href="laporan_pengamatan.php" class="admin-module"><div class="module-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 4v16h16M8 16v-5M12 16V7M16 16V3"/></svg></div><h3>Laporan Pengamatan Jenazah</h3><p>Rekap per Wilker dan rincian data, dengan unduhan PDF dan Excel.</p><span>Buka laporan <b>&rarr;</b></span></a>
    <a href="kelola_voting.php" class="admin-module"><div class="module-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="m12 3 2.8 5.8 6.4.9-4.6 4.5 1.1 6.3-5.7-3-5.7 3 1.1-6.3-4.6-4.5 6.4-.9z"/></svg></div><h3>Voting Petugas</h3><p>Kelola petugas dan pantau hasil evaluasi pelayanan.</p><span>Kelola voting <b>&rarr;</b></span></a>
    <a href="pengaturan_password.php" class="admin-module"><div class="module-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="4" y="10" width="16" height="11" rx="3"/><path d="M8 10V7a4 4 0 018 0v3M12 14v3"/></svg></div><h3>Pengaturan Password</h3><p>Perbarui password akun administrator dan amankan akses akun.</p><span>Atur password <b>&rarr;</b></span></a>
</div>
<footer class="admin-footer">SIDIA BAPERAN <span>·</span> Balai Kekarantinaan Kesehatan Kelas I Banjarmasin</footer>
</main></body></html>
