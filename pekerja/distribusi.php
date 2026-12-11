<?php include '_atas.php';
pastikan_kolom_rute();

// Distribusi dibagi dua: LANGSUNG (sales mengantar ke outlet, jenis 'distribusi') dan ONLINE (pesanan etalase pelanggan, jenis 'etalase').
// Pesanan online hanya diurus admin & gudang; sales hanya melihat distribusi langsung.
$online = (($_GET['jenis'] ?? '') == 'online') && $_SESSION['role'] != 'sales';
$jenis  = $online ? 'etalase' : 'distribusi';
$qj_url = $online ? 'online' : 'langsung';

// ===== Simpan pencatatan distribusi baru =====
if (isset($_POST['simpan']) && !$online) {
    $outlet = baris("SELECT * FROM outlet WHERE id=?", "i", (int)$_POST['outlet_id']);
    if (!$outlet) {
        echo "<script>alert('Pilih outlet tujuan');</script>";
    } else {
        $items = [];
        foreach ((array)($_POST['produk'] ?? []) as $k => $pid) {
            $jml = (int)($_POST['jumlah'][$k] ?? 0);
            if ($pid != "" && $jml > 0) $items[(int)$pid] = ($items[(int)$pid] ?? 0) + $jml;
        }
        $rute  = $outlet['rute_id'];   // rute otomatis ikut outlet
        // Sales selalu tercatat atas namanya sendiri; admin/gudang boleh memilih sales (harus benar-benar akun sales)
        if ($_SESSION['role'] == 'sales') {
            $sales = (int)$_SESSION['user_login'];
        } else {
            $sales = ($_POST['sales_id'] ?? "") != "" ? (int)(baris("SELECT id FROM users WHERE id=? AND role='sales'", "i", (int)$_POST['sales_id'])['id'] ?? 0) : null;
            if ($sales === 0) $sales = null;
        }
        if ($sales === null && $rute) { $rr = baris("SELECT sales_id FROM rute WHERE id=?", "i", $rute); $sales = $rr['sales_id'] ?? null; }   // otomatis ikut sales pemilik rute
        $tempo = max(0, min(365, (int)($_POST['tempo'] ?? 0)));
        $tgl_dist = $_POST['tanggal'] ?? date("Y-m-d");
        $muka = max(0, (int)($_POST['dibayar'] ?? 0));
        $metode = $_POST['metode'] ?? 'tunai';
        if (!tanggal_valid($tgl_dist) || $tgl_dist > date("Y-m-d")) $hasil = "Tanggal distribusi tidak valid.";
        elseif ($muka > 0 && !in_array($metode, METODE_BAYAR, true)) $hasil = "Metode pembayaran tidak valid.";
        else $hasil = buat_penjualan([
            'jenis' => 'distribusi', 'tanggal' => $tgl_dist,
            'outlet_id' => $outlet['id'], 'sales_id' => $sales, 'rute_id' => $rute,
            'tujuan_nama' => $outlet['nama'], 'tujuan_hp' => null,
            'tujuan_alamat' => $outlet['alamat'], 'tujuan_kota' => $outlet['kota'],
            'luar_kota' => isset($_POST['luar_kota']) ? 1 : 0, 'ekspedisi' => mb_substr(trim((string)($_POST['ekspedisi'] ?? '')), 0, 50),
            'jatuh_tempo' => $tempo > 0 ? date("Y-m-d", strtotime($tgl_dist . " +$tempo days")) : null,
        ], $items);

        if (is_int($hasil)) {
            // Uang muka dicatat lewat fungsi yang sama dengan halaman Pembayaran (dibatasi sisa tagihan,
            // jadi jumlah di tabel pembayaran selalu sama dengan kolom "terbayar")
            $pesan = 'Distribusi berhasil dicatat';
            if ($muka > 0) {
                $bayar = catat_pembayaran($hasil, $tgl_dist, $muka, $metode, 'Dibayar saat distribusi');
                if ($bayar !== true) $pesan .= ", tetapi pembayaran gagal dicatat: $bayar";
            }
            selesai($pesan, 'distribusi.php'); exit;
        } else { echo "<script>alert(" . json_encode($hasil) . ");</script>"; }
    }
}


