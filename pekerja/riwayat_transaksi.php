<?php include '_atas.php';

$dari   = $_GET['dari'] ?? "";
$sampai = $_GET['sampai'] ?? "";
$jenis  = in_array($_GET['jenis'] ?? "", ['Penjualan', 'Pembayaran']) ? $_GET['jenis'] : "";
$cari   = trim($_GET['cari'] ?? "");

// Gabungan: setiap penjualan + setiap pembayaran, diurutkan dari yang terbaru
$union = "SELECT p.tanggal tgl, 1 urut, p.id rid, p.kode, COALESCE(o.nama, p.tujuan_nama, '-') tujuan, 'Penjualan' jenis, p.total jumlah,
                 CONCAT(IF(p.jenis='etalase','Etalase','Distribusi'), ' - ', p.status_kirim) ket
          FROM penjualan p LEFT JOIN outlet o ON o.id=p.outlet_id
          UNION ALL
          SELECT b.tanggal, 2, b.id, p.kode, COALESCE(o.nama, p.tujuan_nama, '-'), 'Pembayaran', b.jumlah,
                 CONCAT(b.metode, IF(b.catatan IS NULL OR b.catatan = '', '', CONCAT(' - ', b.catatan)))
          FROM pembayaran b JOIN penjualan p ON p.id=b.penjualan_id LEFT JOIN outlet o ON o.id=p.outlet_id";

$where = "WHERE 1=1"; $tp = ""; $pr = [];
if ($dari != "")   { $where .= " AND tgl >= ?"; $tp .= "s"; $pr[] = $dari; }
if ($sampai != "") { $where .= " AND tgl <= ?"; $tp .= "s"; $pr[] = $sampai; }
if ($jenis != "")  { $where .= " AND jenis = ?"; $tp .= "s"; $pr[] = $jenis; }
if ($cari != "")   { $where .= " AND (kode LIKE ? OR tujuan LIKE ?)"; $tp .= "ss"; $l = "%$cari%"; array_push($pr, $l, $l); }

$limit = 15;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$start = ($page - 1) * $limit;
$total = baris("SELECT COUNT(*) n FROM ($union) x $where", $tp, ...$pr)['n'];
$totalPage = max(1, ceil($total / $limit));
$qs = http_build_query(['dari' => $dari, 'sampai' => $sampai, 'jenis' => $jenis, 'cari' => $cari]);

$pr[] = $start; $pr[] = $limit;
$list = db("SELECT * FROM ($union) x $where ORDER BY tgl DESC, rid DESC, urut DESC LIMIT ?, ?", $tp . "ii", ...$pr);
?>
<div class="panel">
    <h2>Riwayat Transaksi</h2>
    <form method="GET" class="filter tidak-cetak">
        <div><span class="lbl">Dari</span><input type="date" name="dari" value="<?= h($dari) ?>"></div>
        <div><span class="lbl">Sampai</span><input type="date" name="sampai" value="<?= h($sampai) ?>"></div>
        <div><span class="lbl">Jenis</span><select name="jenis"><option value="">Semua</option>
            <option value="Penjualan" <?= $jenis == 'Penjualan' ? 'selected' : '' ?>>Penjualan</option>
            <option value="Pembayaran" <?= $jenis == 'Pembayaran' ? 'selected' : '' ?>>Pembayaran</option></select></div>
        <div style="flex:1"><span class="lbl">Cari</span><input type="text" name="cari" value="<?= h($cari) ?>" placeholder="kode / nama tujuan" style="width:100%"></div>
        <button type="submit">Tampilkan</button>
        <a class="btn btn-abu" href="riwayat_transaksi.php">Reset</a>
    </form>
    <div class="gulir">
    <table class="tabel">
        <tr><th>Tanggal</th><th>Jenis</th><th>Kode transaksi</th><th>Tujuan</th><th class="kanan">Jumlah</th><th>Keterangan</th></tr>
        <?php $ada = false;
        while ($r = mysqli_fetch_assoc($list)) { $ada = true; ?>
        <tr>
            <td><?= tgl($r['tgl']) ?></td>
            <td><span class="badge <?= $r['jenis'] == 'Pembayaran' ? '' : 'b-diproses' ?>"><?= h($r['jenis']) ?></span></td>
            <td><?= h($r['kode']) ?></td>
            <td><?= h($r['tujuan']) ?></td>
            <td class="kanan"><?= rupiah($r['jumlah']) ?></td>
            <td><?= h(ucfirst($r['ket'])) ?></td>
        </tr>
        <?php }
        if (!$ada) echo "<tr><td colspan='6' class='kecil'>Belum ada riwayat transaksi pada filter ini.</td></tr>"; ?>
    </table>
    </div>
    <div class="paging">
        <b>Total</b> <?= $total ?> catatan
        <?php if ($page > 1) { ?><a href="?page=<?= $page - 1 ?>&<?= $qs ?>">Prev</a><?php } ?>
        Halaman <?= $page ?> dari <?= $totalPage ?>
        <?php if ($page < $totalPage) { ?><a href="?page=<?= $page + 1 ?>&<?= $qs ?>">Next</a><?php } ?>
    </div>
    <p class="kecil">Menampilkan semua penjualan (termasuk yang dibatalkan) dan semua pembayaran, terbaru di atas.</p>
</div>
<?php include '_bawah.php'; ?>