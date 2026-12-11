<?php include '_atas.php';

$cari = trim($_GET['cari'] ?? "");
$l = "%$cari%";
$limit = 10;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$start = ($page - 1) * $limit;

$total = baris("SELECT COUNT(*) n FROM users WHERE role='pelanggan' AND (nama LIKE ? OR username LIKE ?)", "ss", $l, $l)['n'];
$totalPage = max(1, ceil($total / $limit));
$qs = http_build_query(['cari' => $cari]);

$list = db("SELECT u.id, u.nama, u.username,
            (SELECT CONCAT(a.alamat, ', ', a.kota) FROM alamat_pelanggan a WHERE a.user_id=u.id ORDER BY a.utama DESC, a.id LIMIT 1) alamat,
            (SELECT COUNT(*) FROM penjualan p WHERE p.pelanggan_id=u.id AND p.status_kirim<>'batal') pesanan,
            (SELECT COALESCE(SUM(p.total),0) FROM penjualan p WHERE p.pelanggan_id=u.id AND p.status_kirim<>'batal') belanja
            FROM users u WHERE u.role='pelanggan' AND (u.nama LIKE ? OR u.username LIKE ?)
            ORDER BY u.nama LIMIT ?, ?", "ssii", $l, $l, $start, $limit);
$semua = baris("SELECT COUNT(*) n FROM users WHERE role='pelanggan'")['n'];
?>
<div class="stat">
    <div><span>Total pelanggan terdaftar</span><b><?= $semua ?></b></div>
</div>

<div class="panel">
    <h2>Data Pelanggan</h2>
    <form method="GET" class="filter tidak-cetak">
        <div><span class="lbl">Cari</span><input type="text" name="cari" value="<?= h($cari) ?>" placeholder="nama / username"></div>
        <button type="submit">Cari</button>
    </form>
    <div class="gulir">
    <table class="tabel">
        <tr><th>No</th><th>Nama</th><th>Username</th><th>Alamat Utama</th><th class="kanan">Pesanan</th><th class="kanan">Total Belanja</th></tr>
        <?php $no = $start + 1; $ada = false;
        while ($r = mysqli_fetch_assoc($list)) { $ada = true; ?>
        <tr><td><?= $no++ ?></td><td><?= h($r['nama']) ?></td><td><?= h($r['username']) ?></td>
            <td><?= h($r['alamat'] ?: '-') ?></td><td class="kanan"><?= $r['pesanan'] ?></td><td class="kanan"><?= rupiah($r['belanja']) ?></td></tr>
        <?php }
        if (!$ada) echo "<tr><td colspan='6' class='kecil'>Belum ada data pelanggan.</td></tr>"; ?>
    </table>
    </div>
    <div class="paging">
        <b>Total</b> <?= $total ?> pelanggan
        <?php if ($page > 1) { ?><a href="?page=<?= $page - 1 ?>&<?= $qs ?>">Prev</a><?php } ?>
        Halaman <?= $page ?> dari <?= $totalPage ?>
        <?php if ($page < $totalPage) { ?><a href="?page=<?= $page + 1 ?>&<?= $qs ?>">Next</a><?php } ?>
    </div>
    <p class="kecil">Pelanggan mendaftar sendiri lewat halaman Daftar. Total belanja tidak menghitung pesanan yang dibatalkan.</p>
</div>
<?php include '_bawah.php'; ?>
