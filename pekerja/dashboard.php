<?php $salam = true; include '_atas.php';

// ===== Ganti kata sandi (profil digabung ke dashboard) =====
if (isset($_POST['ganti_sandi'])) {
    $u = baris("SELECT password FROM users WHERE id=?", "i", $_SESSION['user_login']);
    $lama = $_POST['sandi_lama'] ?? ''; $baru = $_POST['sandi_baru'] ?? ''; $ulang = $_POST['sandi_ulang'] ?? '';
    if (!$u || !password_verify($lama, $u['password'])) { selesai('Kata sandi lama salah', 'dashboard.php#profil'); }
    elseif (strlen($baru) < 6)  { selesai('Kata sandi baru minimal 6 karakter', 'dashboard.php#profil'); }
    elseif ($baru !== $ulang)   { selesai('Konfirmasi kata sandi tidak sama', 'dashboard.php#profil'); }
    else {
        db("UPDATE users SET password=? WHERE id=?", "si", password_hash($baru, PASSWORD_DEFAULT), $_SESSION['user_login']);
        selesai('Kata sandi berhasil diganti', 'dashboard.php#profil');
    }
}
$LABEL_PERAN = ['admin' => 'Administrator', 'sales' => 'Sales', 'gudang' => 'Staf Gudang'];
$peran_saya  = $LABEL_PERAN[$_SESSION['role']] ?? ucfirst($_SESSION['role']);
// Tombol aksi cepat di kartu sapaan, sesuai peran
$aksi_cepat = [
    'admin'  => [['distribusi.php', '+ Catat Penjualan', 1], ['pemesanan.php?status=baru', 'Pesanan Masuk', 0], ['laporan_masuk.php', 'Laporan Masuk', 0], ['piutang.php', 'Piutang', 0]],
    'sales'  => [['rute_saya.php', 'Rute Saya', 1], ['distribusi.php', '+ Catat Distribusi', 0], ['pembayaran.php', 'Pembayaran', 0], ['laporan_sales.php', 'Laporan Harian', 0], ['outlet.php', 'Data Outlet', 0]],
    'gudang' => [['pesanan_masuk.php', 'Pesanan Masuk', 1], ['stok_masuk.php', 'Stok Masuk', 0], ['laporan_produksi.php', 'Laporan Produksi', 0], ['kedaluwarsa.php', 'Kedaluwarsa', 0]],
][$_SESSION['role']] ?? [];

$hari_id = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
$rentang = (isset($_GET['rentang']) && $_GET['rentang'] == 30) ? 30 : 7;

$bulan_ini  = date("Y-m");
$bulan_lalu = date("Y-m", strtotime("first day of last month"));

// ===== Kartu statistik =====
$produk_aktif = baris("SELECT COUNT(*) n FROM produk WHERE aktif=1")['n'];
$ini  = baris("SELECT COUNT(*) n, COALESCE(SUM(total),0) t FROM penjualan WHERE DATE_FORMAT(tanggal,'%Y-%m')=? AND status_kirim<>'batal'", "s", $bulan_ini);
$lalu = baris("SELECT COUNT(*) n, COALESCE(SUM(total),0) t FROM penjualan WHERE DATE_FORMAT(tanggal,'%Y-%m')=? AND status_kirim<>'batal'", "s", $bulan_lalu);
function tren($sekarang, $lalu) {
    if ($lalu == 0) return "<span class='tren netral'>bulan lalu belum ada data</span>";
    $p = round(($sekarang - $lalu) / $lalu * 100);
    return $p >= 0 ? "<span class='tren'>&uarr; $p%</span>" : "<span class='tren turun'>&darr; " . abs($p) . "%</span>";
}

// ===== Data perhatian =====
$piutang  = baris("SELECT COALESCE(SUM(total-terbayar),0) t FROM penjualan WHERE status_kirim<>'batal' AND total>terbayar")['t'];
$luarkota = baris("SELECT COUNT(*) n FROM penjualan WHERE luar_kota=1 AND status_kirim IN ('baru','diproses')")['n'];

