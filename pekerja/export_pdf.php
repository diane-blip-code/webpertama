<?php
// PDF Laporan Penjualan & Distribusi (dari halaman laporan.php)
require_once __DIR__ . '/../fungsi.php';
cek_login(['admin', 'sales', 'gudang'], '../');
require_once __DIR__ . '/_isi_laporan.php';

$tgl = fn($k, $d) => (isset($_GET[$k]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET[$k])) ? $_GET[$k] : $d;
$jenis = in_array($_GET['jenis'] ?? '', ['distribusi', 'etalase']) ? $_GET['jenis'] : '';
kirim_pdf(laporan_penjualan($tgl('dari', date('Y-m-01')), $tgl('sampai', date('Y-m-d')), $jenis), $_SESSION['nama'], isset($_GET['unduh']));
