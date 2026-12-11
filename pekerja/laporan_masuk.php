<?php include '_atas.php';
require_once __DIR__ . '/_isi_laporan.php';
// ADMIN: laporan harian yang masuk dari sales & gudang, plus rekap bulanan otomatis.
$tab = in_array($_GET['tab'] ?? '', ['sales', 'produksi', 'bulanan']) ? $_GET['tab'] : 'sales';
$dari   = $_GET['dari']   ?? date("Y-m-01");
$sampai = $_GET['sampai'] ?? date("Y-m-d");
$sid    = (int)($_GET['sales'] ?? 0);
$bulan  = isset($_GET['bulan']) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $_GET['bulan']) ? $_GET['bulan'] : date("Y-m");
$baru_sales = []; $baru_prod = [];
// Pastikan semua transaksi & stok pada periode yang dilihat sudah terekap otomatis (tanpa menunggu sales / gudang menekan kirim)
if ($tab == 'bulanan') sinkron_laporan($bulan . '-01', date('Y-m-t', strtotime($bulan . '-01')));
else sinkron_laporan($dari, $sampai);

function tab_link($t, $label, $aktif) {
    return "<a class='btn " . ($aktif == $t ? '' : 'btn-abu') . "' href='laporan_masuk.php?tab=$t'>$label</a> ";
}
?>
<div class="tidak-cetak" style="margin-bottom:14px">
    <?= tab_link('sales', 'Laporan Sales', $tab) ?><?= tab_link('produksi', 'Laporan Produksi Gudang', $tab) ?><?= tab_link('bulanan', 'Rekap Bulanan', $tab) ?>
</div>

