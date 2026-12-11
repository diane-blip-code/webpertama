<?php
ob_start(); // tahan output supaya setelah simpan/hapus bisa redirect tanpa halaman setengah jadi (kosong)
// Kerangka tampilan PEKERJA (admin, sales, gudang). Hak akses tiap halaman diatur di $menu.
require_once __DIR__ . '/../fungsi.php';

// Setelah simpan/hapus: buang tampilan setengah jadi, kembali ke halaman yang sama, lalu tampilkan pesan (toast).
// Posisi scroll dipulihkan oleh script di _bawah.php.
function selesai($pesan, $url = null) {
    while (ob_get_level()) ob_end_clean();
    if ($url === null) {
        $ref = $_SERVER['HTTP_REFERER'] ?? '';
        $url = ($ref && (parse_url($ref, PHP_URL_HOST) ?? '') === ($_SERVER['SERVER_NAME'] ?? '')) ? $ref : basename($_SERVER['SCRIPT_NAME']);
    }
    $_SESSION['flash'] = $pesan;
    header("Location: $url");
    exit;
}

$semua = ['admin', 'sales', 'gudang'];
$menu = [
    'stok_masuk.php' => ['Stok Masuk', ['admin','gudang']],
    'stok_keluar.php' => ['Stok Keluar', ['admin','gudang']],
    'pengadaan.php' => ['Pengadaan Barang', ['admin','gudang']],
    'prediksi.php' => ['Prediksi Stok Habis', ['admin','gudang']],
    'kedaluwarsa.php' => ['Monitoring Kedaluwarsa', ['admin','gudang']],
    'pesanan_masuk.php' => ['Pesanan Masuk', ['admin','gudang']],
    'persiapan.php' => ['Persiapan Pesanan', ['admin','gudang']],
    'riwayat.php' => ['Riwayat Stok', ['admin','gudang']],
    'dashboard.php'    => ['Dashboard',               $semua],
    'distribusi.php'   => ['Distribusi & Pengiriman', $semua],
    'pembayaran.php'   => ['Pembayaran & Piutang',    ['admin', 'sales']],
    'piutang.php'      => ['Piutang',                 ['admin']],
    'riwayat_transaksi.php' => ['Riwayat Transaksi',  ['admin']],
    'sales.php'        => ['Monitoring Sales',        ['admin']],
    'rute_saya.php'    => ['Rute Saya',               ['sales']],
    'rute.php'         => ['Data Rute',               ['admin']],
    'outlet.php'       => ['Data Outlet',             ['admin']],
    'stok.php'         => ['Stok & Kadaluarsa',       ['admin', 'gudang']],
    'pemasok.php'      => ['Pemasok',                 ['admin', 'gudang']],
    'produk.php'       => ['Data Produk',             ['admin', 'gudang']],
    'penggantian.php'  => ['Penggantian Produk',      $semua],
    'laporan.php'      => ['Laporan',                 $semua],
    'laporan_sales.php'    => ['Laporan Harian Sales',  ['sales']],
    'laporan_produksi.php' => ['Laporan Produksi',      ['gudang']],
    'laporan_masuk.php'    => ['Laporan Masuk',         ['admin']],
    'pengguna.php'     => ['Pengguna',                ['admin']],
    'pelanggan.php'    => ['Data Pelanggan',          ['admin']],
    'penjualan.php'    => ['Data Penjualan',          ['admin']],
    'pemesanan.php'    => ['Data Pemesanan',          ['admin']],
    'pengaturan.php'   => ['Pengaturan Sistem',       ['admin']],
];

