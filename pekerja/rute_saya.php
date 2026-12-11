<?php include '_atas.php';
pastikan_kolom_rute();
$saya = (int)$_SESSION['user_login'];

// ===== Tandai sudah diantar / batalkan tandanya =====
// Pesanan boleh diubah bila ditugaskan ke sales ini, atau belum punya sales tapi outlet-nya ada di rute milik sales ini.
function milik_saya($id, $saya) {
    return baris("SELECT p.id, p.status_kirim FROM penjualan p
                  LEFT JOIN outlet o ON o.id = p.outlet_id
                  LEFT JOIN rute r ON r.id = o.rute_id
                  WHERE p.id = ? AND p.jenis = 'distribusi' AND (p.sales_id = ? OR (p.sales_id IS NULL AND r.sales_id = ?))", "iii", $id, $saya, $saya);
}
if (isset($_POST['antar'])) {
    $p = milik_saya((int)$_POST['id'], $saya);
    if (!$p || in_array($p['status_kirim'], ['batal', 'diterima'])) { selesai('Pengiriman tidak ditemukan', 'rute_saya.php'); exit; }
    db("UPDATE penjualan SET status_kirim='diterima', tgl_antar=NOW() WHERE id=?", "i", $p['id']);
    selesai('Pengiriman ditandai sudah diantar', 'rute_saya.php'); exit;
}
if (isset($_POST['urung'])) {
    $p = milik_saya((int)$_POST['id'], $saya);
    if (!$p || $p['status_kirim'] != 'diterima') { selesai('Pengiriman tidak ditemukan', 'rute_saya.php'); exit; }
    db("UPDATE penjualan SET status_kirim='dikirim', tgl_antar=NULL WHERE id=?", "i", $p['id']);
    selesai('Tanda sudah diantar dibatalkan', 'rute_saya.php'); exit;
}

function link_maps($nama, $alamat, $kota) {
    return "https://www.google.com/maps/dir/?api=1&destination=" . rawurlencode(trim("$nama, $alamat, $kota", ", "));
}

// Daftar pengiriman satu outlet: yang belum diantar + yang sudah diantar hari ini
function kirim_outlet($outlet_id, $saya) {
    return db("SELECT p.*,
               (SELECT GROUP_CONCAT(CONCAT(pr.nama,' x',i.jumlah) SEPARATOR ', ') FROM penjualan_item i JOIN produk pr ON pr.id=i.produk_id WHERE i.penjualan_id=p.id) isi
               FROM penjualan p
               WHERE p.outlet_id = ? AND p.jenis = 'distribusi' AND (p.sales_id = ? OR p.sales_id IS NULL)
                 AND (p.status_kirim IN ('baru','diproses','dikirim') OR (p.status_kirim = 'diterima' AND DATE(p.tgl_antar) = CURDATE()))
               ORDER BY (p.status_kirim = 'diterima'), p.id", "ii", $outlet_id, $saya);
}
function kartu_kirim($r) {
    $selesai_ = $r['status_kirim'] == 'diterima';
    $sisa = $r['total'] - $r['terbayar'];
    echo "<div class='kirim-baris" . ($selesai_ ? " kirim-selesai" : "") . "'>";
    echo "<div class='kirim-info'><b>" . h($r['kode']) . "</b> " . badge_kirim($r['status_kirim']) . "<br>";
    echo "<span>" . h($r['isi']) . "</span><br>";
    echo "<span class='kecil'>Total " . rupiah($r['total']) . " &middot; " . ($sisa > 0 ? "<b style='color:#C94A45'>Belum dibayar " . rupiah($sisa) . "</b>" : "Lunas") . "</span>";
    if ($selesai_ && $r['tgl_antar']) echo "<br><span class='kecil'>Diantar " . h(date("H:i", strtotime($r['tgl_antar']))) . "</span>";
    echo "</div>";
    echo "<form method='POST' class='kirim-aksi'><input type='hidden' name='id' value='" . (int)$r['id'] . "'>";
    if ($selesai_) echo "<button type='submit' name='urung' value='1' class='btn btn-kecil btn-abu' onclick=\"return confirm('Batalkan tanda sudah diantar?')\">Batal</button>";
    else echo "<button type='submit' name='antar' value='1' class='btn' onclick=\"return confirm('Tandai pengiriman ini sudah diantar?')\">&#10003; Sudah Diantar</button>";
    echo "</form></div>";
}

$rute = db("SELECT * FROM rute WHERE sales_id = ? ORDER BY nama_rute", "i", $saya);
$semua_rute = [];
$total_kirim = 0; $total_selesai = 0;
while ($r = mysqli_fetch_assoc($rute)) {
    $outlets = [];
    $qo = db("SELECT * FROM outlet WHERE rute_id = ? ORDER BY nama", "i", $r['id']);
    while ($o = mysqli_fetch_assoc($qo)) {
        $o['kirim'] = [];
        $qk = kirim_outlet($o['id'], $saya);
        while ($k = mysqli_fetch_assoc($qk)) {
            $o['kirim'][] = $k;
            $total_kirim++;
            if ($k['status_kirim'] == 'diterima') $total_selesai++;
        }
        $outlets[] = $o;
    }
    $r['outlets'] = $outlets;
    $semua_rute[] = $r;
}
// Pengiriman milik sales ini yang outlet-nya tidak berada di rute miliknya
$lain = db("SELECT p.*, COALESCE(o.nama, p.tujuan_nama, '-') tujuan,
            (SELECT GROUP_CONCAT(CONCAT(pr.nama,' x',i.jumlah) SEPARATOR ', ') FROM penjualan_item i JOIN produk pr ON pr.id=i.produk_id WHERE i.penjualan_id=p.id) isi
            FROM penjualan p LEFT JOIN outlet o ON o.id = p.outlet_id LEFT JOIN rute r ON r.id = o.rute_id
            WHERE p.sales_id = ? AND p.jenis = 'distribusi' AND (r.sales_id IS NULL OR r.sales_id <> ?)
              AND (p.status_kirim IN ('baru','diproses','dikirim') OR (p.status_kirim = 'diterima' AND DATE(p.tgl_antar) = CURDATE()))
            ORDER BY (p.status_kirim = 'diterima'), p.id", "ii", $saya, $saya);
$daftar_lain = [];
while ($x = mysqli_fetch_assoc($lain)) { $daftar_lain[] = $x; $total_kirim++; if ($x['status_kirim'] == 'diterima') $total_selesai++; }
$persen = $total_kirim > 0 ? round($total_selesai / $total_kirim * 100) : 0;
?>

<p class="kecil" style="margin:0 0 12px">Rute untuk akun <b><?= h($_SESSION['nama']) ?></b> (@<?= h($_SESSION['username']) ?>)</p>

<div class="stat">
    <div><span>Rute saya</span><b><?= count($semua_rute) ?></b></div>
    <div class="merah"><span>Belum diantar</span><b><?= $total_kirim - $total_selesai ?></b></div>
    <div><span>Sudah diantar hari ini</span><b><?= $total_selesai ?></b></div>
</div>

<?php if ($total_kirim > 0) { ?>
<div class="panel">
    <b>Progres pengantaran: <?= $total_selesai ?> dari <?= $total_kirim ?> pengiriman</b>
    <div class="progres"><div style="width:<?= $persen ?>%"></div></div>
</div>
<?php } ?>

<?php if (!$semua_rute && !$daftar_lain) { ?>
<div class="panel"><h2>Rute Saya</h2>
    <p>Kamu belum punya rute. Minta admin untuk menugaskan rute ke akunmu lewat menu <b>Rute Kunjungan</b>.</p>
</div>
<?php } ?>

<?php foreach ($semua_rute as $r) { ?>
<div class="panel">
    <h2><?= h($r['nama_rute']) ?> <span class="kecil">&middot; <?= h($r['kota_tujuan']) ?></span></h2>
    <?php if (!$r['outlets']) echo "<p class='kecil'>Belum ada outlet di rute ini.</p>"; ?>
    <?php foreach ($r['outlets'] as $i => $o) { ?>
        <div class="rute-outlet">
            <div class="rute-judul">
                <span class="rute-no"><?= $i + 1 ?></span>
                <div><b><?= h($o['nama']) ?></b><br><span class="kecil"><?= h($o['alamat']) ?><?= $o['alamat'] && $o['kota'] ? ", " : "" ?><?= h($o['kota']) ?></span></div>
                <a class="btn btn-kecil btn-abu rute-maps" href="<?= h(link_maps($o['nama'], $o['alamat'], $o['kota'])) ?>" target="_blank" rel="noopener">&#128205; Navigasi</a>
            </div>
            <?php if (!$o['kirim']) echo "<p class='kecil rute-kosong'>Tidak ada pengiriman untuk outlet ini.</p>";
            foreach ($o['kirim'] as $k) kartu_kirim($k); ?>
        </div>
    <?php } ?>
</div>
<?php } ?>

<?php if ($daftar_lain) { ?>
<div class="panel">
    <h2>Pengiriman di luar rute saya</h2>
    <?php foreach ($daftar_lain as $x) { ?>
        <div class="rute-outlet">
            <div class="rute-judul"><span class="rute-no">&bull;</span><div><b><?= h($x['tujuan']) ?></b><br><span class="kecil"><?= h($x['tujuan_alamat']) ?><?= $x['tujuan_alamat'] && $x['tujuan_kota'] ? ", " : "" ?><?= h($x['tujuan_kota']) ?></span></div>
                <a class="btn btn-kecil btn-abu rute-maps" href="<?= h(link_maps($x['tujuan'], $x['tujuan_alamat'], $x['tujuan_kota'])) ?>" target="_blank" rel="noopener">&#128205; Navigasi</a></div>
            <?php kartu_kirim($x); ?>
        </div>
    <?php } ?>
</div>
<?php } ?>
<p class="kecil">Setelah barang sampai di outlet, tekan <b>Sudah Diantar</b>. Untuk mencatat pembayaran dari outlet, buka menu Pembayaran &amp; Piutang.</p>
<?php include '_bawah.php'; ?>