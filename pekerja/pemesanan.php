<?php include '_atas.php';
pastikan_kolom_bukti();

// Hapus pesanan dari halaman Pesanan Masuk.
// Hanya pesanan baru/batal tanpa pembayaran yang boleh dihapus.
if (isset($_POST['hapus_pesanan'])) {
    $id = (int)$_POST['hapus_pesanan'];
    $conn->begin_transaction();
    try {
        $p = baris("SELECT id, status_kirim, terbayar FROM penjualan WHERE id=? AND jenis='etalase' FOR UPDATE", "i", $id);
        if (!$p) {
            $conn->rollback();
            selesai('Pesanan tidak ditemukan.', 'pemesanan.php');
        }
        if (!in_array($p['status_kirim'], ['baru', 'batal'], true)) {
            $conn->rollback();
            selesai('Hanya pesanan berstatus Baru atau Batal yang dapat dihapus.', 'pemesanan.php');
        }
        $bayar = baris("SELECT COUNT(*) n FROM pembayaran WHERE penjualan_id=?", "i", $id);
        if ((int)$p['terbayar'] > 0 || (int)$bayar['n'] > 0) {
            $conn->rollback();
            selesai('Pesanan yang sudah memiliki pembayaran tidak dapat dihapus.', 'pemesanan.php');
        }

        // Pesanan yang belum dibatalkan masih memegang stok, jadi kembalikan stoknya.
        if ($p['status_kirim'] !== 'batal') {
            kembalikan_semua_stok($id);
        }
        db("DELETE FROM penjualan_item WHERE penjualan_id=?", "i", $id);
        db("DELETE FROM penjualan WHERE id=?", "i", $id);
        $conn->commit();
        selesai('Pesanan berhasil dihapus.', 'pemesanan.php');
    } catch (Throwable $e) {
        $conn->rollback();
        selesai('Pesanan gagal dihapus. Silakan coba lagi.', 'pemesanan.php');
    }
}

$status = $_GET['status'] ?? ""; $cari = trim($_GET['cari'] ?? "");
$where = "WHERE p.jenis='etalase'"; $tp = ""; $pr = [];
if (isset($LABEL_KIRIM[$status])) { $where .= " AND p.status_kirim=?"; $tp .= "s"; $pr[] = $status; }
if ($cari != "") {
    $where .= " AND (p.kode LIKE ? OR p.tujuan_nama LIKE ? OR u.nama LIKE ?)";
    $tp .= "sss"; $l = "%$cari%"; array_push($pr, $l, $l, $l);
}
$from = "FROM penjualan p LEFT JOIN users u ON u.id=p.pelanggan_id";
$limit = 10;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$start = ($page - 1) * $limit;
$total = baris("SELECT COUNT(*) n $from $where", $tp, ...$pr)['n'];
$totalPage = max(1, ceil($total / $limit));
$qs = http_build_query(['status' => $status, 'cari' => $cari]);

