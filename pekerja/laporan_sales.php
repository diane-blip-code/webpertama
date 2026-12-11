<?php include '_atas.php';
require_once __DIR__ . '/_isi_laporan.php';
// Laporan harian SALES: isi dihitung & masuk ke admin OTOMATIS dari transaksi; sales hanya menambah catatan (opsional).
$uid = (int)$_SESSION['user_login'];
$hari_ini = date("Y-m-d");
$tanggal = $_POST['tanggal'] ?? $_GET['tanggal'] ?? $hari_ini;
if (!tanggal_lapor_valid($tanggal)) $tanggal = $hari_ini;

if (isset($_POST['kirim'])) {
    simpan_laporan_sales($uid, $tanggal, trim($_POST['catatan'] ?? ''));
    selesai('Catatan laporan tersimpan dan sudah masuk ke admin', 'laporan_sales.php?tanggal=' . $tanggal);
}

$d   = data_laporan_sales($uid, $tanggal);
$ada = baris("SELECT catatan, dibuat_pada, diperbarui_pada FROM laporan_sales WHERE tanggal=? AND sales_id=?", "si", $tanggal, $uid);
?>
<form method="GET" class="filter tidak-cetak">
    <div><span class="lbl">Tanggal laporan</span>
        <input type="date" name="tanggal" value="<?= h($tanggal) ?>" min="<?= date('Y-m-d', strtotime('-1 day')) ?>" max="<?= $hari_ini ?>"></div>
    <button type="submit">Tampilkan</button>
    <?= tombol_laporan(http_build_query(['jenis' => 'hari_sales', 'tanggal' => $tanggal])) ?>
    <span class="kecil">Catatan bisa diisi untuk hari ini atau kemarin.</span>
</form>

<div class="stat">
    <div><span>Transaksi</span><b><?= $d['jml_transaksi'] ?></b></div>
    <div><span>Outlet dikunjungi</span><b><?= $d['jml_outlet'] ?></b></div>
    <div><span>Produk terjual</span><b><?= $d['unit_terjual'] ?></b></div>
    <div><span>Total penjualan</span><b><?= rupiah($d['omzet']) ?></b></div>
    <div><span>Pembayaran diterima</span><b><?= rupiah($d['kas_diterima']) ?></b></div>
    <div class="merah"><span>Belum dibayar</span><b><?= rupiah($d['piutang']) ?></b></div>
</div>

<div class="baris-2">
    <div class="panel">
        <h2>Produk Terjual</h2>
        <table class="tabel"><tr><th>Produk</th><th class="kanan">Jumlah</th><th class="kanan">Nilai</th></tr>
        <?php foreach ($d['produk'] as $p) echo "<tr><td>" . h($p['nama']) . "</td><td class='kanan'>{$p['jumlah']}</td><td class='kanan'>" . rupiah($p['nilai']) . "</td></tr>";
        if (!$d['produk']) echo "<tr><td colspan='3' class='kecil'>Belum ada penjualan pada tanggal ini.</td></tr>"; ?>
        </table>
    </div>
    <div class="panel">
        <h2>Kunjungan / Pengiriman</h2>
        <div class="gulir"><table class="tabel"><tr><th>Tujuan</th><th class="kanan">Total</th><th class="kanan">Dibayar</th><th>Status</th></tr>
        <?php foreach ($d['kiriman'] as $k) echo "<tr><td>" . h($k['tujuan']) . "<br><span class='kecil'>" . h($k['kode']) . "</span></td><td class='kanan'>" . rupiah($k['total']) . "</td><td class='kanan'>" . rupiah($k['terbayar']) . "</td><td>" . badge_kirim($k['status']) . "</td></tr>";
        if (!$d['kiriman']) echo "<tr><td colspan='4' class='kecil'>Belum ada transaksi pada tanggal ini.</td></tr>"; ?>
        </table></div>
    </div>
</div>

<div class="panel" style="margin-top:20px">
    <h2>Laporan ke Admin</h2>
    <p class="kecil">Laporan ini otomatis terekap dan langsung masuk ke admin setiap ada transaksi, tidak perlu dikirim manual. Isi catatan di bawah bila ada kendala di lapangan.</p>
    <?php if ($ada) { ?>
        <p class="kecil">Laporan tanggal ini sudah masuk ke admin (<?= date('d/m/Y H:i', strtotime($ada['diperbarui_pada'] ?: $ada['dibuat_pada'])) ?>).</p>
    <?php } ?>
    <form method="POST">
        <input type="hidden" name="tanggal" value="<?= h($tanggal) ?>">
        <label class="lbl">Catatan (kendala di lapangan, outlet tutup, permintaan stok, retur, dll.)</label>
        <textarea name="catatan" rows="3" style="width:100%"><?= h($ada['catatan'] ?? '') ?></textarea>
        <p><button name="kirim"><?= 'Simpan Catatan' ?></button></p>
    </form>
</div>

<div class="panel" style="margin-top:20px">
    <h2>Riwayat Laporan Saya</h2>
    <div class="gulir"><table class="tabel">
        <tr><th>Tanggal</th><th class="kanan">Transaksi</th><th class="kanan">Terjual</th><th class="kanan">Total penjualan</th><th class="kanan">Diterima</th><th>Masuk ke admin</th></tr>
        <?php $q = db("SELECT * FROM laporan_sales WHERE sales_id=? ORDER BY tanggal DESC LIMIT 31", "i", $uid);
        $n = 0; while ($r = mysqli_fetch_assoc($q)) { $n++; ?>
        <tr><td><?= tgl($r['tanggal']) ?></td><td class="kanan"><?= $r['jml_transaksi'] ?></td><td class="kanan"><?= $r['unit_terjual'] ?></td>
            <td class="kanan"><?= rupiah($r['omzet']) ?></td><td class="kanan"><?= rupiah($r['kas_diterima']) ?></td>
            <td class="kecil"><?= date('d/m H:i', strtotime($r['diperbarui_pada'] ?: $r['dibuat_pada'])) ?></td></tr>
        <?php } if (!$n) echo "<tr><td colspan='6' class='kecil'>Belum ada laporan.</td></tr>"; ?>
    </table></div>
</div>
<?php include '_bawah.php'; ?>