// Menu sidebar khusus ADMIN (urutan & nama sesuai permintaan). Role lain tetap memakai $menu di atas.
$menu_admin = [
    'dashboard.php'         => 'Dashboard',
    'sales.php'             => 'Monitoring Sales',
    'pelanggan.php'         => 'Data Pelanggan',
    'produk.php'            => 'Data Produk',
    'penjualan.php'         => 'Pencatatan Penjualan',
    'pemesanan.php'         => 'Pesanan Masuk',
    'distribusi.php'        => 'Distribusi',
    'rute.php'              => 'Rute Kunjungan',
    'outlet.php'            => 'Data Outlet',
    'pembayaran.php'        => 'Pembayaran',
    'piutang.php'           => 'Piutang',
    'penggantian.php'       => 'Pengajuan Penggantian Produk',
    'riwayat_transaksi.php' => 'Riwayat Transaksi',
    'laporan_masuk.php'     => 'Laporan Masuk',
];
$menu_gudang = ['dashboard.php'=>'Dashboard','produk.php'=>'Data Produk','pemasok.php'=>'Data Pemasok','stok.php'=>'Manajemen Stok','stok_masuk.php'=>'Stok Masuk','stok_keluar.php'=>'Stok Keluar','pengadaan.php'=>'Pengadaan Barang','prediksi.php'=>'Prediksi Stok Habis','kedaluwarsa.php'=>'Monitoring Kedaluwarsa','pesanan_masuk.php'=>'Pesanan Masuk','persiapan.php'=>'Persiapan Pesanan','distribusi.php'=>'Distribusi & Pengiriman','penggantian.php'=>'Penggantian Produk','riwayat.php'=>'Riwayat Stok','laporan.php'=>'Laporan Persediaan','laporan_produksi.php'=>'Laporan Produksi'];
// Ikon sidebar (SVG sederhana)
$ikon = [
    'dashboard.php'   => '<path d="M3 11l9-8 9 8v9a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>',
    'distribusi.php'  => '<path d="M1 6h13v10H1zM14 10h4l3 3v3h-7z"/><circle cx="6" cy="18" r="2"/><circle cx="17" cy="18" r="2"/>',
    'pembayaran.php'  => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>',
    'sales.php'       => '<path d="M4 20V10M10 20V4M16 20v-8M22 20H2"/>',
    'rute_saya.php'   => '<path d="M12 21s7-6.2 7-11a7 7 0 0 0-14 0c0 4.8 7 11 7 11z"/><path d="M9.5 10l1.7 1.7 3.3-3.4"/>',
    'rute.php'        => '<path d="M12 21s7-6.2 7-11a7 7 0 0 0-14 0c0 4.8 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/>',
    'outlet.php'      => '<path d="M3 9l1.5-5h15L21 9v1a3 3 0 0 1-6 0 3 3 0 0 1-6 0 3 3 0 0 1-6 0zM5 12v8h14v-8M10 20v-5h4v5"/>',
    'stok.php'        => '<path d="M21 8l-9-5-9 5v8l9 5 9-5z"/><path d="M3 8l9 5 9-5M12 13v8"/>',
    'pemasok.php'     => '<circle cx="9" cy="8" r="3.5"/><path d="M2 20c0-4 3-6 7-6s7 2 7 6M17 5a3.5 3.5 0 0 1 0 6M22 20c0-3-1.5-5-4-5.8"/>',
    'produk.php'      => '<path d="M3 3h8l10 10-8 8L3 11z"/><circle cx="7.5" cy="7.5" r="1.5"/>',
    'penggantian.php' => '<path d="M20 11a8 8 0 0 0-14-4L4 9M4 4v5h5M4 13a8 8 0 0 0 14 4l2-2M20 20v-5h-5"/>',
    'laporan.php'     => '<path d="M4 20V10M10 20V4M16 20v-8M22 20H2"/>',
    'laporan_sales.php'    => '<path d="M6 2h9l5 5v15H6z"/><path d="M14 2v6h6M9 13h8M9 17h8"/>',
    'laporan_produksi.php' => '<path d="M6 2h9l5 5v15H6z"/><path d="M14 2v6h6M9 13h8M9 17h8"/>',
    'laporan_masuk.php'    => '<path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.5 5.1L2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.5-6.9A2 2 0 0 0 16.8 4H7.2a2 2 0 0 0-1.7 1.1z"/>',
    'pengguna.php'    => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.4 3.6-7 8-7s8 2.6 8 7"/>',
    'pelanggan.php'   => '<circle cx="9" cy="8" r="3.5"/><path d="M2 20c0-4 3-6 7-6s7 2 7 6M17 5a3.5 3.5 0 0 1 0 6M22 20c0-3-1.5-5-4-5.8"/>',
    'penjualan.php'   => '<circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M2 3h3l2.7 11.4a2 2 0 0 0 2 1.6h7.7a2 2 0 0 0 2-1.5L21 7H6"/>',
    'pemesanan.php'   => '<path d="M9 3h6l1 2h3v16H5V5h3z"/><path d="M9 12h6M9 16h6"/>',
    'piutang.php'     => '<path d="M12 2v20M17 6.5C17 4.6 14.8 3.5 12 3.5S7 4.8 7 7c0 2.4 2.2 3.2 5 4s5 1.6 5 4c0 2.2-2.2 3.5-5 3.5s-5-1.1-5-3"/>',
    'riwayat_transaksi.php' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    'profil.php'      => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.4 3.6-7 8-7s8 2.6 8 7"/>',
    'pengaturan.php'  => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
];
function svg($path, $u = 20) {
    return "<svg width='$u' height='$u' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1.8' stroke-linecap='round' stroke-linejoin='round'>$path</svg>";
}