$pr[] = $start; $pr[] = $limit;
$list = db("SELECT p.*, u.nama pelanggan,
            (SELECT GROUP_CONCAT(CONCAT(pr.nama,' x',i.jumlah) SEPARATOR ', ') FROM penjualan_item i JOIN produk pr ON pr.id=i.produk_id WHERE i.penjualan_id=p.id) isi
            $from $where ORDER BY p.id DESC LIMIT ?, ?", $tp . "ii", ...$pr);

$hit = [];
$q = mysqli_query($conn, "SELECT status_kirim, COUNT(*) n FROM penjualan WHERE jenis='etalase' GROUP BY status_kirim");
while ($x = mysqli_fetch_assoc($q)) $hit[$x['status_kirim']] = $x['n'];
?>
<div class="stat">
    <div class="merah"><span>Pesanan baru</span><b><?= $hit['baru'] ?? 0 ?></b></div>
    <div><span>Diproses</span><b><?= $hit['diproses'] ?? 0 ?></b></div>
    <div><span>Dikirim</span><b><?= $hit['dikirim'] ?? 0 ?></b></div>
    <div><span>Selesai</span><b><?= $hit['diterima'] ?? 0 ?></b></div>
</div>

<div class="panel">
    <h2>Pesanan Masuk (pesanan dari etalase pelanggan)</h2>
    <form method="GET" class="filter tidak-cetak">
        <div><span class="lbl">Status</span>
            <select name="status"><option value="">Semua</option>
                <?php foreach ($LABEL_KIRIM as $k => $v) echo "<option value='$k' " . ($status == $k ? 'selected' : '') . ">$v</option>"; ?>
            </select></div>
        <div><span class="lbl">Cari</span><input type="text" name="cari" value="<?= h($cari) ?>" placeholder="kode / nama pemesan"></div>
        <button type="submit">Cari</button>
    </form>
    <div class="gulir">
    <table class="tabel">
        <tr><th>Kode</th><th>Tanggal</th><th>Pemesan &amp; Tujuan</th><th>Isi</th><th class="kanan">Total</th><th>Bukti Bayar</th><th>Status Pesanan</th><th>Aksi</th></tr>
        <?php $ada = false;
        while ($r = mysqli_fetch_assoc($list)) { $ada = true; ?>
        <tr>
            <td><?= h($r['kode']) ?></td>
            <td><?= tgl($r['tanggal']) ?></td>
            <td><b><?= h($r['pelanggan'] ?: $r['tujuan_nama']) ?></b><br>
                <span class="kecil"><?= h($r['tujuan_nama']) ?> &middot; <?= h($r['tujuan_hp']) ?><br><?= h($r['tujuan_alamat']) ?>, <?= h($r['tujuan_kota']) ?><?= $r['luar_kota'] ? " &middot; <b>luar kota</b>" : "" ?><br><?= h($r['ekspedisi']) ?></span></td>
            <td><?= h($r['isi']) ?><br><span class="kecil">Ongkir <?= rupiah($r['ongkir']) ?></span></td>
            <td class="kanan"><?= rupiah($r['total']) ?><br><span class="kecil">Terbayar <?= rupiah($r['terbayar']) ?></span></td>
            <td><?php if (!empty($r['bukti_bayar'])) { ?>
                <a href="../uploads/bukti/<?= h($r['bukti_bayar']) ?>" target="_blank" rel="noopener"><img src="../uploads/bukti/<?= h($r['bukti_bayar']) ?>" alt="Bukti" width="56" style="border-radius:6px;display:block"></a>
                <span class="kecil"><?= date("d/m H:i", strtotime($r['bukti_waktu'])) ?></span>
            <?php } else { echo "<span class='kecil'>Belum ada</span>"; } ?></td>
            <td>
                <?= badge_kirim($r['status_kirim']) ?>
                <?php if (!empty($r['resi'])) { ?><br><span class="kecil">Resi: <?= h($r['resi']) ?></span><?php } ?>
            </td>
            <td>
                <?php if (in_array($r['status_kirim'], ['baru', 'batal'], true) && (int)$r['terbayar'] === 0) { ?>
                <form method="POST" onsubmit="return confirm('Yakin ingin menghapus pesanan ini? Tindakan ini tidak bisa dibatalkan.');">
                    <button type="submit" name="hapus_pesanan" value="<?= (int)$r['id'] ?>" class="btn-kecil" style="background:#dc3545;color:#fff">Hapus</button>
                </form>
                <?php } else { ?><span class="kecil">Tidak bisa dihapus</span><?php } ?>
            </td>
        </tr>
        <?php }
        if (!$ada) echo "<tr><td colspan='8' class='kecil'>Belum ada pesanan.</td></tr>"; ?>
    </table>
    </div>
    <div class="paging">
        <b>Total</b> <?= $total ?> pesanan
        <?php if ($page > 1) { ?><a href="?page=<?= $page - 1 ?>&<?= $qs ?>">Prev</a><?php } ?>
        Halaman <?= $page ?> dari <?= $totalPage ?>
        <?php if ($page < $totalPage) { ?><a href="?page=<?= $page + 1 ?>&<?= $qs ?>">Next</a><?php } ?>
    </div>
    <p class="kecil">Admin memantau pesanan dan memeriksa pembayaran di menu Pembayaran. Setelah lunas, Gudang menyiapkan dan mengirim pesanan melalui menu Pesanan Masuk dan Persiapan Pesanan. Pembatalan mengembalikan stok otomatis.</p>
</div>
<?php include '_bawah.php'; ?>