// ===== Grafik penjualan =====
$data = [];
for ($i = $rentang - 1; $i >= 0; $i--) $data[date("Y-m-d", strtotime("-$i days"))] = 0;
$q = db("SELECT tanggal, SUM(total) t FROM penjualan WHERE tanggal BETWEEN ? AND ? AND status_kirim<>'batal' GROUP BY tanggal",
        "ss", array_key_first($data), array_key_last($data));
while ($r = mysqli_fetch_assoc($q)) $data[$r['tanggal']] = (int)$r['t'];

function fmt_sumbu($v) {
    if ($v == 0) return "0";
    return $v >= 1000000 ? rtrim(rtrim(number_format($v / 1000000, 1, ',', ''), '0'), ',') . "jt" : round($v / 1000) . "rb";
}
$langkah = 100000;
foreach ([100000, 250000, 500000, 1000000, 2000000, 2500000, 5000000, 10000000, 25000000, 50000000, 100000000] as $l) {
    $langkah = $l; if (max($data) <= $l * 4) break;
}
$maks = $langkah * 4;
$kiri = 70; $kanan = 680; $atas = 16; $bawah = 220; $n = count($data);
$titik = []; $i = 0;
foreach ($data as $tgl_ => $v) {
    $titik[] = [$kiri + ($kanan - $kiri) * $i / max(1, $n - 1), $bawah - ($v / $maks) * ($bawah - $atas), $tgl_, $v];
    $i++;
}
$garis = ""; foreach ($titik as $k => $t) $garis .= ($k ? "L" : "M") . round($t[0], 1) . "," . round($t[1], 1) . " ";
$area = $garis . "L" . $kanan . "," . $bawah . " L" . $kiri . "," . $bawah . " Z";
?>

