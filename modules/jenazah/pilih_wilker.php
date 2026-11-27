<?php
require_once '../../config/wilker.php';
unset($_GET['wilker_id']);
sidia_public_wilker($pdo, 'Pilih Wilayah Kerja Izin Angkut Jenazah', 'form.php');