$hal = basename($_SERVER['SCRIPT_NAME']);
cek_login($menu[$hal][1] ?? [], '../');   // halaman yang tidak terdaftar di \$menu ditolak untuk semua peran
$judul = $_SESSION['role']=='gudang' && isset($menu_gudang[$hal]) ? $menu_gudang[$hal] : (($_SESSION['role'] == 'admin' && isset($menu_admin[$hal])) ? $menu_admin[$hal] : $menu[$hal][0]);

$LABEL_KIRIM = ["baru" => "Baru", "diproses" => "Diproses", "dikirim" => "Dikirim", "diterima" => "Selesai", "batal" => "Batal"];
function badge_kirim($s) {
    global $LABEL_KIRIM;
    return "<span class='badge b-" . h($s) . "'>" . h($LABEL_KIRIM[$s] ?? $s) . "</span>";
}

// Notifikasi lonceng
pastikan_tabel_laporan();
sinkron_laporan(date('Y-m-d', strtotime('-1 day')), date('Y-m-d'));   // laporan sales & gudang otomatis masuk ke admin
$n_baru  = baris("SELECT COUNT(*) n FROM penjualan WHERE jenis='etalase' AND status_kirim='baru'")['n'];
$n_exp   = baris("SELECT COUNT(*) n FROM stok_batch WHERE sisa>0 AND tgl_kadaluarsa <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)")['n'];
$n_telat = baris("SELECT COUNT(*) n FROM penjualan WHERE status_kirim<>'batal' AND total>terbayar AND jatuh_tempo < CURDATE()")['n'];
// Daftar notifikasi: hanya yang bisa dibuka oleh peran ini, tautan langsung ke halaman yang tepat
$peran_ = $_SESSION['role'];
$notif = [];
if (in_array($peran_, ['admin', 'gudang']))   // pesanan online hanya diurus admin & gudang (sales tidak lagi melihatnya)
    $notif[] = ['n' => $n_baru, 'judul' => 'Pesanan etalase baru', 'ket' => 'Menunggu diproses', 'warna' => 'hijau',
                'url' => $peran_ == 'gudang' ? 'pesanan_masuk.php' : 'pemesanan.php?status=baru'];
if (in_array($peran_, ['admin', 'gudang']))
    $notif[] = ['n' => $n_exp, 'judul' => 'Stok hampir / sudah kedaluwarsa', 'ket' => 'Batch kedaluwarsa dalam 30 hari', 'warna' => 'kuning', 'url' => 'kedaluwarsa.php'];