<!-- ===== Hero sapaan ===== -->
<section class="hero">
    <div class="hero-deco">
        <i class="blob b1"></i><i class="blob b3"></i>
        <svg class="hero-kerupuk" viewBox="0 0 440 260" aria-hidden="true">
    <defs>
        <path id="kr-bentuk" d="M51.7,0.0 L51.3,1.6 L50.4,3.2 L49.3,4.7 L48.2,6.1 L47.7,7.6 L47.8,9.1 L48.3,10.8 L48.9,12.6 L49.3,14.3 L49.2,16.0 L48.3,17.4 L47.0,18.6 L45.4,19.6 L44.0,20.7 L43.0,21.9 L42.6,23.4 L42.6,25.2 L42.7,27.1 L42.5,28.9 L41.8,30.4 L40.6,31.5 L38.9,32.2 L37.1,32.7 L35.4,33.3 L34.2,34.2 L33.3,35.4 L32.7,37.1 L32.2,38.9 L31.5,40.6 L30.4,41.8 L28.9,42.5 L27.1,42.7 L25.2,42.6 L23.4,42.6 L21.9,43.0 L20.7,44.0 L19.6,45.4 L18.6,47.0 L17.4,48.3 L16.0,49.2 L14.3,49.3 L12.6,48.9 L10.8,48.3 L9.1,47.8 L7.6,47.7 L6.1,48.2 L4.7,49.3 L3.2,50.4 L1.6,51.3 L0.0,51.7 L-1.6,51.3 L-3.2,50.4 L-4.7,49.3 L-6.1,48.2 L-7.6,47.7 L-9.1,47.8 L-10.8,48.3 L-12.6,48.9 L-14.3,49.3 L-16.0,49.2 L-17.4,48.3 L-18.6,47.0 L-19.6,45.4 L-20.7,44.0 L-21.9,43.0 L-23.4,42.6 L-25.2,42.6 L-27.1,42.7 L-28.9,42.5 L-30.4,41.8 L-31.5,40.6 L-32.2,38.9 L-32.7,37.1 L-33.3,35.4 L-34.2,34.2 L-35.4,33.3 L-37.1,32.7 L-38.9,32.2 L-40.6,31.5 L-41.8,30.4 L-42.5,28.9 L-42.7,27.1 L-42.6,25.2 L-42.6,23.4 L-43.0,21.9 L-44.0,20.7 L-45.4,19.6 L-47.0,18.6 L-48.3,17.4 L-49.2,16.0 L-49.3,14.3 L-48.9,12.6 L-48.3,10.8 L-47.8,9.1 L-47.7,7.6 L-48.2,6.1 L-49.3,4.7 L-50.4,3.2 L-51.3,1.6 L-51.7,0.0 L-51.3,-1.6 L-50.4,-3.2 L-49.3,-4.7 L-48.2,-6.1 L-47.7,-7.6 L-47.8,-9.1 L-48.3,-10.8 L-48.9,-12.6 L-49.3,-14.3 L-49.2,-16.0 L-48.3,-17.4 L-47.0,-18.6 L-45.4,-19.6 L-44.0,-20.7 L-43.0,-21.9 L-42.6,-23.4 L-42.6,-25.2 L-42.7,-27.1 L-42.5,-28.9 L-41.8,-30.4 L-40.6,-31.5 L-38.9,-32.2 L-37.1,-32.7 L-35.4,-33.3 L-34.2,-34.2 L-33.3,-35.4 L-32.7,-37.1 L-32.2,-38.9 L-31.5,-40.6 L-30.4,-41.8 L-28.9,-42.5 L-27.1,-42.7 L-25.2,-42.6 L-23.4,-42.6 L-21.9,-43.0 L-20.7,-44.0 L-19.6,-45.4 L-18.6,-47.0 L-17.4,-48.3 L-16.0,-49.2 L-14.3,-49.3 L-12.6,-48.9 L-10.8,-48.3 L-9.1,-47.8 L-7.6,-47.7 L-6.1,-48.2 L-4.7,-49.3 L-3.2,-50.4 L-1.6,-51.3 L-0.0,-51.7 L1.6,-51.3 L3.2,-50.4 L4.7,-49.3 L6.1,-48.2 L7.6,-47.7 L9.1,-47.8 L10.8,-48.3 L12.6,-48.9 L14.3,-49.3 L16.0,-49.2 L17.4,-48.3 L18.6,-47.0 L19.6,-45.4 L20.7,-44.0 L21.9,-43.0 L23.4,-42.6 L25.2,-42.6 L27.1,-42.7 L28.9,-42.5 L30.4,-41.8 L31.5,-40.6 L32.2,-38.9 L32.7,-37.1 L33.3,-35.4 L34.2,-34.2 L35.4,-33.3 L37.1,-32.7 L38.9,-32.2 L40.6,-31.5 L41.8,-30.4 L42.5,-28.9 L42.7,-27.1 L42.6,-25.2 L42.6,-23.4 L43.0,-21.9 L44.0,-20.7 L45.4,-19.6 L47.0,-18.6 L48.3,-17.4 L49.2,-16.0 L49.3,-14.3 L48.9,-12.6 L48.3,-10.8 L47.8,-9.1 L47.7,-7.6 L48.2,-6.1 L49.3,-4.7 L50.4,-3.2 L51.3,-1.6Z"/>
        <g id="kr-bintik"><circle cx="-6.6" cy="13.2" r="1.2"/><circle cx="25.0" cy="12.2" r="2.1"/><circle cx="-31.4" cy="-18.0" r="1.6"/><circle cx="24.3" cy="5.8" r="1.2"/><circle cx="1.7" cy="28.2" r="1.2"/><circle cx="6.2" cy="-11.8" r="1.6"/><circle cx="-19.8" cy="-21.2" r="1.2"/><circle cx="-21.2" cy="-11.1" r="1.6"/><circle cx="33.7" cy="10.2" r="2.1"/><circle cx="-24.4" cy="13.6" r="2.1"/><circle cx="-29.2" cy="-11.6" r="1.2"/><circle cx="-26.5" cy="-14.9" r="2.1"/><circle cx="26.2" cy="18.4" r="1.2"/><circle cx="-19.6" cy="-18.2" r="2.6"/><circle cx="4.4" cy="-25.6" r="2.6"/><circle cx="-12.2" cy="14.5" r="1.6"/><circle cx="-5.9" cy="-17.8" r="2.1"/><circle cx="-35.1" cy="-5.6" r="2.6"/><circle cx="-8.9" cy="36.6" r="1.2"/><circle cx="-15.4" cy="-1.2" r="2.1"/><circle cx="15.3" cy="21.7" r="1.2"/><circle cx="10.3" cy="-2.5" r="2.1"/><circle cx="-12.1" cy="19.0" r="2.6"/><circle cx="-22.5" cy="-12.4" r="1.2"/><circle cx="24.6" cy="-8.9" r="1.2"/><circle cx="29.5" cy="11.8" r="2.6"/></g>
        <radialGradient id="kr-emas" cx="38%" cy="32%" r="80%"><stop offset="0" stop-color="#FFF0C4"/><stop offset=".55" stop-color="#F6C85F"/><stop offset="1" stop-color="#E09B2D"/></radialGradient>
        <radialGradient id="kr-merah" cx="38%" cy="32%" r="80%"><stop offset="0" stop-color="#FFD3CC"/><stop offset=".55" stop-color="#EE8C84"/><stop offset="1" stop-color="#C94A45"/></radialGradient>
        <radialGradient id="kr-krem" cx="38%" cy="32%" r="80%"><stop offset="0" stop-color="#FFFFFF"/><stop offset=".6" stop-color="#FBEBC6"/><stop offset="1" stop-color="#EBC56E"/></radialGradient>
    </defs>
    <g transform="translate(292 148) rotate(-12) scale(2.0)"><use href="#kr-bentuk" fill="url(#kr-emas)"/><g fill="#B87414" opacity=".38"><use href="#kr-bintik"/></g><circle r="31" fill="none" stroke="#fff" stroke-opacity=".45" stroke-width="1.4"/></g>
    <g transform="translate(128 178) rotate(18) scale(1.2)"><use href="#kr-bentuk" fill="url(#kr-merah)"/><g fill="#8C1F1B" opacity=".3"><use href="#kr-bintik"/></g><circle r="31" fill="none" stroke="#fff" stroke-opacity=".45" stroke-width="1.4"/></g>
    <g transform="translate(388 50) rotate(30) scale(.88)"><use href="#kr-bentuk" fill="url(#kr-krem)"/><g fill="#B87414" opacity=".3"><use href="#kr-bintik"/></g></g>
    <g transform="translate(190 38) rotate(-20) scale(.62)"><use href="#kr-bentuk" fill="url(#kr-emas)"/><g fill="#B87414" opacity=".35"><use href="#kr-bintik"/></g></g>
