<?php
// Halaman cetak laporan (langsung ke printer). Untuk file PDF gunakan tombol "Export PDF".
require_once __DIR__ . '/../fungsi.php';
cek_login(['admin', 'sales', 'gudang'], '../');
pastikan_tabel_laporan();
require_once __DIR__ . '/_isi_laporan.php';
$P = parameter_laporan();
if ($P['jenis'] == 'bulanan') sinkron_laporan($P['bulan'] . '-01', date('Y-m-t', strtotime($P['bulan'] . '-01')));
elseif (in_array($P['jenis'], ['hari_sales', 'hari_produksi'])) sinkron_laporan($P['tanggal'], $P['tanggal']);
else sinkron_laporan($P['dari'], $P['sampai']);
if (isset($_GET['pdf'])) {   // link lama "cetak_laporan.php?...&pdf=1" diarahkan ke PDF asli
    $q = $_GET; unset($q['pdf']); $q['format'] = 'pdf';
    header('Location: export_laporan.php?' . http_build_query($q)); exit;
}
$L = isi_laporan($P);
$mendatar = max(array_map(fn($b) => count($b['kolom']), $L['bagian'])) >= 7;
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title><?= h($L['judul']) ?> - <?= h(NAMA_TOKO) ?></title>
<style>
    @page { size: A4 <?= $mendatar ? 'landscape' : 'portrait' ?>; margin: 12mm; }
    * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    body { font-family: Arial, Helvetica, sans-serif; font-size: 11.5px; color: #222; margin: 20px; }
    .kop { display: flex; align-items: center; gap: 14px; border-bottom: 3px double #176344; padding-bottom: 8px; margin-bottom: 14px; }
    .kop img { height: 56px; }
    .kop h1 { font-size: 20px; margin: 0; color: #176344; letter-spacing: .5px; }
    .kop h2 { font-size: 14px; margin: 2px 0; text-transform: uppercase; }
    .kop p { margin: 0; color: #555; }
    h3 { font-size: 13px; margin: 16px 0 6px; color: #176344; border-left: 4px solid #176344; padding-left: 7px; page-break-after: avoid; }
    table.t { width: 100%; border-collapse: collapse; margin: 0 0 12px; }
    .t th, .t td { border: 1px solid #a9bfb0; padding: 5px 7px; vertical-align: top; }
    .t thead th { background: #176344; color: #fff; text-align: center; vertical-align: middle; }
    .t tbody tr:nth-child(even) td { background: #f5f9f6; }
    .t tfoot td { background: #e6f0e8; font-weight: bold; border-top: 2px solid #176344; border-bottom: 2px solid #176344; }
    .t td.r { text-align: right; white-space: nowrap; } .t td.c { text-align: center; white-space: nowrap; }
    .t td.kosong { text-align: center; color: #888; font-style: italic; }
    .t thead { display: table-header-group; } .t tr { page-break-inside: avoid; }
    .ttd { display: flex; justify-content: space-between; margin-top: 30px; padding: 0 40px; text-align: center; page-break-inside: avoid; }
    .ttd div { width: 200px; } .ttd .garis { margin-top: 60px; border-top: 1px solid #333; padding-top: 3px; font-weight: bold; }
    .bar { background: #E6F0E8; border: 1px solid #b9d3c0; padding: 10px 14px; border-radius: 8px; margin-bottom: 14px; }
    .bar button { padding: 6px 16px; border: 0; border-radius: 6px; background: #176344; color: #fff; font-weight: 600; cursor: pointer; }
    @media print { .tidak-cetak { display: none !important; } body { margin: 0; } }
</style>
</head>
<body onload="window.print()">
<div class="bar tidak-cetak"><button onclick="window.print()">Cetak</button></div>
<div class="kop">
    <img src="../gambar/logo.png" alt="">
    <div><h1><?= h(strtoupper(NAMA_TOKO)) ?></h1><h2><?= h($L['judul']) ?></h2><p><?= h($L['periode']) ?></p></div>
</div>
<?= laporan_html($L) ?>
<?php if (!empty($L['bulanan'])) { ?>
<div class="ttd" style="justify-content:flex-end">
    <div>Mengetahui,<div class="garis">Abdulrahman</div></div>
</div>
<?php } else { ?>
<div class="ttd">
    <div>Dibuat oleh,<div class="garis"><?= h(($L['pembuat'] ?? '') ?: $_SESSION['nama']) ?></div></div>
    <div>Mengetahui,<div class="garis">Abdulrahman</div></div>
</div>
<?php } ?>
<p style="font-size:10px;color:#777">Dicetak <?= date('d/m/Y H:i') ?></p>
</body>
</html>