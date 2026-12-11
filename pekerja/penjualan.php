<?php include '_atas.php';

$dari   = $_GET['dari'] ?? date("Y-m-01");
$sampai = $_GET['sampai'] ?? date("Y-m-d");
$jenis  = $_GET['jenis'] ?? "";
$bayar  = $_GET['bayar'] ?? "";
$cari   = trim($_GET['cari'] ?? "");

$where = "WHERE p.tanggal BETWEEN ? AND ? AND p.status_kirim<>'batal'"; $tp = "ss"; $pr = [$dari, $sampai];
if (in_array($jenis, ['distribusi', 'etalase'])) { $where .= " AND p.jenis=?"; $tp .= "s"; $pr[] = $jenis; }
if ($bayar == 'lunas')      $where .= " AND p.total<=p.terbayar";
elseif ($bayar == 'belum')  $where .= " AND p.total>p.terbayar";
if ($cari != "") {
    $where .= " AND (p.kode LIKE ? OR COALESCE(o.nama, p.tujuan_nama) LIKE ?)";
    $tp .= "ss"; $l = "%$cari%"; array_push($pr, $l, $l);
}
$from = "FROM penjualan p LEFT JOIN outlet o ON o.id=p.outlet_id";
$ring = baris("SELECT COUNT(*) n, COALESCE(SUM(p.total),0) t, COALESCE(SUM(p.terbayar),0) b $from $where", $tp, ...$pr);

$limit = 10;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$start = ($page - 1) * $limit;
$totalPage = max(1, ceil($ring['n'] / $limit));
$qs = http_build_query(['dari' => $dari, 'sampai' => $sampai, 'jenis' => $jenis, 'bayar' => $bayar, 'cari' => $cari]);

$pr[] = $start; $pr[] = $limit;
$list = db("SELECT p.*, COALESCE(o.nama, p.tujuan_nama, '-') tujuan,
            (SELECT GROUP_CONCAT(CONCAT(pr.nama,' x',i.jumlah) SEPARATOR ', ') FROM penjualan_item i JOIN produk pr ON pr.id=i.produk_id WHERE i.penjualan_id=p.id) isi
            $from $where ORDER BY p.tanggal DESC, p.id DESC LIMIT ?, ?", $tp . "ii", ...$pr);
?>
<div class="stat">
    <div><span>Jumlah transaksi</span><b><?= $ring['n'] ?></b></div>
    <div><span>Total penjualan</span><b><?= rupiah($ring['t']) ?></b></div>
    <div><span>Sudah dibayar</span><b><?= rupiah($ring['b']) ?></b></div>
    <div class="merah"><span>Belum dibayar</span><b><?= rupiah($ring['t'] - $ring['b']) ?></b></div>
</div>

<div class="panel">
    <h2>Pencatatan Penjualan</h2>
    <form method="GET" class="filter tidak-cetak">
        <div><span class="lbl">Dari</span><input type="date" name="dari" value="<?= h($dari) ?>"></div>
        <div><span class="lbl">Sampai</span><input type="date" name="sampai" value="<?= h($sampai) ?>"></div>
        <div><span class="lbl">Jenis</span><select name="jenis"><option value="">Semua</option>
            <option value="distribusi" <?= $jenis == 'distribusi' ? 'selected' : '' ?>>Distribusi</option>
            <option value="etalase" <?= $jenis == 'etalase' ? 'selected' : '' ?>>Pesanan etalase</option></select></div>
        <div><span class="lbl">Pembayaran</span><select name="bayar"><option value="">Semua</option>
            <option value="lunas" <?= $bayar == 'lunas' ? 'selected' : '' ?>>Lunas</option>
            <option value="belum" <?= $bayar == 'belum' ? 'selected' : '' ?>>Belum lunas</option></select></div>
        <div><span class="lbl">Cari</span><input type="text" name="cari" value="<?= h($cari) ?>" placeholder="kode / tujuan"></div>
        <button type="submit">Tampilkan</button>
        <a class="btn btn-merah" href="distribusi.php">+ Catat Penjualan Baru</a>
    </form>
    <div class="gulir">
    <table class="tabel">
        <tr><th>Kode</th><th>Tanggal</th><th>Tujuan</th><th>Isi</th><th class="kanan">Total</th><th class="kanan">Terbayar</th><th>Pembayaran</th><th>Pengiriman</th></tr>
        <?php $ada = false;
        while ($r = mysqli_fetch_assoc($list)) { $ada = true; $lunas = $r['total'] <= $r['terbayar']; ?>
        <tr>
            <td><?= h($r['kode']) ?><br><span class="kecil"><?= $r['jenis'] == 'etalase' ? 'Etalase' : 'Distribusi' ?></span></td>
            <td><?= tgl($r['tanggal']) ?></td>
            <td><?= h($r['tujuan']) ?><br><span class="kecil"><?= h($r['tujuan_kota']) ?></span></td>
            <td><?= h($r['isi']) ?></td>
            <td class="kanan"><?= rupiah($r['total']) ?></td>
            <td class="kanan"><?= rupiah($r['terbayar']) ?></td>
            <td><span class="badge <?= $lunas ? '' : 'b-telat' ?>"><?= $lunas ? 'Lunas' : 'Belum lunas' ?></span></td>
            <td><?= badge_kirim($r['status_kirim']) ?></td>
        </tr>
        <?php }
        if (!$ada) echo "<tr><td colspan='8' class='kecil'>Tidak ada data penjualan pada filter ini.</td></tr>"; ?>
    </table>
    </div>
    <div class="paging">
        <b>Total</b> <?= $ring['n'] ?> transaksi
        <?php if ($page > 1) { ?><a href="?page=<?= $page - 1 ?>&<?= $qs ?>">Prev</a><?php } ?>
        Halaman <?= $page ?> dari <?= $totalPage ?>
        <?php if ($page < $totalPage) { ?><a href="?page=<?= $page + 1 ?>&<?= $qs ?>">Next</a><?php } ?>
    </div>
    <p class="kecil">Pesanan yang dibatalkan tidak dihitung. Untuk mengubah status pengiriman, buka menu Distribusi atau Pesanan Masuk.</p>
</div>
<?php include '_bawah.php'; ?>