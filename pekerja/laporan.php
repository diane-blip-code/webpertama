<?php include '_atas.php';
if ($_SESSION['role']=='gudang') { echo "<div class='panel'><h2>Persediaan per ".date('d/m/Y')."</h2>";
 tabel("SELECT p.nama, COALESCE(SUM(IF(s.tgl_kadaluarsa>=CURDATE(),s.sisa,0)),0), COALESCE(SUM(IF(s.tgl_kadaluarsa<CURDATE(),s.sisa,0)),0) FROM produk p LEFT JOIN stok_batch s ON s.produk_id=p.id GROUP BY p.id ORDER BY p.nama", ['Produk','Stok layak','Stok kedaluwarsa']);
 echo "</div>"; include '_bawah.php'; exit; }


$dari   = $_GET['dari'] ?? date("Y-m-01");
$sampai = $_GET['sampai'] ?? date("Y-m-d");
$jenis  = $_GET['jenis'] ?? "";
$qs = http_build_query(['dari' => $dari, 'sampai' => $sampai, 'jenis' => $jenis]);

$data = []; $ringkas = ['n' => 0, 'total' => 0, 'bayar' => 0, 'luar' => 0];
$r = ambil_laporan($dari, $sampai, $jenis);
while ($x = mysqli_fetch_assoc($r)) {
    $data[] = $x;
    $ringkas['n']++; $ringkas['total'] += $x['total']; $ringkas['bayar'] += $x['terbayar']; $ringkas['luar'] += $x['luar_kota'];
}
$filterJenis = $jenis != "" ? " AND p.jenis=?" : "";
$tp = "ss" . ($jenis != "" ? "s" : ""); $pr = [$dari, $sampai]; if ($jenis != "") $pr[] = $jenis;
?>
<form method="GET" class="filter tidak-cetak">
    <div><span class="lbl">Dari</span><input type="date" name="dari" value="<?= h($dari) ?>"></div>
    <div><span class="lbl">Sampai</span><input type="date" name="sampai" value="<?= h($sampai) ?>"></div>
    <div><span class="lbl">Jenis</span><select name="jenis"><option value="">Semua</option>
        <option value="distribusi" <?= $jenis == 'distribusi' ? 'selected' : '' ?>>Distribusi</option>
        <option value="etalase" <?= $jenis == 'etalase' ? 'selected' : '' ?>>Pesanan etalase</option></select></div>
    <button type="submit">Tampilkan</button>
    <a class="btn btn-abu" href="export_excel.php?<?= $qs ?>">Export Excel</a>
    <a class="btn btn-merah" href="export_pdf.php?<?= $qs ?>" target="_blank">Export PDF</a>
</form>

<div class="stat">
    <div><span>Jumlah transaksi</span><b><?= $ringkas['n'] ?></b></div>
    <div><span>Total penjualan</span><b><?= rupiah($ringkas['total']) ?></b></div>
    <div><span>Sudah dibayar</span><b><?= rupiah($ringkas['bayar']) ?></b></div>
    <div class="merah"><span>Piutang</span><b><?= rupiah($ringkas['total'] - $ringkas['bayar']) ?></b></div>
    <div><span>Kiriman luar kota</span><b><?= $ringkas['luar'] ?></b></div>
</div>

<div class="baris-2">
    <div class="panel">
        <h2>Per Produk</h2>
        <table class="tabel"><tr><th>Produk</th><th class="kanan">Terjual</th><th class="kanan">Nilai</th></tr>
        <?php $q = db("SELECT pr.nama, SUM(i.jumlah) jml, SUM(i.jumlah*i.harga) nilai FROM penjualan_item i
                       JOIN penjualan p ON p.id=i.penjualan_id JOIN produk pr ON pr.id=i.produk_id
                       WHERE p.tanggal BETWEEN ? AND ? AND p.status_kirim<>'batal' $filterJenis GROUP BY pr.id ORDER BY jml DESC", $tp, ...$pr);
        while ($x = mysqli_fetch_assoc($q)) echo "<tr><td>" . h($x['nama']) . "</td><td class='kanan'>{$x['jml']}</td><td class='kanan'>" . rupiah($x['nilai']) . "</td></tr>"; ?>
        </table>
    </div>
    <div class="panel">
        <h2>Per Sales &amp; Rute</h2>
        <table class="tabel"><tr><th>Sales</th><th>Rute</th><th class="kanan">Kiriman</th><th class="kanan">Nilai</th></tr>
        <?php $q = db("SELECT COALESCE(s.nama,'-') sales, COALESCE(r.nama_rute,'-') rute, COUNT(*) n, SUM(p.total) nilai FROM penjualan p
                       LEFT JOIN users s ON s.id=p.sales_id LEFT JOIN rute r ON r.id=p.rute_id
                       WHERE p.tanggal BETWEEN ? AND ? AND p.status_kirim<>'batal' $filterJenis GROUP BY p.sales_id, p.rute_id ORDER BY nilai DESC", $tp, ...$pr);
        while ($x = mysqli_fetch_assoc($q)) echo "<tr><td>" . h($x['sales']) . "</td><td>" . h($x['rute']) . "</td><td class='kanan'>{$x['n']}</td><td class='kanan'>" . rupiah($x['nilai']) . "</td></tr>"; ?>
        </table>
    </div>
</div>

<div class="panel" style="margin-top:20px">
    <h2>Rincian Penjualan &amp; Distribusi</h2>
    <div class="gulir">
    <table class="tabel">
        <tr><th>No</th><th>Kode</th><th>Tanggal</th><th>Jenis</th><th>Tujuan</th><th>Sales / Rute</th><th class="kanan">Total</th><th class="kanan">Dibayar</th><th>Status</th></tr>
        <?php $no = 1; foreach ($data as $x) { ?>
        <tr><td><?= $no++ ?></td><td><?= h($x['kode']) ?></td><td><?= tgl($x['tanggal']) ?></td>
            <td><?= $x['jenis'] == 'etalase' ? 'Etalase' : 'Distribusi' ?></td>
            <td><?= h($x['tujuan']) ?> <span class="kecil">(<?= h($x['tujuan_kota']) ?>)</span></td>
            <td><?= h($x['sales'] ?: '-') ?> <span class="kecil"><?= h($x['nama_rute']) ?></span></td>
            <td class="kanan"><?= rupiah($x['total']) ?></td><td class="kanan"><?= rupiah($x['terbayar']) ?></td><td><?= badge_kirim($x['status_kirim']) ?></td></tr>
        <?php } if (!$data) echo "<tr><td colspan='9' class='kecil'>Tidak ada data pada periode ini.</td></tr>"; ?>
    </table>
    </div>
</div>
<?php include '_bawah.php'; ?>