<?php if ($tab == 'sales') { ?>
<form method="GET" class="filter tidak-cetak">
    <input type="hidden" name="tab" value="sales">
    <div><span class="lbl">Dari</span><input type="date" name="dari" value="<?= h($dari) ?>"></div>
    <div><span class="lbl">Sampai</span><input type="date" name="sampai" value="<?= h($sampai) ?>"></div>
    <div><span class="lbl">Sales</span><select name="sales"><option value="0">Semua sales</option>
        <?php $q = db("SELECT id, nama FROM users WHERE role='sales' ORDER BY nama");
        while ($u = mysqli_fetch_assoc($q)) echo "<option value='{$u['id']}'" . ($sid == $u['id'] ? ' selected' : '') . ">" . h($u['nama']) . "</option>"; ?></select></div>
    <button type="submit">Tampilkan</button>
    <?= tombol_laporan(http_build_query(['jenis' => 'sales', 'dari' => $dari, 'sampai' => $sampai, 'sales' => $sid])) ?>
</form>
<div class="panel"><h2>Laporan Harian Sales</h2><div class="gulir"><table class="tabel">
    <tr><th>Tanggal</th><th>Sales</th><th class="kanan">Transaksi</th><th class="kanan">Outlet</th><th class="kanan">Terjual</th><th class="kanan">Total penjualan</th><th class="kanan">Diterima</th><th class="kanan">Belum dibayar</th><th>Status</th></tr>
    <?php
    $sql = "SELECT l.*, u.nama FROM laporan_sales l LEFT JOIN users u ON u.id=l.sales_id WHERE l.tanggal BETWEEN ? AND ?";
    $q = $sid ? db($sql . " AND l.sales_id=? ORDER BY l.tanggal DESC, u.nama", "ssi", $dari, $sampai, $sid)
              : db($sql . " ORDER BY l.tanggal DESC, u.nama", "ss", $dari, $sampai);
    $n = 0;
    while ($r = mysqli_fetch_assoc($q)) { $n++; if (!$r['dibaca']) $baru_sales[] = (int)$r['id'];
        $d = json_decode((string)$r['detail'], true) ?: []; ?>
    <tr><td><?= tgl($r['tanggal']) ?></td><td><?= h($r['nama'] ?: '-') ?></td><td class="kanan"><?= $r['jml_transaksi'] ?></td><td class="kanan"><?= $r['jml_outlet'] ?></td>
        <td class="kanan"><?= $r['unit_terjual'] ?></td><td class="kanan"><?= rupiah($r['omzet']) ?></td><td class="kanan"><?= rupiah($r['kas_diterima']) ?></td>
        <td class="kanan"><?= rupiah($r['piutang']) ?></td>
        <td><?= $r['dibaca'] ? "<span class='kecil'>Dibaca</span>" : "<span class='badge b-baru'>Baru</span>" ?></td></tr>
    <tr><td colspan="9" style="padding-top:0">
        <details><summary class="kecil">Rincian &amp; catatan<?= $r['catatan'] ? ' (ada catatan)' : '' ?> &middot; masuk <?= date('d/m H:i', strtotime($r['diperbarui_pada'] ?: $r['dibuat_pada'])) ?></summary>
            <p class="tidak-cetak"><?= tombol_laporan(http_build_query(['jenis' => 'hari_sales', 'tanggal' => $r['tanggal'], 'sales' => $r['sales_id']])) ?> <span class="kecil">laporan <?= h($r['nama'] ?: '-') ?> saja</span></p>
            <?php if ($r['catatan']) echo "<p><b>Catatan:</b> " . nl2br(h($r['catatan'])) . "</p>"; ?>
            <table class="tabel"><tr><th>Produk</th><th class="kanan">Jumlah</th><th class="kanan">Nilai</th></tr>
            <?php foreach (($d['produk'] ?? []) as $p) echo "<tr><td>" . h($p['nama']) . "</td><td class='kanan'>{$p['jumlah']}</td><td class='kanan'>" . rupiah($p['nilai']) . "</td></tr>"; ?></table>
            <table class="tabel"><tr><th>Tujuan</th><th>Kode</th><th class="kanan">Total</th><th class="kanan">Dibayar</th></tr>
            <?php foreach (($d['kiriman'] ?? []) as $k) echo "<tr><td>" . h($k['tujuan']) . "</td><td>" . h($k['kode']) . "</td><td class='kanan'>" . rupiah($k['total']) . "</td><td class='kanan'>" . rupiah($k['terbayar']) . "</td></tr>"; ?></table>
        </details></td></tr>
    <?php } if (!$n) echo "<tr><td colspan='9' class='kecil'>Belum ada laporan sales pada periode ini.</td></tr>"; ?>
</table></div></div>

<?php } elseif ($tab == 'produksi') { ?>
<form method="GET" class="filter tidak-cetak">
    <input type="hidden" name="tab" value="produksi">
    <div><span class="lbl">Dari</span><input type="date" name="dari" value="<?= h($dari) ?>"></div>
    <div><span class="lbl">Sampai</span><input type="date" name="sampai" value="<?= h($sampai) ?>"></div>
    <button type="submit">Tampilkan</button>
    <?= tombol_laporan(http_build_query(['jenis' => 'produksi', 'dari' => $dari, 'sampai' => $sampai])) ?>
</form>
<div class="panel"><h2>Laporan Produksi Gudang</h2><div class="gulir"><table class="tabel">
    <tr><th>Tanggal</th><th>Pelapor</th><th class="kanan">Produksi masuk</th><th class="kanan">Nilai produksi</th><th class="kanan">Terjual</th><th class="kanan">Rusak/dibuang</th><th class="kanan">Stok layak</th><th>Status</th></tr>
    <?php
    $q = db("SELECT l.*, u.nama FROM laporan_produksi l LEFT JOIN users u ON u.id=l.gudang_id WHERE l.tanggal BETWEEN ? AND ? ORDER BY l.tanggal DESC", "ss", $dari, $sampai);
    $n = 0;
    while ($r = mysqli_fetch_assoc($q)) { $n++; if (!$r['dibaca']) $baru_prod[] = (int)$r['id'];
        $d = json_decode((string)$r['detail'], true) ?: []; ?>
    <tr><td><?= tgl($r['tanggal']) ?></td><td><?= h($r['nama'] ?: '-') ?></td><td class="kanan"><?= $r['produksi'] ?></td><td class="kanan"><?= rupiah($r['nilai_produksi']) ?></td>
        <td class="kanan"><?= $r['terjual'] ?></td><td class="kanan"><?= $r['stok_keluar'] ?></td><td class="kanan"><?= $r['stok_akhir'] ?></td>
        <td><?= $r['dibaca'] ? "<span class='kecil'>Dibaca</span>" : "<span class='badge b-baru'>Baru</span>" ?></td></tr>
    <tr><td colspan="8" style="padding-top:0">
        <details><summary class="kecil">Rincian &amp; catatan<?= $r['catatan'] ? ' (ada catatan)' : '' ?> &middot; masuk <?= date('d/m H:i', strtotime($r['diperbarui_pada'] ?: $r['dibuat_pada'])) ?></summary>
            <?php if ($r['catatan']) echo "<p><b>Catatan:</b> " . nl2br(h($r['catatan'])) . "</p>"; ?>
            <table class="tabel"><tr><th>Produk</th><th class="kanan">Masuk</th><th class="kanan">Terjual</th><th class="kanan">Rusak/dibuang</th><th class="kanan">Stok layak</th><th class="kanan">Stok kedaluwarsa</th></tr>
            <?php foreach (($d['produk'] ?? []) as $p) echo "<tr><td>" . h($p['nama']) . "</td><td class='kanan'>{$p['masuk']}</td><td class='kanan'>{$p['terjual']}</td><td class='kanan'>{$p['keluar']}</td><td class='kanan'>{$p['stok']}</td><td class='kanan'>{$p['kedaluwarsa']}</td></tr>"; ?></table>
            <?php if (!empty($d['alasan'])) { echo "<p class='kecil'><b>Stok keluar:</b> "; foreach ($d['alasan'] as $a) echo h($a['nama']) . " {$a['jumlah']} (" . h($a['alasan']) . "); "; echo "</p>"; } ?>
        </details></td></tr>
    <?php } if (!$n) echo "<tr><td colspan='8' class='kecil'>Belum ada laporan produksi pada periode ini.</td></tr>"; ?>
</table></div></div>

<?php } else {
    $R = rekap_bulanan($bulan); $ts = $R['tot_sales']; $tp = $R['tot_prod'];
    $nyata = (int)baris("SELECT COALESCE(SUM(total),0) t FROM penjualan WHERE sales_id IS NOT NULL AND status_kirim<>'batal' AND DATE_FORMAT(tanggal,'%Y-%m')=?", "s", $bulan)['t'];
?>
<form method="GET" class="filter tidak-cetak">
    <input type="hidden" name="tab" value="bulanan">
    <div><span class="lbl">Bulan</span><input type="month" name="bulan" value="<?= h($bulan) ?>"></div>
    <button type="submit">Tampilkan</button>
    <?= tombol_laporan(http_build_query(['jenis' => 'bulanan', 'bulan' => $bulan])) ?>
</form>
<h2>Rekap Bulanan &mdash; <?= h(nama_bulan_id($bulan)) ?></h2>

<div class="stat">
    <div><span>Total penjualan (laporan sales)</span><b><?= rupiah($ts['omzet']) ?></b></div>
    <div><span>Pembayaran diterima</span><b><?= rupiah($ts['kas']) ?></b></div>
    <div><span>Produksi masuk gudang</span><b><?= $tp['produksi'] ?> pack</b></div>
    <div class="merah"><span>Rusak / dibuang</span><b><?= $tp['keluar'] ?> pack</b></div>
</div>
<?php if ($nyata > $ts['omzet']) { ?>
<p class="kecil" style="color:#C94A45">Penjualan sales di data transaksi bulan ini <?= rupiah($nyata) ?>, yang sudah masuk lewat laporan harian <?= rupiah($ts['omzet']) ?>. Selisih <?= rupiah($nyata - $ts['omzet']) ?> berarti ada transaksi tanpa sales yang tercatat atau laporan tanggal lama yang sudah tersimpan sebelum transaksinya diubah.</p>
<?php } ?>

<div class="panel"><h2>Penjualan per Sales</h2><div class="gulir"><table class="tabel">
    <tr><th>Sales</th><th class="kanan">Hari lapor</th><th class="kanan">Transaksi</th><th class="kanan">Kunjungan outlet</th><th class="kanan">Terjual</th><th class="kanan">Total penjualan</th><th class="kanan">Diterima</th><th class="kanan">Belum dibayar</th></tr>
    <?php foreach ($R['sales'] as $x) echo "<tr><td>" . h($x['nama']) . "</td><td class='kanan'>{$x['hari']}</td><td class='kanan'>{$x['transaksi']}</td><td class='kanan'>{$x['outlet']}</td><td class='kanan'>{$x['unit']}</td><td class='kanan'>" . rupiah($x['omzet']) . "</td><td class='kanan'>" . rupiah($x['kas']) . "</td><td class='kanan'>" . rupiah($x['piutang']) . "</td></tr>"; ?>
    <tr><th>TOTAL</th><th class="kanan"><?= $ts['hari'] ?></th><th class="kanan"><?= $ts['transaksi'] ?></th><th class="kanan"><?= $ts['outlet'] ?></th><th class="kanan"><?= $ts['unit'] ?></th><th class="kanan"><?= rupiah($ts['omzet']) ?></th><th class="kanan"><?= rupiah($ts['kas']) ?></th><th class="kanan"><?= rupiah($ts['piutang']) ?></th></tr>
</table></div><p class="kecil">&ldquo;Hari lapor&rdquo; pada total = jumlah tanggal yang ada laporan sales-nya.</p></div>

<div class="baris-2" style="margin-top:20px">
    <div class="panel"><h2>Produk Terjual</h2><table class="tabel"><tr><th>Produk</th><th class="kanan">Jumlah</th><th class="kanan">Nilai</th></tr>
        <?php foreach ($R['produk_jual'] as $nm => $x) echo "<tr><td>" . h($nm) . "</td><td class='kanan'>{$x['jumlah']}</td><td class='kanan'>" . rupiah($x['nilai']) . "</td></tr>";
        if (!$R['produk_jual']) echo "<tr><td colspan='3' class='kecil'>Belum ada laporan sales bulan ini.</td></tr>"; ?></table></div>
    <div class="panel"><h2>Penjualan per Hari</h2><div class="gulir"><table class="tabel"><tr><th>Tanggal</th><th class="kanan">Laporan</th><th class="kanan">Transaksi</th><th class="kanan">Total penjualan</th><th class="kanan">Diterima</th></tr>
        <?php foreach ($R['hari_sales'] as $x) echo "<tr><td>" . tgl($x['tanggal']) . "</td><td class='kanan'>{$x['laporan']}</td><td class='kanan'>{$x['transaksi']}</td><td class='kanan'>" . rupiah($x['omzet']) . "</td><td class='kanan'>" . rupiah($x['kas']) . "</td></tr>";
        if (!$R['hari_sales']) echo "<tr><td colspan='5' class='kecil'>Belum ada data.</td></tr>"; ?></table></div></div>
</div>

<div class="panel" style="margin-top:20px"><h2>Produksi Gudang per Produk</h2><div class="gulir"><table class="tabel">
    <tr><th>Produk</th><th class="kanan">Produksi masuk</th><th class="kanan">Nilai produksi</th><th class="kanan">Terjual</th><th class="kanan">Rusak/dibuang</th><th class="kanan">Stok layak (laporan terakhir)</th></tr>
    <?php foreach ($R['produk_prod'] as $nm => $x) echo "<tr><td>" . h($nm) . "</td><td class='kanan'>{$x['masuk']}</td><td class='kanan'>" . rupiah($x['nilai']) . "</td><td class='kanan'>{$x['terjual']}</td><td class='kanan'>{$x['keluar']}</td><td class='kanan'>{$x['stok']}</td></tr>";
    if (!$R['produk_prod']) echo "<tr><td colspan='6' class='kecil'>Belum ada laporan produksi bulan ini.</td></tr>"; else { ?>
    <tr><th>TOTAL (<?= $tp['hari'] ?> hari lapor)</th><th class="kanan"><?= $tp['produksi'] ?></th><th class="kanan"><?= rupiah($tp['nilai']) ?></th><th class="kanan"><?= $tp['terjual'] ?></th><th class="kanan"><?= $tp['keluar'] ?></th><th class="kanan"><?= $tp['stok_akhir'] ?></th></tr>
    <?php } ?>
</table></div></div>

<div class="panel" style="margin-top:20px"><h2>Produksi per Hari</h2><div class="gulir"><table class="tabel">
    <tr><th>Tanggal</th><th class="kanan">Produksi masuk</th><th class="kanan">Terjual</th><th class="kanan">Rusak/dibuang</th><th class="kanan">Stok layak</th></tr>
    <?php foreach ($R['hari_prod'] as $x) echo "<tr><td>" . tgl($x['tanggal']) . "</td><td class='kanan'>{$x['produksi']}</td><td class='kanan'>{$x['terjual']}</td><td class='kanan'>{$x['stok_keluar']}</td><td class='kanan'>{$x['stok_akhir']}</td></tr>";
    if (!$R['hari_prod']) echo "<tr><td colspan='5' class='kecil'>Belum ada data.</td></tr>"; ?>
</table></div></div>
<?php }

// Tandai laporan yang barusan ditampilkan sebagai sudah dibaca (setelah badge "Baru" tampil)
if ($baru_sales) db("UPDATE laporan_sales SET dibaca=1 WHERE id IN (" . implode(',', $baru_sales) . ")");
if ($baru_prod)  db("UPDATE laporan_produksi SET dibaca=1 WHERE id IN (" . implode(',', $baru_prod) . ")");
include '_bawah.php'; ?>