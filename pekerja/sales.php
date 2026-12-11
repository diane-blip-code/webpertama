<?php include '_atas.php';

$bulan = isset($_GET['bulan']) && preg_match('/^\d{4}-\d{2}$/', $_GET['bulan']) ? $_GET['bulan'] : date("Y-m");
?>

<!-- Monitoring sales -->
<div class="panel">
    <h2>Monitoring Sales</h2>
    <form method="GET" class="filter tidak-cetak">
        <div><span class="lbl">Bulan</span><input type="month" name="bulan" value="<?= h($bulan) ?>"></div><button type="submit">Tampilkan</button>
    </form>
    <div class="gulir">
    <table class="tabel">
        <tr><th>Sales</th><th class="kanan">Pengiriman</th><th class="kanan">Omzet</th><th class="kanan">Piutang</th></tr>
        <?php
        $q = db("SELECT u.nama, COUNT(p.id) n, COALESCE(SUM(p.total),0) omzet, COALESCE(SUM(p.terbayar),0) bayar
                 FROM users u LEFT JOIN penjualan p ON p.sales_id=u.id AND DATE_FORMAT(p.tanggal,'%Y-%m')=? AND p.status_kirim<>'batal'
                 WHERE u.role='sales' GROUP BY u.id ORDER BY omzet DESC", "s", $bulan);
        while ($r = mysqli_fetch_assoc($q)) { ?>
        <tr><td><?= h($r['nama']) ?></td><td class="kanan"><?= $r['n'] ?></td>
            <td class="kanan"><?= rupiah($r['omzet']) ?></td>
            <td class="kanan"><b style="color:#C94A45"><?= rupiah($r['omzet'] - $r['bayar']) ?></b></td></tr>
        <?php } ?>
    </table>
    </div>
</div>
<?php include '_bawah.php'; ?>