</svg>
        <svg class="hero-ombak" viewBox="0 0 1200 80" preserveAspectRatio="none" aria-hidden="true"><path d="M0 40 C200 0 350 80 600 42 C850 4 1000 70 1200 30 L1200 80 L0 80Z" fill="#fff" opacity=".07"/><path d="M0 58 C220 28 380 84 640 56 C880 30 1020 76 1200 50 L1200 80 L0 80Z" fill="#fff" opacity=".07"/></svg>
    </div>
    <div class="hero-isi">
        <span class="hero-tgl"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg> <?= h($tgl_lengkap) ?></span>
        <h1><span>Selamat <?= $waktu ?>,</span> <strong><?= h($nama_depan) ?></strong></h1>
        <p><?= h($sub_sapa) ?></p>
        <div class="hero-aksi"><?php foreach ($aksi_cepat as [$u, $t, $utama]) { ?><a href="<?= $u ?>" class="<?= $utama ? 'utama' : '' ?>"><?= h($t) ?></a><?php } ?></div>
    </div>
</section>

<div class="kartu-stat">
    <div class="ks">
        <div class="bulat"><?= svg('<path d="M21 8l-9-5-9 5v8l9 5 9-5z"/><path d="M3 8l9 5 9-5M12 13v8"/>', 28) ?></div>
        <div><span class="lbl">Total Produk</span><b><?= $produk_aktif ?></b><span class="tren netral">aktif di etalase</span></div>
    </div>
    <div class="ks hijau">
        <div class="bulat"><?= svg('<circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M2 3h3l2.7 11.4a2 2 0 0 0 2 1.6h7.7a2 2 0 0 0 2-1.5L21 7H6"/>', 28) ?></div>
        <div><span class="lbl">Total Transaksi (bulan ini)</span><b><?= $ini['n'] ?></b><?= tren($ini['n'], $lalu['n']) ?></div>
    </div>
    <div class="ks">
        <div class="bulat"><?= svg('<path d="M5 20V12M12 20V5M19 20v-9"/>', 28) ?></div>
        <div><span class="lbl">Total Pendapatan (bulan ini)</span><b class="sedang"><?= rupiah($ini['t']) ?></b><?= tren($ini['t'], $lalu['t']) ?></div>
    </div>
