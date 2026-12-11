<?php include '_atas.php';

$cari = trim($_GET['cari'] ?? "");
$status = ($_GET['status'] ?? "") == 'telat' ? 'telat' : "";
$l = "%$cari%";

$tot   = baris("SELECT COALESCE(SUM(total-terbayar),0) t, COUNT(*) n FROM penjualan WHERE status_kirim<>'batal' AND total>terbayar");
$lewat = baris("SELECT COALESCE(SUM(total-terbayar),0) t, COUNT(*) n FROM penjualan WHERE status_kirim<>'batal' AND total>terbayar AND jatuh_tempo < CURDATE()");

$where = "p.status_kirim<>'batal' AND p.total>p.terbayar AND (p.kode LIKE ? OR COALESCE(o.nama,p.tujuan_nama) LIKE ?)";
if ($status == 'telat') $where .= " AND p.jatuh_tempo < CURDATE()";
$q = db("SELECT p.*, COALESCE(o.nama, p.tujuan_nama, '-') tujuan, DATEDIFF(CURDATE(), p.jatuh_tempo) telat
         FROM penjualan p LEFT JOIN outlet o ON o.id=p.outlet_id
         WHERE $where ORDER BY (p.jatuh_tempo IS NULL), p.jatuh_tempo ASC, p.id DESC", "ss", $l, $l);
?>
<div class="stat">
    <div class="merah"><span>Total piutang berjalan</span><b><?= rupiah($tot['t']) ?></b></div>
    <div><span>Transaksi belum lunas</span><b><?= $tot['n'] ?></b></div>
    <div class="merah"><span>Piutang lewat jatuh tempo</span><b><?= rupiah($lewat['t']) ?> (<?= $lewat['n'] ?>)</b></div>
</div>

<div class="panel">
    <h2>Piutang</h2>
    <form method="GET" class="filter tidak-cetak">
        <div><span class="lbl">Tampilkan</span>
            <select name="status"><option value="">Semua piutang</option>
                <option value="telat" <?= $status == 'telat' ? 'selected' : '' ?>>Lewat jatuh tempo</option></select></div>
        <div style="flex:1"><span class="lbl">Cari</span><input type="text" name="cari" value="<?= h($cari) ?>" placeholder="kode / nama tujuan" style="width:100%"></div>
        <button type="submit">Cari</button>
        <?php if ($cari != "" || $status != "") { ?><a class="btn btn-abu" href="piutang.php">Reset</a><?php } ?>
    </form>
    <div class="gulir">
    <table class="tabel">
        <tr><th>Kode</th><th>Tujuan</th><th>Jatuh tempo</th><th class="kanan">Total</th><th class="kanan">Dibayar</th><th class="kanan">Sisa</th><th>Aksi</th></tr>
        <?php $ada = false;
        while ($r = mysqli_fetch_assoc($q)) { $ada = true; $sisa = $r['total'] - $r['terbayar']; ?>
        <tr>
            <td><?= h($r['kode']) ?><br><span class="kecil"><?= tgl($r['tanggal']) ?> &middot; <?= $r['jenis'] == 'etalase' ? 'Etalase' : 'Distribusi' ?></span></td>
            <td><?= h($r['tujuan']) ?></td>
            <td><?= tgl($r['jatuh_tempo']) ?>
                <?php if ($r['jatuh_tempo'] && $r['telat'] > 0) echo "<br><span class='badge b-telat'>Telat {$r['telat']} hari</span>"; ?></td>
            <td class="kanan"><?= rupiah($r['total']) ?></td>
            <td class="kanan"><?= rupiah($r['terbayar']) ?></td>
            <td class="kanan"><b style="color:#C94A45"><?= rupiah($sisa) ?></b></td>
            <td class="aksi"><a class="btn btn-kecil btn-abu" href="pembayaran.php?cari=<?= urlencode($r['kode']) ?>">Catat Bayar</a></td>
        </tr>
        <?php }
        if (!$ada) echo "<tr><td colspan='7' class='kecil'>" . ($cari != "" || $status != "" ? "Piutang tidak ditemukan." : "Tidak ada piutang. Semua transaksi sudah lunas.") . "</td></tr>"; ?>
    </table>
    </div>
    <p class="kecil">Urut dari jatuh tempo terdekat. Pencatatan pembayaran/cicilan dilakukan di menu Pembayaran.</p>
</div>
<?php include '_bawah.php'; ?>