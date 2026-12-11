<?php include '_atas.php';

pastikan_kolom_bukti();
// Gudang hanya mulai menyiapkan pesanan online setelah pembayaran lunas.
// Alur: Baru -> (lunas) Diproses -> Dikirim -> Selesai (dikonfirmasi pelanggan).
if (isset($_POST['id'])) {
    $p = baris("SELECT id, jenis, total, terbayar, bukti_bayar FROM penjualan WHERE id=? AND status_kirim='baru'", "i", (int)$_POST['id']);
    if (!$p) selesai('Pesanan tidak ditemukan atau sudah disiapkan', 'pesanan_masuk.php');
    if ($p['jenis'] == 'etalase' && (int)$p['terbayar'] < (int)$p['total'])
        selesai('Pesanan online belum lunas. Admin perlu memeriksa bukti transfer dan mencatat pembayaran di menu Pembayaran.', 'pesanan_masuk.php');
    db("UPDATE penjualan SET status_kirim='diproses' WHERE id=? AND status_kirim='baru'", "i", $p['id']);
    selesai('Pesanan dipindahkan ke tahap persiapan', 'pesanan_masuk.php');
}

// Ambil pesanan baru per jenis: 'etalase' = pesanan online, 'distribusi' = pesanan distribusi (sales/outlet)
function ambil_pesanan_baru($conn, $jenis) {
    return db("SELECT j.id, j.kode, j.tanggal, j.total, j.terbayar, j.bukti_bayar, j.tujuan_nama, j.tujuan_kota, j.ekspedisi, j.luar_kota,
            MAX(u.nama) sales_nama,
            GROUP_CONCAT(CONCAT(p.nama,' x',i.jumlah) SEPARATOR ', ') isi
        FROM penjualan j
        JOIN penjualan_item i ON i.penjualan_id=j.id
        JOIN produk p ON p.id=i.produk_id
        LEFT JOIN users u ON u.id=j.sales_id
        WHERE j.status_kirim='baru' AND j.jenis=?
        GROUP BY j.id ORDER BY j.id", "s", $jenis);
}
$online     = ambil_pesanan_baru($conn, 'etalase');
$distribusi = ambil_pesanan_baru($conn, 'distribusi');
?>
<div class="stat">
    <div class="merah"><span>Pesanan online baru</span><b><?= mysqli_num_rows($online) ?></b></div>
    <div class="merah"><span>Pesanan distribusi baru</span><b><?= mysqli_num_rows($distribusi) ?></b></div>
</div>

<div class="panel">
    <h2>Pesanan Online Siap Diproses</h2><p class='kecil'>Pesanan baru dapat disiapkan setelah Admin mencatat pembayaran hingga lunas.</p>
    <div class="gulir"><table class="tabel">
        <tr><th>Kode</th><th>Tanggal</th><th>Pemesan &amp; Tujuan</th><th>Barang</th><th>Aksi</th></tr>
        <?php while ($r = mysqli_fetch_assoc($online)) { ?>
        <tr>
            <td><?= h($r['kode']) ?></td>
            <td><?= tgl($r['tanggal']) ?></td>
            <td><b><?= h($r['tujuan_nama']) ?></b><br>
                <span class="kecil"><?= h($r['tujuan_kota']) ?><?= $r['luar_kota'] ? ' &middot; <b>luar kota</b>' : '' ?><?= $r['ekspedisi'] ? ' &middot; ' . h($r['ekspedisi']) : '' ?></span></td>
            <td><?= h($r['isi']) ?></td>
            <td><?php if ($r['terbayar'] >= $r['total']) echo "<span class='kecil'>Lunas</span><br>";
                      elseif ($r['bukti_bayar']) echo "<span class='kecil'>Bukti transfer masuk</span><br>"; ?>
                <?php if ((int)$r['terbayar'] >= (int)$r['total']) { ?>
                <form method="POST" onsubmit="return confirm('Mulai siapkan pesanan ini?');"><button name="id" value="<?= (int)$r['id'] ?>">Mulai Siapkan</button></form>
                <?php } else echo "<span class='kecil'>Menunggu pembayaran lunas</span>"; ?></td>
        </tr>
        <?php }
        if (!mysqli_num_rows($online)) echo '<tr><td colspan="5">Tidak ada pesanan online</td></tr>'; ?>
    </table></div>
</div>

<div class="panel">
    <h2>Pesanan Distribusi (outlet / sales)</h2>
    <div class="gulir"><table class="tabel">
        <tr><th>Kode</th><th>Tanggal</th><th>Outlet Tujuan</th><th>Sales</th><th>Barang</th><th>Aksi</th></tr>
        <?php while ($r = mysqli_fetch_assoc($distribusi)) { ?>
        <tr>
            <td><?= h($r['kode']) ?></td>
            <td><?= tgl($r['tanggal']) ?></td>
            <td><b><?= h($r['tujuan_nama']) ?></b><br>
                <span class="kecil"><?= h($r['tujuan_kota']) ?><?= $r['luar_kota'] ? ' &middot; <b>luar kota</b>' : '' ?></span></td>
            <td><?= h($r['sales_nama'] ?: '-') ?></td>
            <td><?= h($r['isi']) ?></td>
            <td><form method="POST"><button name="id" value="<?= $r['id'] ?>">Siapkan</button></form></td>
        </tr>
        <?php }
        if (!mysqli_num_rows($distribusi)) echo '<tr><td colspan="6">Tidak ada pesanan distribusi</td></tr>'; ?>
    </table></div>
</div>
<?php include '_bawah.php';