if (in_array($peran_, ['admin', 'sales']))
    $notif[] = ['n' => $n_telat, 'judul' => 'Piutang lewat jatuh tempo', 'ket' => 'Perlu segera ditagih', 'warna' => 'merah',
                'url' => $peran_ == 'admin' ? 'piutang.php?status=telat' : 'pembayaran.php'];
if ($peran_ == 'admin') {
    $n_lap = baris("SELECT (SELECT COUNT(*) FROM laporan_sales WHERE dibaca=0) + (SELECT COUNT(*) FROM laporan_produksi WHERE dibaca=0) n")['n'];
    $notif[] = ['n' => (int)$n_lap, 'judul' => 'Laporan harian baru', 'ket' => 'Dari sales & gudang, belum dibaca', 'warna' => 'hijau', 'url' => 'laporan_masuk.php'];
}
usort($notif, fn($a, $b) => ($b['n'] > 0) <=> ($a['n'] > 0));   // yang perlu perhatian di atas
$n_notif = array_sum(array_column($notif, 'n'));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h($judul) ?> | Panel Nalar Rasa</title>
    <link rel="stylesheet" href="style_pekerja.css">
</head>
<body>
<div class="app">
    <aside class="sisi">
        <a href="dashboard.php" class="logo-kotak"><img src="../gambar/logo.png" alt="Kerupuk Nalar Rasa"></a>
        <nav>
            <?php
            // Admin: 12 menu khusus. Role lain: menu sesuai hak akses masing-masing.
            $tampil = [];
            if ($_SESSION['role'] == 'admin') { foreach ($menu_admin as $file => $label) $tampil[$file] = $label; }
            elseif ($_SESSION['role'] == 'gudang') { $tampil = $menu_gudang; }
            else { foreach ($menu as $file => [$label, $roles]) if (in_array($_SESSION['role'], $roles)) $tampil[$file] = $label; }
            foreach ($tampil as $file => $label) { ?>
                <a href="<?= $file ?>" class="<?= $file == $hal ? 'aktif' : '' ?>"><?= svg($ikon[$file] ?? $ikon['stok.php']) ?><span><?= h($label) ?></span></a>
            <?php } ?>
        </nav>
        <div class="keluar-wrap">
            <a href="../index.php"><?= svg('<path d="M3 9l9-6 9 6v11H3z"/>') ?><span>Lihat etalase</span></a>
            <a href="../logout.php"><?= svg('<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>') ?><span>Keluar</span></a>
        </div>
    </aside>

    <main class="isi">
        <svg class="swoosh" viewBox="0 0 420 150" preserveAspectRatio="none" aria-hidden="true">
            <path d="M0 80 C120 10 250 140 420 50 L420 0 L0 0Z" fill="#E6F0E8" opacity=".8"/>
            <path d="M170 105 C260 70 340 120 420 78 L420 108 C340 150 260 112 170 138Z" fill="#C94A45"/>
        </svg>

        <header class="atas<?= !empty($salam) ? ' atas-melayang' : '' ?>">
            <div>
                <?php if (!empty($salam)) {
                    // Sapaan menyesuaikan jam (WIB), tanggal hari ini, dan peran pengguna
                    $wib  = new DateTime('now', new DateTimeZone('Asia/Jakarta'));
                    $jam  = (int)$wib->format('G');
                    $waktu = ($jam >= 4 && $jam < 11) ? 'Pagi' : (($jam >= 11 && $jam < 15) ? 'Siang' : (($jam >= 15 && $jam < 18) ? 'Sore' : 'Malam'));
                    $nama_hari  = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
                    $nama_bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
                    $tgl_lengkap = $nama_hari[(int)$wib->format('w')] . ', ' . $wib->format('j') . ' ' . $nama_bulan[(int)$wib->format('n')] . ' ' . $wib->format('Y');
                    $nama_depan  = strtok(trim($_SESSION['nama']), ' ');
                    $sub_sapa = [
                        'admin'  => 'Pantau penjualan, pesanan, dan piutang toko hari ini.',
                        'sales'  => 'Semoga lancar kunjungan dan distribusi hari ini.',
                        'gudang' => 'Cek stok dan pesanan yang perlu disiapkan hari ini.',
                    ][$_SESSION['role']] ?? 'Kelola bisnis kerupuk dengan lebih mudah.';
                ?>
                    <?php /* sapaan ada di kartu hero dashboard */ ?>
                <?php } else { ?>
                    <small>Panel Nalar Rasa</small>
                    <h1><?= h($judul) ?></h1>
                <?php } ?>
            </div>
            <div class="ikon-atas">
                <details class="menu-drop">
                    <summary class="lonceng" title="Notifikasi">
                        <?= svg('<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10.3 21a1.9 1.9 0 0 0 3.4 0"/>', 24) ?>
                        <?php if ($n_notif > 0) echo "<i class='badge-notif'>" . ($n_notif > 99 ? '99+' : $n_notif) . "</i>"; ?>
                    </summary>
                    <div class="drop drop-notif">
                        <div class="notif-kepala"><b>Notifikasi</b><span><?= $n_notif > 0 ? "$n_notif perlu perhatian" : "Semua beres" ?></span></div>
                        <?php foreach ($notif as $x) { $ada_ = $x['n'] > 0; ?>
                            <a href="<?= $x['url'] ?>" class="notif-item <?= $ada_ ? 'ada n-' . $x['warna'] : 'kosong' ?>">
                                <span class="notif-ikon"><?= $ada_ ? svg('<circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16h.01"/>', 20) : svg('<circle cx="12" cy="12" r="9"/><path d="M8 12.5l2.7 2.7L16 9.5"/>', 20) ?></span>
                                <span class="notif-teks"><b><?= h($x['judul']) ?></b><small><?= $ada_ ? h($x['ket']) : 'Tidak ada, semua aman' ?></small></span>
                                <span class="notif-jml"><?= $x['n'] ?></span>
                            </a>
                        <?php } ?>
                    </div>
                </details>
                <details class="menu-drop">
                    <summary class="avatar" title="Akun"><?= h(strtoupper(mb_substr($_SESSION['nama'], 0, 1))) ?></summary>
                    <div class="drop">
                        <b><?= h($_SESSION['nama']) ?></b>
                        <span class="kecil"><?= h(ucfirst($_SESSION['role'])) ?> &middot; @<?= h($_SESSION['username']) ?></span>
                        <a href="dashboard.php#profil">Profil Saya</a>
                        <a href="../logout.php">Keluar</a>
                    </div>
                </details>
            </div>
        </header>
        <?php if (!empty($_SESSION['flash'])) {
            $gagal = preg_match('/tidak|salah|sudah|minimal|harus|cukup|invalid|pilih|isi |gagal|bukan|belum|tunggu|terlalu/i', $_SESSION['flash']);
            echo "<div class='toast " . ($gagal ? 'toast-gagal' : '') . "'>" . h($_SESSION['flash']) . "</div>";
            unset($_SESSION['flash']);
        } ?>
<?php
function tabel($sql, $kepala) { global $conn; $q = mysqli_query($conn, $sql);
  echo "<div class='gulir'><table class='tabel'><tr><th>".implode('</th><th>', $kepala)."</th></tr>";
  while ($r = mysqli_fetch_row($q)) echo "<tr><td>".implode('</td><td>', array_map('h', $r))."</td></tr>";
  if (!mysqli_num_rows($q)) echo "<tr><td colspan='".count($kepala)."'>Belum ada data</td></tr>";
  echo "</table></div>"; }
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS stok_keluar (id INT AUTO_INCREMENT PRIMARY KEY, tanggal DATE, produk_id INT, jumlah INT, alasan VARCHAR(100))");
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS pengadaan (id INT AUTO_INCREMENT PRIMARY KEY, tanggal DATE, pemasok_id INT, barang VARCHAR(100), jumlah VARCHAR(30), status VARCHAR(20) DEFAULT 'dipesan')");
?>