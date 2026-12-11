<?php
// Export laporan (sales, produksi, hari_sales, hari_produksi, bulanan)
//   format=pdf  -> file PDF berbentuk tabel rapi
//   format=xlsx -> file Excel (.xlsx) rapi: lebar kolom pas, format Rupiah & tanggal, baris TOTAL berisi rumus SUM
require_once __DIR__ . '/../fungsi.php';
cek_login(['admin', 'sales', 'gudang'], '../');
pastikan_tabel_laporan();
require_once __DIR__ . '/_isi_laporan.php';
$P = parameter_laporan();
if ($P['jenis'] == 'bulanan') sinkron_laporan($P['bulan'] . '-01', date('Y-m-t', strtotime($P['bulan'] . '-01')));
elseif (in_array($P['jenis'], ['hari_sales', 'hari_produksi'])) sinkron_laporan($P['tanggal'], $P['tanggal']);
else sinkron_laporan($P['dari'], $P['sampai']);
$L = isi_laporan($P);

if (($_GET['format'] ?? 'xlsx') == 'pdf') kirim_pdf($L, $_SESSION['nama'], isset($_GET['unduh']));
else kirim_xlsx($L, $_SESSION['nama']);