<?php include '_atas.php';
require_once __DIR__ . '/_isi_laporan.php';
// Laporan harian PRODUKSI gudang: stok masuk (hasil produksi), stok keluar, barang keluar untuk penjualan, dan stok akhir.
// Satu laporan per tanggal untuk seluruh gudang (terekap otomatis; catatan bisa diisi petugas gudang mana pun).
$uid = (int)$_SESSION['user_login'];
$hari_ini = date("Y-m-d");
$tanggal = $_POST['tanggal'] ?? $_GET['tanggal'] ?? $hari_ini;
if (!tanggal_lapor_valid($tanggal)) $tanggal = $hari_ini;

if (isset($_POST['kirim'])) {
    simpan_laporan_produksi($uid, $tanggal, trim($_POST['catatan'] ?? ''));
    selesai('Catatan laporan tersimpan dan sudah masuk ke admin', 'laporan_produksi.php?tanggal=' . $tanggal);
}

$d   = data_laporan_produksi($tanggal);
$ada = baris("SELECT l.catatan, l.dibuat_pada, l.diperbarui_pada, u.nama FROM laporan_produksi l LEFT JOIN users u ON u.id=l.gudang_id WHERE l.tanggal=?", "s", $tanggal);
?>
<form method="GET" class="filter tidak-cetak">
    <div><span class="lbl">Tanggal laporan</span>
        <input type="date" name="tanggal" value="<?= h($tanggal) ?>" min="<?= date('Y-m-d', strtotime('-1 day')) ?>" max="<?= $hari_ini ?>"></div>
    <button type="submit">Tampilkan</button>
    <?= tombol_laporan(http_build_query(['jenis' => 'hari_produksi', 'tanggal' => $tanggal])) ?>
    <span class="kecil">Catatan bisa diisi untuk hari ini atau kemarin.</span>
</form>

<div class="stat">
    <div><span>Produksi masuk gudang</span><b><?= $d['produksi'] ?></b></div>
    <div><span>Nilai produksi (harga beli)</span><b><?= rupiah($d['nilai_produksi']) ?></b></div>
    <div><span>Keluar untuk penjualan</span><b><?= $d['terjual'] ?></b></div>
    <div class="merah"><span>Rusak / dibuang</span><b><?= $d['stok_keluar'] ?></b></div>
    <div><span>Stok layak jual (saat ini)</span><b><?= $d['stok_akhir'] ?></b></div>
</div>

<div class="panel">
    <h2>Rincian per Produk</h2>
    <div class="gulir"><table class="tabel">
        <tr><th>Produk</th><th class="kanan">Produksi masuk</th><th class="kanan">Terjual</th><th class="kanan">Rusak / dibuang</th><th class="kanan">Stok layak</th><th class="kanan">Stok kedaluwarsa</th></tr>
        <?php foreach ($d['produk'] as $p) echo "<tr><td>" . h($p['nama']) . "</td><td class='kanan'>{$p['masuk']}</td><td class='kanan'>{$p['terjual']}</td><td class='kanan'>{$p['keluar']}</td><td class='kanan'>{$p['stok']}</td><td class='kanan'>{$p['kedaluwarsa']}</td></tr>";
        if (!$d['produk']) echo "<tr><td colspan='6' class='kecil'>Belum ada aktivitas stok pada tanggal ini.</td></tr>"; ?>
    </table></div>
    <p class="kecil">Stok layak &amp; kedaluwarsa adalah kondisi saat laporan terakhir diperbarui. Produksi masuk diambil dari menu Stok Masuk, rusak/dibuang dari Stok Keluar.</p>
</div>

<?php if ($d['alasan']) { ?>
<div class="panel" style="margin-top:20px">
    <h2>Rincian Stok Keluar</h2>
    <table class="tabel"><tr><th>Produk</th><th class="kanan">Jumlah</th><th>Alasan</th></tr>
    <?php foreach ($d['alasan'] as $a) echo "<tr><td>" . h($a['nama']) . "</td><td class='kanan'>{$a['jumlah']}</td><td>" . h($a['alasan']) . "</td></tr>"; ?>
    </table>
</div>
<?php } ?>

<div class="panel" style="margin-top:20px">
    <h2>Laporan ke Admin</h2>
    <p class="kecil">Laporan produksi gudang otomatis terekap dan langsung masuk ke admin setiap ada stok masuk, stok keluar, atau penjualan, tidak perlu dikirim manual. Isi catatan di bawah bila ada kendala produksi.</p>
    <?php if ($ada) { ?>
        <p class="kecil">Laporan tanggal ini sudah masuk ke admin (pelapor: <?= h($ada['nama'] ?: '-') ?>, <?= date('d/m/Y H:i', strtotime($ada['diperbarui_pada'] ?: $ada['dibuat_pada'])) ?>).</p>
    <?php } ?>
    <form method="POST">
        <input type="hidden" name="tanggal" value="<?= h($tanggal) ?>">
        <label class="lbl">Catatan produksi (bahan, mesin, kendala, hasil gagal, dll.)</label>
        <textarea name="catatan" rows="3" style="width:100%"><?= h($ada['catatan'] ?? '') ?></textarea>
        <p><button name="kirim"><?= 'Simpan Catatan' ?></button></p>
    </form>
</div>

<div class="panel" style="margin-top:20px">
    <h2>Riwayat Laporan Produksi</h2>
    <div class="gulir"><table class="tabel">
        <tr><th>Tanggal</th><th class="kanan">Produksi</th><th class="kanan">Terjual</th><th class="kanan">Rusak/dibuang</th><th>Pelapor</th></tr>
        <?php $q = db("SELECT l.*, u.nama FROM laporan_produksi l LEFT JOIN users u ON u.id=l.gudang_id ORDER BY l.tanggal DESC LIMIT 31");
        $n = 0; while ($r = mysqli_fetch_assoc($q)) { $n++; ?>
        <tr><td><?= tgl($r['tanggal']) ?></td><td class="kanan"><?= $r['produksi'] ?></td><td class="kanan"><?= $r['terjual'] ?></td><td class="kanan"><?= $r['stok_keluar'] ?></td><td><?= h($r['nama'] ?: '-') ?></td></tr>
        <?php } if (!$n) echo "<tr><td colspan='5' class='kecil'>Belum ada laporan.</td></tr>"; ?>
    </table></div>
</div>
<?php include '_bawah.php'; ?>