// ===== Aksi pengiriman =====
// LANGSUNG : hanya satu tombol  -> [Sudah Diantar]  (Baru/Diproses/Dikirim -> Selesai)
// ONLINE   : dua tombol         -> [Kirim] (Diproses -> Dikirim)  lalu  [Sudah Diantar] (Dikirim -> Selesai)
$saya = (int)$_SESSION['user_login'];
$balik = 'distribusi.php' . (($_SERVER['QUERY_STRING'] ?? '') != '' ? '?' . $_SERVER['QUERY_STRING'] : '');   // kembali ke halaman & filter yang sama

// Pengiriman langsung ini milik sales? (ditugaskan ke dia, atau belum ada sales tapi outlet-nya ada di rute miliknya)
function milik_sales($id, $sales) {
    return baris("SELECT p.id FROM penjualan p LEFT JOIN outlet o ON o.id = p.outlet_id LEFT JOIN rute r ON r.id = o.rute_id
                  WHERE p.id = ? AND p.jenis = 'distribusi' AND (p.sales_id = ? OR (p.sales_id IS NULL AND r.sales_id = ?))", "iii", $id, $sales, $sales);
}

if (isset($_POST['aksi'])) {
    $id = (int)($_POST['id'] ?? 0);
    $p = baris("SELECT id, jenis, status_kirim, total, terbayar FROM penjualan WHERE id=? AND jenis IN ('distribusi','etalase')", "i", $id);
    if (!$p) { selesai('Pengiriman tidak ditemukan', $balik); exit; }
    if ($p['jenis'] == 'etalase' && $_SESSION['role'] == 'sales') { selesai('Pesanan online tidak bisa diubah oleh sales', $balik); exit; }
    if ($p['jenis'] == 'distribusi' && $_SESSION['role'] == 'sales' && !milik_sales($id, $saya)) { selesai('Pengiriman ini bukan milik Anda', $balik); exit; }

    $aksi = $_POST['aksi']; $st = $p['status_kirim'];
    if ($aksi == 'antar' && $p['jenis'] == 'distribusi' && in_array($st, ['baru', 'diproses', 'dikirim'], true)) {
        $hasil = ubah_status_pesanan($id, 'diterima', null, 'distribusi'); $ok = 'Pengiriman ditandai sudah diantar';
    } elseif ($aksi == 'kirim' && $p['jenis'] == 'etalase' && $st == 'diproses') {
        if ((int)$p['terbayar'] < (int)$p['total']) $hasil = 'Pesanan online harus lunas sebelum dikirim';
        else {
            $resi = mb_substr(trim((string)($_POST['resi'] ?? '')), 0, 50);
            $hasil = ubah_status_pesanan($id, 'dikirim', $resi, 'etalase'); $ok = 'Pesanan online ditandai Dikirim';
        }
    } elseif ($aksi == 'antar' && $p['jenis'] == 'etalase' && $st == 'dikirim') {
        $hasil = ubah_status_pesanan($id, 'diterima', null, 'etalase'); $ok = 'Pesanan online ditandai sudah diantar';
    } else {
        $hasil = 'Langkah ini tidak bisa dilakukan, status pengiriman sudah berubah. Muat ulang halaman.';
    }
    selesai($hasil === true ? $ok : $hasil, $balik); exit;
}

// ===== Filter + pagination =====
// Default: hanya pengiriman yang belum selesai (yang perlu ditangani). Sales hanya melihat pengirimannya sendiri.
$cari = trim($_GET['cari'] ?? "");
$stf = $_GET['status'] ?? 'aktif';
if (!in_array($stf, ['aktif', 'diterima', 'batal', 'semua'], true)) $stf = 'aktif';
$where = "WHERE p.jenis='$jenis'"; $tp = ""; $pr = [];
if ($stf == 'aktif') $where .= " AND p.status_kirim IN ('baru','diproses','dikirim')";
elseif ($stf != 'semua') { $where .= " AND p.status_kirim=?"; $tp .= "s"; $pr[] = $stf; }
if ($_SESSION['role'] == 'sales') { $where .= " AND (p.sales_id=? OR (p.sales_id IS NULL AND ro.sales_id=?))"; $tp .= "ii"; array_push($pr, $saya, $saya); }
if ($cari != "") {
    $where .= " AND (p.kode LIKE ? OR COALESCE(o.nama, p.tujuan_nama) LIKE ? OR p.tujuan_kota LIKE ? OR p.tujuan_nama LIKE ?)";
    $tp .= "ssss"; $l = "%$cari%"; array_push($pr, $l, $l, $l, $l);
}
$limit = 10;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$start = ($page - 1) * $limit;
$dari = "FROM penjualan p LEFT JOIN outlet o ON o.id=p.outlet_id LEFT JOIN rute ro ON ro.id=o.rute_id";
// Angka ringkasan & jumlah per tab (mengikuti batas sales)
$skop = ""; $skop_tp = ""; $skop_pr = [];
if ($_SESSION['role'] == 'sales') { $skop = " AND (p.sales_id=? OR (p.sales_id IS NULL AND ro.sales_id=?))"; $skop_tp = "ii"; $skop_pr = [$saya, $saya]; }
$jml = ['baru' => 0, 'diproses' => 0, 'dikirim' => 0, 'diterima' => 0, 'batal' => 0];
$qj = db("SELECT p.status_kirim s, COUNT(*) n $dari WHERE p.jenis='$jenis'$skop GROUP BY p.status_kirim", $skop_tp, ...$skop_pr);
while ($x = mysqli_fetch_assoc($qj)) $jml[$x['s']] = (int)$x['n'];
$selesai_hari_ini = (int)baris("SELECT COUNT(*) n $dari WHERE p.jenis='$jenis' AND p.status_kirim='diterima' AND DATE(p.tgl_antar)=CURDATE()$skop", $skop_tp, ...$skop_pr)['n'];
$total = baris("SELECT COUNT(*) n $dari $where", $tp, ...$pr)['n'];
$totalPage = max(1, ceil($total / $limit));
$qs = http_build_query(['jenis' => $qj_url, 'status' => $stf, 'cari' => $cari]);

$pr[] = $start; $pr[] = $limit;
$list = db("SELECT p.*, COALESCE(o.nama, p.tujuan_nama, '-') tujuan, s.nama sales, r.nama_rute,
            (SELECT GROUP_CONCAT(CONCAT(pr.nama,' x',i.jumlah) SEPARATOR ', ') FROM penjualan_item i JOIN produk pr ON pr.id=i.produk_id WHERE i.penjualan_id=p.id) isi
            $dari LEFT JOIN users s ON s.id=p.sales_id LEFT JOIN rute r ON r.id=p.rute_id
            $where ORDER BY p.id DESC LIMIT ?, ?", $tp . "ii", ...$pr);

$produk = mysqli_query($conn, "SELECT id, nama FROM produk WHERE aktif=1 ORDER BY nama");
$opt_produk = "<option value=''>-- produk --</option>";
while ($p = mysqli_fetch_assoc($produk)) $opt_produk .= "<option value='{$p['id']}'>" . h($p['nama']) . " (stok " . stok_produk($p['id']) . ")</option>";

// Tombol aksi sesuai status (hanya satu langkah berikutnya yang ditampilkan)
function tombol_aksi($id, $aksi, $teks, $kelas = '', $konfirmasi = '') {
    $js = $konfirmasi != '' ? " onclick=\"return confirm('" . h($konfirmasi) . "')\"" : '';
    return "<form method='POST' class='aksi'><input type='hidden' name='id' value='" . (int)$id . "'>"
         . "<button type='submit' name='aksi' value='$aksi' class='btn btn-kecil $kelas'$js>$teks</button></form>";
}
?>

<?php if ($_SESSION['role'] != 'sales') { ?>
<nav class="dist-tab dist-jenis">
    <a href="?jenis=langsung" class="<?= $online ? '' : 'aktif' ?>">Distribusi Langsung</a>
    <a href="?jenis=online" class="<?= $online ? 'aktif' : '' ?>">Distribusi Online</a>
</nav>
<?php } ?>

<div class="stat">
    <div class="merah"><span><?= $online ? 'Perlu dikirim' : 'Belum dikirim' ?></span><b><?= $online ? $jml['diproses'] : $jml['baru'] + $jml['diproses'] ?></b></div>
    <?php if ($online) { ?><div><span>Menunggu lunas / disiapkan</span><b><?= $jml['baru'] ?></b></div><?php } ?>
    <div><span>Sedang dikirim</span><b><?= $jml['dikirim'] ?></b></div>
    <div><span>Selesai hari ini</span><b><?= $selesai_hari_ini ?></b></div>
</div>

<?php if (!$online) { ?>
<details class="panel dist-form">
    <summary>&#43; Catat distribusi baru</summary>
    <div class="form-ringkas">
    <form method="POST">
        <div class="baris-atas">
            <select name="outlet_id" required><option value="">Pilih outlet tujuan...</option>
            <?php
            if ($_SESSION['role'] == 'sales') {   // outlet di rute sendiri tampil lebih dulu; outlet rute lain di grup terpisah
                $q = mysqli_query($conn, "SELECT o.id, o.nama, o.kota, COALESCE(r.sales_id = " . (int)$saya . ", 0) AS milik FROM outlet o LEFT JOIN rute r ON r.id=o.rute_id ORDER BY milik DESC, o.nama");
                $g1 = $g2 = '';
                while ($o = mysqli_fetch_assoc($q)) {
                    $opt = "<option value='{$o['id']}'>" . h($o['nama']) . " - " . h($o['kota']) . "</option>";
                    if ($o['milik']) $g1 .= $opt; else $g2 .= $opt;
                }
                if ($g1 != '') echo "<optgroup label='Outlet di rute saya'>$g1</optgroup>";
                if ($g2 != '') echo "<optgroup label='Outlet di rute lain'>$g2</optgroup>";
            } else {
                $q = mysqli_query($conn, "SELECT id, nama, kota FROM outlet ORDER BY nama");
                while ($o = mysqli_fetch_assoc($q)) echo "<option value='{$o['id']}'>" . h($o['nama']) . " - " . h($o['kota']) . "</option>";
            } ?>
            </select>
            <input type="date" name="tanggal" value="<?= date("Y-m-d") ?>" required title="Tanggal">
        </div>

        <div id="daftar-item"></div>

        <details class="opsi-lanjut">
            <summary>Pengaturan lain (sales, ekspedisi, pembayaran)</summary>
            <div class="form-grid">
                <?php if ($_SESSION['role'] != 'sales') { ?><div><label>Sales Pengantar</label>
                    <select name="sales_id"><option value="">-- pilih sales --</option>
                    <?php $q = mysqli_query($conn, "SELECT id, nama FROM users WHERE role='sales' ORDER BY nama");
                    while ($s = mysqli_fetch_assoc($q)) echo "<option value='{$s['id']}'>" . h($s['nama']) . "</option>"; ?>
                    </select></div><?php } ?>
                <div><label>Ekspedisi / Kendaraan</label><input type="text" name="ekspedisi" placeholder="Mobil toko / JNE Cargo"></div>
                <div><label>Tempo (hari, 0 = tunai)</label><input type="number" name="tempo" min="0" value="0"></div>
                <div><label>Dibayar di muka (Rp)</label><input type="number" name="dibayar" min="0" value="0"></div>
                <div><label>Metode bayar</label><select name="metode"><option value="tunai">Tunai</option><option value="transfer">Transfer</option><option value="qris">QRIS</option></select></div>
                <div><label><input type="checkbox" name="luar_kota" style="width:auto"> Kirim ke luar kota</label></div>
            </div>
        </details>

        <button type="submit" name="simpan" style="margin-top:14px">Simpan</button>

        <template id="tpl-item">
            <div class="item-baris"><select name="produk[]"><?= $opt_produk ?></select><input type="number" name="jumlah[]" min="1" placeholder="Jml"><button type="button" class="hapus-item" title="Hapus">&times;</button></div>
        </template>
        <script>
        (function () {
            var daftar = document.getElementById('daftar-item'), tpl = document.getElementById('tpl-item');
            function tambah() { daftar.appendChild(tpl.content.cloneNode(true)); rapikan(); }
            function rapikan() { daftar.classList.toggle('banyak', daftar.children.length > 1); }
            // pilih produk di baris terakhir -> otomatis muncul baris baru
            daftar.addEventListener('change', function (e) {
                if (e.target.name === 'produk[]' && e.target.value !== '' && e.target.closest('.item-baris') === daftar.lastElementChild) {
                    tambah();
                    e.target.closest('.item-baris').querySelector('input').focus();
                }
            });
            daftar.addEventListener('click', function (e) {
                if (e.target.classList.contains('hapus-item')) { e.target.parentNode.remove(); rapikan(); }
            });
            tambah();
        })();
        </script>
    </form>
    </div>
</details>
<?php } ?>

<div class="panel">
    <h2><?= $online ? 'Daftar Pengiriman Online (pesanan etalase)' : 'Daftar Pengiriman Langsung' ?></h2>
    <div class="dist-bar tidak-cetak">
        <nav class="dist-tab">
            <?php
            $tab = ['aktif' => ['Belum selesai', $jml['baru'] + $jml['diproses'] + $jml['dikirim']], 'diterima' => ['Selesai', $jml['diterima']],
                    'batal' => ['Batal', $jml['batal']], 'semua' => ['Semua', array_sum($jml)]];
            foreach ($tab as $kunci => [$nama_tab, $n_tab])
                echo "<a href='?jenis=$qj_url&amp;status=$kunci&amp;cari=" . rawurlencode($cari) . "' class='" . ($stf == $kunci ? 'aktif' : '') . "'>$nama_tab <span>$n_tab</span></a>";
            ?>
        </nav>
        <form method="GET" class="dist-cari">
            <input type="hidden" name="jenis" value="<?= $qj_url ?>">
            <input type="hidden" name="status" value="<?= h($stf) ?>">
            <input type="text" name="cari" value="<?= h($cari) ?>" placeholder="<?= $online ? 'Cari kode / pemesan / kota' : 'Cari kode / outlet / kota' ?>">
            <button type="submit">Cari</button>
        </form>
    </div>

    <?php $ada = false; while ($r = mysqli_fetch_assoc($list)) {
        $ada = true; $st = $r['status_kirim']; $sisa = $r['total'] - $r['terbayar'];
        // Tombol sesuai jenis: LANGSUNG hanya "Sudah Diantar"; ONLINE "Kirim" lalu "Sudah Diantar"
        $ah = '';
        if (!$online) {
            if (in_array($st, ['baru', 'diproses', 'dikirim'], true))
                $ah .= tombol_aksi($r['id'], 'antar', '&#10003; Sudah Diantar', '', 'Tandai pengiriman ini sudah diantar?');
        } else {
            if ($st == 'baru') $ah .= "<span class='kecil'>" . ($r['terbayar'] >= $r['total'] ? 'Menunggu disiapkan gudang' : (!empty($r['bukti_bayar']) ? 'Bukti transfer masuk, menunggu pembayaran dicatat lunas' : 'Menunggu pembayaran')) . "</span>";
            if ($st == 'diproses') {
                if ((int)$r['terbayar'] >= (int)$r['total'])
                    $ah .= "<form method='POST' class='aksi'><input type='hidden' name='id' value='" . (int)$r['id'] . "'>"
                         . "<input type='text' name='resi' value='" . h($r['resi']) . "' placeholder='No. resi (jika ada)' size='14'>"
                         . "<button type='submit' name='aksi' value='kirim' class='btn btn-kecil' onclick=\"return confirm('Tandai pesanan ini sudah dikirim?')\">Kirim</button></form>";
                else $ah .= "<span class='kecil'>Belum lunas, belum bisa dikirim</span>";
            }
            if ($st == 'dikirim') $ah .= tombol_aksi($r['id'], 'antar', '&#10003; Sudah Diantar', '', 'Tandai pesanan ini sudah diantar?');
            if (!empty($r['resi']) && in_array($st, ['dikirim', 'diterima'], true)) $ah = "<span class='kecil'>Resi: " . h($r['resi']) . "</span>" . $ah;
        }
        $info = [];
        if (!$online && $_SESSION['role'] != 'sales' && $r['sales']) $info[] = 'Sales: ' . h($r['sales']);
        if ($online && $r['tujuan_hp']) $info[] = 'HP: ' . h($r['tujuan_hp']);
        if ($r['nama_rute']) $info[] = 'Rute: ' . h($r['nama_rute']);
        if ($r['ekspedisi']) $info[] = h($r['ekspedisi']);
    ?>
    <div class="dist-kartu dist-<?= h($st) ?>">
        <div class="dist-kepala">
            <b><?= h($r['kode']) ?></b> <?= badge_kirim($st) ?>
            <span class="kecil"><?= tgl($r['tanggal']) ?><?= $st == 'diterima' && $r['tgl_antar'] ? " &middot; diantar " . h(date("d/m H:i", strtotime($r['tgl_antar']))) : "" ?></span>
        </div>
        <div class="dist-badan">
            <div>
                <b><?= h($r['tujuan']) ?></b><?= $r['luar_kota'] ? " <span class='badge b-dikirim'>luar kota</span>" : "" ?><br>
                <span class="kecil"><?php $kota_ = (string)$r['tujuan_kota']; $alamat_ = (string)$r['tujuan_alamat'];
                    if ($kota_ != '' && $alamat_ != '' && stripos($alamat_, $kota_) === false) $alamat_ .= ', ' . $kota_;
                    elseif ($alamat_ == '') $alamat_ = $kota_;
                    echo h($alamat_); ?></span>
                <div class="dist-isi"><?= h($r['isi']) ?></div>
            </div>
            <div class="dist-meta">
                <b><?= rupiah($r['total']) ?></b>
                <?= $sisa > 0 ? "<span class='kecil dist-belum'>Belum dibayar " . rupiah($sisa) . "</span>" : "<span class='kecil'>Lunas</span>" ?>
                <?php if ($info) echo "<span class='kecil'>" . implode(' &middot; ', $info) . "</span>"; ?>
            </div>
        </div>
        <?php if ($ah != '') echo "<div class='dist-aksi'>$ah</div>"; ?>
    </div>
    <?php } if (!$ada) echo "<p class='kecil'>Tidak ada pengiriman pada tampilan ini.</p>"; ?>

    <div class="paging">
        <b>Total</b> <?= $total ?> pengiriman
        <?php if ($page > 1) { ?><a href="?page=<?= $page - 1 ?>&<?= $qs ?>">Prev</a><?php } ?>
        Halaman <?= $page ?> dari <?= $totalPage ?>
        <?php if ($page < $totalPage) { ?><a href="?page=<?= $page + 1 ?>&<?= $qs ?>">Next</a><?php } ?>
    </div>
</div>
<?php include '_bawah.php'; ?>