</div>

<div class="perhatian">
    <a href="<?= $_SESSION['role']=='admin' ? 'piutang.php' : 'pembayaran.php' ?>"><span>Piutang berjalan</span><b><?= rupiah($piutang) ?></b></a>
    <a href="<?= $_SESSION['role']=='gudang' ? 'pesanan_masuk.php' : ($_SESSION['role']=='admin' ? 'pemesanan.php?status=baru' : 'distribusi.php') ?>"><span>Pesanan etalase baru</span><b><?= $n_baru ?></b></a>
    <a href="<?= $_SESSION['role']=='gudang' ? 'pesanan_masuk.php' : 'distribusi.php' ?>"><span>Kiriman luar kota diproses</span><b><?= $luarkota ?></b></a>
    <a href="<?= $_SESSION['role']=='admin' ? 'kedaluwarsa.php' : 'stok.php' ?>"><span>Stok mendekati / lewat kadaluarsa</span><b><?= $n_exp ?></b></a>
</div>

<div class="grid-tengah">
    <div class="panel">
        <form method="GET" class="judul-baris">
            <h2>Ringkasan Penjualan</h2>
            <select name="rentang" onchange="this.form.submit()">
                <option value="7" <?= $rentang == 7 ? 'selected' : '' ?>>7 Hari Terakhir</option>
                <option value="30" <?= $rentang == 30 ? 'selected' : '' ?>>30 Hari Terakhir</option>
            </select>
        </form>
        <svg class="grafik" viewBox="0 0 700 256">
            <defs><linearGradient id="isi" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stop-color="#176344" stop-opacity=".25"/><stop offset="1" stop-color="#176344" stop-opacity="0"/></linearGradient></defs>
            <?php for ($g = 0; $g <= 4; $g++) { $y = $bawah - ($bawah - $atas) * $g / 4; ?>
                <line x1="<?= $kiri ?>" y1="<?= $y ?>" x2="<?= $kanan + 10 ?>" y2="<?= $y ?>" stroke="#e8e2d6"/>
                <text x="<?= $kiri - 10 ?>" y="<?= $y + 4 ?>" text-anchor="end"><?= fmt_sumbu($langkah * $g) ?></text>
            <?php } ?>
            <path d="<?= $area ?>" fill="url(#isi)"/>
            <path d="<?= $garis ?>" fill="none" stroke="#176344" stroke-width="2.5" stroke-linejoin="round"/>
            <?php foreach ($titik as $k => $t) { ?>
                <circle cx="<?= round($t[0], 1) ?>" cy="<?= round($t[1], 1) ?>" r="<?= $rentang == 7 ? 5 : 3 ?>" fill="#fff" stroke="#176344" stroke-width="2">
                    <title><?= tgl($t[2]) ?>: <?= rupiah($t[3]) ?></title></circle>
                <?php if ($rentang == 7 || $k % 5 == 0 || $k == $n - 1) { ?>
                    <text x="<?= round($t[0], 1) ?>" y="244" text-anchor="middle"><?= $rentang == 7 ? $hari_id[date("w", strtotime($t[2]))] : date("d/m", strtotime($t[2])) ?></text>
                <?php } ?>
            <?php } ?>
        </svg>
    </div>

    <div class="panel">
        <h2>Produk Terlaris</h2>
        <?php
        $q = db("SELECT pr.nama, pr.foto, pr.rasa, SUM(i.jumlah) jml FROM penjualan_item i
                 JOIN penjualan p ON p.id=i.penjualan_id JOIN produk pr ON pr.id=i.produk_id
                 WHERE DATE_FORMAT(p.tanggal,'%Y-%m')=? AND p.status_kirim<>'batal' GROUP BY pr.id ORDER BY jml DESC LIMIT 3", "s", $bulan_ini);
        $no = 1; $ada = false;
        while ($r = mysqli_fetch_assoc($q)) { $ada = true; ?>
            <div class="terlaris">
                <div class="fto"><?= $r['foto'] ? "<img src='../uploads/" . h($r['foto']) . "' alt=''>" : h(mb_substr($r['rasa'], 0, 1)) ?></div>
                <div class="nm"><?= h($r['nama']) ?><small>Terjual <?= number_format($r['jml'], 0, ',', '.') ?> pcs</small></div>
                <span class="rank <?= $no == 1 ? 'r1' : '' ?>">#<?= $no++ ?></span>
            </div>
        <?php }
        if (!$ada) echo "<p class='kecil'>Belum ada penjualan bulan ini.</p>"; ?>
    </div>
</div>

<div class="panel">
    <div class="judul-baris"><h2>Transaksi Terbaru</h2><a class="lihat" href="<?= $_SESSION['role']=='gudang' ? 'pesanan_masuk.php' : 'distribusi.php' ?>">Lihat Semua &rarr;</a></div>
    <div class="gulir">
    <table class="tabel">
        <tr><th>No.</th><th>Tanggal</th><th>Nama Pelanggan</th><th>Produk</th><th class="kanan">Jumlah</th><th class="kanan">Total</th><th>Status</th></tr>
        <?php
        $q = mysqli_query($conn, "SELECT p.*, COALESCE(o.nama, p.tujuan_nama, '-') tujuan,
            (SELECT pr.nama FROM penjualan_item i JOIN produk pr ON pr.id=i.produk_id WHERE i.penjualan_id=p.id ORDER BY i.id LIMIT 1) produk,
            (SELECT COUNT(*) FROM penjualan_item i WHERE i.penjualan_id=p.id) nitem,
            (SELECT COALESCE(SUM(jumlah),0) FROM penjualan_item i WHERE i.penjualan_id=p.id) pcs
            FROM penjualan p LEFT JOIN outlet o ON o.id=p.outlet_id ORDER BY p.id DESC LIMIT 5");
        $ada = false;
        while ($r = mysqli_fetch_assoc($q)) { $ada = true; ?>
            <tr>
                <td>#<?= str_pad($r['id'], 3, "0", STR_PAD_LEFT) ?></td><td><?= tgl($r['tanggal']) ?></td>
                <td><?= h($r['tujuan']) ?><?= $r['luar_kota'] ? " <span class='kecil'>(luar kota)</span>" : "" ?></td>
                <td><?= h($r['produk']) ?><?= $r['nitem'] > 1 ? " <span class='kecil'>+" . ($r['nitem'] - 1) . " lainnya</span>" : "" ?></td>
                <td class="kanan"><?= $r['pcs'] ?> pcs</td>
                <td class="kanan"><?= rupiah($r['total']) ?><?= $r['total'] > $r['terbayar'] && $r['status_kirim'] != 'batal' ? "<br><span class='kecil' style='color:#C94A45'>sisa " . rupiah($r['total'] - $r['terbayar']) . "</span>" : "" ?></td>
                <td><?= badge_kirim($r['status_kirim']) ?></td>
            </tr>
        <?php }
        if (!$ada) echo "<tr><td colspan='7' class='kecil'>Belum ada transaksi.</td></tr>"; ?>
    </table>
    </div>
</div>

<!-- ===== Profil Saya (digabung di dashboard) ===== -->
<div class="panel profil-panel" id="profil">
    <h2>Profil Saya</h2>
    <div class="profil-isi">
        <div class="profil-kiri">
            <div class="profil-foto"><?= h(strtoupper(mb_substr($_SESSION['nama'], 0, 1))) ?></div>
            <div>
                <b><?= h($_SESSION['nama']) ?></b>
                <span class="peran"><?= h($peran_saya) ?></span>
                <small>@<?= h($_SESSION['username']) ?></small>
            </div>
        </div>
        <form method="POST">
            <h3>Ganti Kata Sandi</h3>
            <div class="form-grid">
                <div><label>Kata sandi lama</label><input type="password" name="sandi_lama" required></div>
                <div><label>Kata sandi baru (min. 6 karakter)</label><input type="password" name="sandi_baru" minlength="6" required></div>
                <div><label>Ulangi kata sandi baru</label><input type="password" name="sandi_ulang" minlength="6" required></div>
            </div>
            <button type="submit" name="ganti_sandi" style="margin-top:12px">Simpan Kata Sandi</button>
        </form>
    </div>
</div>
<?php include '_bawah.php'; ?>