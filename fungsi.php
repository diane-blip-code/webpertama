<?php
// ===== Sesi yang lebih aman (cookie tidak bisa dibaca JavaScript & tidak ikut dikirim dari situs lain) =====
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', '28800');   // sesi bertahan 8 jam kerja (dulu 24 menit)
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
}
if (!headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');          // cegah halaman dibuka di dalam iframe situs lain (clickjacking)
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
}
require_once __DIR__ . '/koneksi.php';

// ===== Perlindungan CSRF (otomatis untuk SEMUA form POST & tombol hapus) =====
// Token disisipkan otomatis ke setiap <form method="POST"> dan link "?hapus..." lewat output buffer,
// jadi file halaman tidak perlu diubah satu per satu.
function csrf_token() {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_sisip($html) {
    foreach (headers_list() as $hd)   // hanya untuk halaman HTML (bukan PDF / Excel / JSON)
        if (stripos($hd, 'content-type:') === 0 && stripos($hd, 'text/html') === false) return $html;
    if (empty($_SESSION['csrf'])) return $html;
    $t = $_SESSION['csrf'];
    $html = preg_replace('/(<form\b[^>]*\bmethod\s*=\s*["\']?post\b["\']?[^>]*>)/i', '$1<input type="hidden" name="_csrf" value="' . $t . '">', $html);
    $html = preg_replace('/(href\s*=\s*["\'][^"\']*[?&]hapus[a-z_]*=[^"\'#]*)/i', '$1&amp;_csrf=' . $t, $html);
    $html = preg_replace('/<head>/i', '<head><meta name="csrf-token" content="' . $t . '">', $html, 1);
    return $html;
}
function csrf_cek() {
    $perlu = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    if (!$perlu) foreach (array_keys($_GET) as $k) if (strpos($k, 'hapus') === 0) { $perlu = true; break; }
    if (!$perlu) return;
    $t = $_POST['_csrf'] ?? $_GET['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (is_string($t) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $t)) return;
    http_response_code(403);
    $besar = empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
    exit("<!DOCTYPE html><html lang='id'><meta charset='UTF-8'><meta name='viewport' content='width=device-width, initial-scale=1'>
          <title>Permintaan ditolak</title><body style='font-family:sans-serif;max-width:480px;margin:60px auto;padding:0 16px'>
          <h3>Permintaan ditolak</h3><p>" . ($besar ? "File yang diunggah terlalu besar." : "Halaman sudah terlalu lama terbuka atau permintaan tidak berasal dari aplikasi ini.") . "</p>
          <p><a href='javascript:history.back()'>&larr; Kembali</a>, muat ulang halaman, lalu coba lagi.</p></body></html>");
}
csrf_token();
csrf_cek();
ob_start('csrf_sisip');

// ===== Pengaturan toko (ubah di sini) =====
const NAMA_TOKO   = "Kerupuk Nalar Rasa";
const BANK_NAMA   = "Mandiri";
const BANK_REK    = "1080-03-123119-5";
const BANK_ATAS   = "Muhammad Ramdani";
// Nomor WhatsApp toko, format internasional tanpa + atau spasi (contoh: 6281234567890).
// Kosong = tombol WhatsApp disembunyikan.
const WA_TOKO     = "";
// Kota tempat toko berada (contoh: "Pekanbaru"). Bila diisi, alamat di kota ini otomatis
// memakai Kurir Toko, dan alamat di kota lain hanya bisa memakai ekspedisi luar kota.
// Kosong = semua jasa pengiriman bisa dipilih untuk alamat mana pun.
const KOTA_TOKO   = "";

// Ongkir flat per pengiriman: [nama => [tarif, luar_kota]]
$EKSPEDISI = [
    "Kurir Toko (dalam kota)"        => [10000, 0],
    "JNE Reguler (luar kota)"        => [25000, 1],
    "J&T Express (luar kota)"        => [22000, 1],
    "Cargo (luar kota, jumlah besar)" => [50000, 1],
];

// Menjalankan query dengan prepared statement
function db($sql, $types = "", ...$p) {
    global $conn;
    $st = mysqli_prepare($conn, $sql);
    if ($types != "") mysqli_stmt_bind_param($st, $types, ...$p);
    mysqli_stmt_execute($st);
    $r = mysqli_stmt_get_result($st);
    return $r !== false ? $r : true;
}
function baris($sql, $types = "", ...$p) { return mysqli_fetch_assoc(db($sql, $types, ...$p)); }
function rupiah($n) { return "Rp " . number_format((int)$n, 0, ',', '.'); }
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function tgl($d) { return $d ? date("d/m/Y", strtotime($d)) : "-"; }

// ===== Login & hak akses =====
function set_sesi($u) {
    $_SESSION['user_login'] = $u['id'];
    $_SESSION['username']   = $u['username'];
    $_SESSION['nama']       = $u['nama'];
    $_SESSION['role']       = $u['role'];
}
// Token "Remember me" disimpan di database dalam bentuk hash, jadi kalau database bocor token tidak bisa dipakai
function hash_token($t) { return hash('sha256', (string)$t); }
function buat_remember($uid) {
    $token = bin2hex(random_bytes(32));
    db("UPDATE users SET remember_token=? WHERE id=?", "si", hash_token($token), $uid);
    setcookie("rememberUser", $token, ['expires' => time() + 86400 * 7, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
              'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
}
function pulihkan_login() {
    // cek remember me
    if (!isset($_SESSION['user_login']) && isset($_COOKIE['rememberUser']) && is_string($_COOKIE['rememberUser'])) {
        $u = baris("SELECT id, username, nama, role FROM users WHERE remember_token = ?", "s", hash_token($_COOKIE['rememberUser']));
        if ($u) { session_regenerate_id(true); set_sesi($u); buat_remember($u['id']); }   // token diganti tiap dipakai
        else setcookie("rememberUser", "", time() - 3600, "/");
    }
}
function cek_login($roles = null, $prefix = "") {
    pulihkan_login();
    if (!isset($_SESSION['user_login'])) {
        header("Location: {$prefix}login.php");
        exit;
    }
    if ($roles !== null && !in_array($_SESSION['role'], (array)$roles, true)) {
        while (ob_get_level()) ob_end_clean();
        http_response_code(403);
        $ke = $_SESSION['role'] == 'pelanggan' ? "{$prefix}index.php" : "{$prefix}pekerja/dashboard.php";
        echo "<script>alert('Anda tidak punya akses ke halaman ini'); window.location=" . json_encode($ke) . ";</script>";
        exit;
    }
}
function sudah_login() { pulihkan_login(); return isset($_SESSION['user_login']); }
function pekerja() { return isset($_SESSION['role']) && $_SESSION['role'] != 'pelanggan'; }

// ===== Stok =====
function stok_produk($pid, $kunci = false) {
    // $kunci = true dipakai di dalam transaksi supaya dua pesanan bersamaan tidak menjual stok yang sama
    $r = baris("SELECT COALESCE(SUM(sisa),0) t FROM stok_batch WHERE produk_id=? AND tgl_kadaluarsa >= CURDATE()" . ($kunci ? " FOR UPDATE" : ""), "i", $pid);
    return (int)$r['t'];
}
// FIFO: batch yang paling cepat kadaluarsa dipakai lebih dulu
function kurangi_stok($pid, $qty) {
    $r = db("SELECT id, sisa FROM stok_batch WHERE produk_id=? AND sisa>0 AND tgl_kadaluarsa >= CURDATE() ORDER BY tgl_kadaluarsa ASC, id ASC", "i", $pid);
    while ($qty > 0 && $b = mysqli_fetch_assoc($r)) {
        $ambil = min($qty, $b['sisa']);
        db("UPDATE stok_batch SET sisa = sisa - ? WHERE id=?", "ii", $ambil, $b['id']);
        $qty -= $ambil;
    }
}
function kembalikan_stok($pid, $qty) {
    $b = baris("SELECT id FROM stok_batch WHERE produk_id=? ORDER BY tgl_kadaluarsa DESC, id DESC LIMIT 1", "i", $pid);
    if ($b) db("UPDATE stok_batch SET sisa = sisa + ? WHERE id=?", "ii", $qty, $b['id']);
}
// Kembalikan stok semua barang dalam satu transaksi penjualan (dipakai saat pesanan dibatalkan)
function kembalikan_semua_stok($penjualan_id) {
    $it = db("SELECT produk_id, jumlah FROM penjualan_item WHERE penjualan_id=?", "i", $penjualan_id);
    $daftar = [];
    while ($x = mysqli_fetch_assoc($it)) $daftar[] = $x;
    foreach ($daftar as $x) kembalikan_stok($x['produk_id'], $x['jumlah']);
}

// ===== Validasi umum =====
const STATUS_KIRIM = ['baru', 'diproses', 'dikirim', 'diterima', 'batal'];
const METODE_BAYAR = ['tunai', 'transfer', 'qris'];
function tanggal_valid($t) {
    return is_string($t) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $t, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
}

// ===== Ubah status pengiriman (dipakai distribusi.php & pemesanan.php) =====
// Return true bila berhasil, atau pesan error (string).
// - Pesanan dibatalkan -> stok dikembalikan (sekali saja, di dalam transaksi)
// - Pesanan yang sudah batal TIDAK bisa diaktifkan lagi (dulu stoknya hilang dua kali / terjual ganda)
function ubah_status_pesanan($id, $baru, $resi = null, $syarat_jenis = null) {
    global $conn;
    if (!in_array($baru, STATUS_KIRIM, true)) return "Status tidak valid.";
    $conn->begin_transaction();
    try {
        $p = baris("SELECT id, jenis, status_kirim FROM penjualan WHERE id=? FOR UPDATE", "i", $id);
        if (!$p || ($syarat_jenis !== null && $p['jenis'] != $syarat_jenis)) { $conn->rollback(); return "Pesanan tidak ditemukan."; }
        if ($p['status_kirim'] == 'batal' && $baru != 'batal') {
            $conn->rollback();
            return "Pesanan yang sudah dibatalkan tidak bisa diaktifkan lagi karena stoknya sudah dikembalikan. Silakan buat pesanan baru.";
        }
        if ($p['status_kirim'] != 'batal' && $baru == 'batal') kembalikan_semua_stok($id);
        // Distribusi langsung & online: jam antar tercatat otomatis saat "Selesai", dan dihapus bila tanda selesai dibatalkan
        if ($baru == 'diterima' && $p['status_kirim'] != 'diterima') db("UPDATE penjualan SET tgl_antar=NOW() WHERE id=?", "i", $id);
        elseif ($baru != 'diterima') db("UPDATE penjualan SET tgl_antar=NULL WHERE id=?", "i", $id);
        if ($resi === null) {
            db("UPDATE penjualan SET status_kirim=? WHERE id=?", "si", $baru, $id);
        } else {
            $resi = mb_substr(trim((string)$resi), 0, 50);
            db("UPDATE penjualan SET status_kirim=?, resi=? WHERE id=?", "ssi", $baru, $resi === '' ? null : $resi, $id);
        }
        $conn->commit();
        return true;
    } catch (Throwable $e) {
        $conn->rollback();
        return "Status gagal diperbarui, silakan coba lagi.";
    }
}

// ===== Catat pembayaran / cicilan (dipakai pembayaran.php & distribusi.php) =====
// $sales_id diisi bila yang mencatat adalah sales: hanya boleh transaksi miliknya (atau yang belum punya sales).
function catat_pembayaran($id, $tanggal, $jumlah, $metode, $catatan = '', $sales_id = null) {
    global $conn;
    $jumlah = (int)$jumlah;
    if ($jumlah <= 0) return "Jumlah pembayaran harus lebih dari 0.";
    if (!in_array($metode, METODE_BAYAR, true)) return "Metode pembayaran tidak valid.";
    if (!tanggal_valid($tanggal) || $tanggal > date('Y-m-d')) return "Tanggal pembayaran tidak valid (tidak boleh di masa depan).";
    // Pastikan kolom penerima tersedia sebelum transaksi dimulai (ALTER TABLE dapat melakukan implicit commit).
    $cek_penerima = mysqli_query($conn, "SHOW COLUMNS FROM pembayaran LIKE 'diterima_oleh_sales_id'");
    if ($cek_penerima && mysqli_num_rows($cek_penerima) === 0) {
        if (!mysqli_query($conn, "ALTER TABLE pembayaran ADD COLUMN diterima_oleh_sales_id INT NULL, ADD KEY idx_pembayaran_sales_penerima (diterima_oleh_sales_id)")) {
            return "Gagal menyiapkan kolom penerima pembayaran.";
        }
    }
    $conn->begin_transaction();
    try {
        $p = baris("SELECT id, jenis, total, terbayar, status_kirim, sales_id FROM penjualan WHERE id=? FOR UPDATE", "i", $id);
        $err = null;
        if (!$p) $err = "Transaksi tidak ditemukan.";
        elseif ($sales_id !== null && ($p['jenis'] != 'distribusi' || ($p['sales_id'] !== null && (int)$p['sales_id'] !== (int)$sales_id)))
            $err = "Transaksi ini bukan milik Anda.";
        elseif ($p['status_kirim'] == 'batal') $err = "Transaksi ini sudah dibatalkan.";
        elseif ($p['total'] - $p['terbayar'] <= 0) $err = "Transaksi ini sudah lunas.";
        if ($err) { $conn->rollback(); return $err; }
        $jumlah = min($jumlah, $p['total'] - $p['terbayar']);   // tidak boleh melebihi sisa tagihan
        db("INSERT INTO pembayaran (penjualan_id, tanggal, jumlah, metode, catatan, diterima_oleh_sales_id) VALUES (?,?,?,?,?,?)", "isissi",
           $id, $tanggal, $jumlah, $metode, mb_substr(trim((string)$catatan), 0, 200), $sales_id);
        db("UPDATE penjualan SET terbayar = terbayar + ? WHERE id=?", "ii", $jumlah, $id);
        $conn->commit();
        return true;
    } catch (Throwable $e) {
        $conn->rollback();
        return "Pembayaran gagal dicatat, silakan coba lagi.";
    }
}

// ===== Membuat transaksi (dipakai distribusi & etalase) =====
// $d = data transaksi, $items = [produk_id => jumlah]. Return: id transaksi (int) atau pesan error (string)
function buat_penjualan($d, $items) {
    global $conn;
    $conn->begin_transaction();
    try {
        $hasil = proses_penjualan($d, $items);
        if (is_int($hasil)) $conn->commit(); else $conn->rollback();
        return $hasil;
    } catch (Throwable $e) {
        $conn->rollback();
        return "Pesanan gagal diproses, silakan coba lagi.";
    }
}
function proses_penjualan($d, $items) {
    global $conn;
    $total = 0; $rows = [];
    foreach ($items as $pid => $qty) {
        $qty = (int)$qty;
        if ($qty <= 0) continue;
        $p = baris("SELECT id, nama, harga FROM produk WHERE id=? AND aktif=1", "i", $pid);
        if (!$p) continue;
        $sisa = stok_produk($pid, true);
        if ($sisa < $qty) return "Stok {$p['nama']} tidak cukup (tersisa $sisa).";
        $rows[] = [$p, $qty];
        $total += $p['harga'] * $qty;
    }
    if (!$rows) return "Pilih minimal satu produk.";
    $ongkir = (int)($d['ongkir'] ?? 0);
    $total += $ongkir;
    $tempo = !empty($d['jatuh_tempo']) && tanggal_valid($d['jatuh_tempo']) ? $d['jatuh_tempo'] : null;
    $tanggal = $d['tanggal'] ?? date("Y-m-d");
    if (!tanggal_valid($tanggal) || $tanggal > date("Y-m-d")) return "Tanggal transaksi tidak valid (tidak boleh di masa depan).";
    $kode = "TMP" . bin2hex(random_bytes(8));   // sementara; diganti kode final berdasarkan ID (pasti unik)
    $jenis = $d['jenis'];
    $outlet = $d['outlet_id'] ?? null; $plg = $d['pelanggan_id'] ?? null;
    $sales = $d['sales_id'] ?? null;   $rute = $d['rute_id'] ?? null;
    $nama = $d['tujuan_nama'] ?? null; $hp = $d['tujuan_hp'] ?? null;
    $alamat = $d['tujuan_alamat'] ?? null; $kota = $d['tujuan_kota'] ?? null;
    $luar = (int)($d['luar_kota'] ?? 0); $eks = $d['ekspedisi'] ?? null;
    // Status pengiriman selalu dimulai dari 'baru'. Pembayaran lunas tidak boleh
    // otomatis mengubah status pengiriman menjadi 'diterima' atau 'selesai'.
    db("INSERT INTO penjualan (kode,tanggal,jenis,outlet_id,pelanggan_id,sales_id,rute_id,tujuan_nama,tujuan_hp,tujuan_alamat,tujuan_kota,luar_kota,ekspedisi,ongkir,total,jatuh_tempo,status_kirim)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?, 'baru')",
        "sssiiiissssisiis", $kode, $tanggal, $jenis, $outlet, $plg, $sales, $rute, $nama, $hp, $alamat, $kota, $luar, $eks, $ongkir, $total, $tempo);
    $id = $conn->insert_id;
    // Kode invoice: INV + tanggal (yymmdd) + nomor urut ID 5 digit -> tidak mungkin kembar
    db("UPDATE penjualan SET kode=? WHERE id=?", "si", "INV" . date("ymd", strtotime($tanggal)) . str_pad($id, 5, "0", STR_PAD_LEFT), $id);
    foreach ($rows as [$p, $qty]) {
        db("INSERT INTO penjualan_item (penjualan_id, produk_id, jumlah, harga) VALUES (?,?,?,?)", "iiii", $id, $p['id'], $qty, $p['harga']);
        kurangi_stok($p['id'], $qty);
    }
    return $id;
}

// Data laporan penjualan & distribusi (dipakai laporan.php, export_excel.php, export_pdf.php)
function ambil_laporan($dari, $sampai, $jenis = "") {
    $sql = "SELECT p.*, COALESCE(o.nama, p.tujuan_nama, '-') AS tujuan, s.nama AS sales, r.nama_rute
            FROM penjualan p
            LEFT JOIN outlet o ON o.id = p.outlet_id
            LEFT JOIN users s ON s.id = p.sales_id
            LEFT JOIN rute r ON r.id = p.rute_id
            WHERE p.tanggal BETWEEN ? AND ? AND p.status_kirim <> 'batal'";
    if ($jenis != "") return db($sql . " AND p.jenis = ? ORDER BY p.tanggal, p.id", "sss", $dari, $sampai, $jenis);
    return db($sql . " ORDER BY p.tanggal, p.id", "ss", $dari, $sampai);
}

// ===== Keranjang belanja (disimpan di sesi: [produk_id => jumlah]) =====
function keranjang() { return $_SESSION['keranjang'] ?? []; }
function jumlah_keranjang() { return count(keranjang()); }
function simpan_keranjang($k) { $_SESSION['keranjang'] = $k; }

// Status pesanan ala marketplace -> tab di "Pesanan Saya"
function tab_pesanan($r) {
    if ($r['status_kirim'] == 'batal')    return 'batal';
    if ($r['status_kirim'] == 'diterima') return 'selesai';
    if ($r['status_kirim'] == 'dikirim')  return 'dikirim';
    return ($r['terbayar'] >= $r['total']) ? 'dikemas' : 'belumbayar';
}


// ===== Bantuan alur pemesanan pelanggan =====
function norm_kota($k) {
    $k = mb_strtolower(trim((string)$k));
    $k = preg_replace('/^(kota administrasi|kota|kabupaten|kab\.?)\s+/u', '', $k);
    return preg_replace('/\s+/', ' ', $k);
}
// true = dalam kota, false = luar kota, null = tidak diketahui (KOTA_TOKO belum diisi)
function alamat_dalam_kota($kota) {
    if (KOTA_TOKO === "") return null;
    return norm_kota($kota) === norm_kota(KOTA_TOKO);
}
function link_wa($pesan) {
    return WA_TOKO === "" ? "" : "https://wa.me/" . WA_TOKO . "?text=" . rawurlencode($pesan);
}
// Sisa hari menuju jatuh tempo (negatif = sudah lewat)
function sisa_hari($tgl) {
    if (!$tgl) return null;
    return (int)floor((strtotime($tgl) - strtotime(date("Y-m-d"))) / 86400);
}
function teks_sisa_hari($tgl) {
    $n = sisa_hari($tgl);
    if ($n === null) return "";
    if ($n < 0) return "Batas bayar sudah lewat";
    if ($n == 0) return "Bayar hari ini";
    return "Sisa $n hari lagi";
}
// Tahap perjalanan pesanan untuk garis waktu: [nama tahap, ...] dan indeks tahap yang sedang berjalan
function garis_waktu($r) {
    $tahap = ["Dipesan", "Dibayar", "Dikemas", "Dikirim", "Selesai"];
    $tab = tab_pesanan($r);
    $aktif = ['belumbayar' => 1, 'dikemas' => 2, 'dikirim' => 3, 'selesai' => 5][$tab] ?? 0;
    return [$tahap, $aktif];   // tahap ke-1..$aktif sudah lewat/selesai, tahap ke-($aktif+1) sedang berjalan
}

// Batalkan pesanan milik pelanggan selama belum dibayar & belum diproses. Return true bila berhasil dibatalkan
function batalkan_pesanan($o) {
    global $conn;
    $conn->begin_transaction();
    try {
        // dikunci & dicek ulang di dalam transaksi supaya tidak bisa dibatalkan dua kali (stok kembali dobel)
        $x = baris("SELECT id, status_kirim, terbayar FROM penjualan WHERE id=? FOR UPDATE", "i", $o['id']);
        if (!$x || $x['status_kirim'] != 'baru' || (int)$x['terbayar'] != 0) { $conn->rollback(); return false; }
        kembalikan_semua_stok($x['id']);
        db("UPDATE penjualan SET status_kirim='batal' WHERE id=?", "i", $x['id']);
        $conn->commit();
        return true;
    } catch (Throwable $e) {
        $conn->rollback();
        return false;
    }
}

// Pesanan etalase yang belum dibayar & belum kirim bukti sampai lewat batas bayar -> dibatalkan otomatis,
// supaya stoknya tidak "tertahan" selamanya dan bisa dibeli pelanggan lain. Dijalankan paling sering 1x / 10 menit.
function batal_otomatis() {
    $kunci = __DIR__ . '/uploads/.batal_otomatis';
    if (is_file($kunci) && time() - filemtime($kunci) < 600) return;
    @touch($kunci);
    try {
        $q = db("SELECT id FROM penjualan WHERE jenis='etalase' AND status_kirim='baru' AND terbayar=0
                 AND bukti_bayar IS NULL AND jatuh_tempo IS NOT NULL AND jatuh_tempo < CURDATE() LIMIT 100");
        $ids = [];
        while ($x = mysqli_fetch_assoc($q)) $ids[] = $x;
        foreach ($ids as $x) batalkan_pesanan($x);
    } catch (Throwable $e) { /* jangan sampai mengganggu halaman */ }
}

// ===== Bukti pembayaran (diunggah pelanggan; kolom dibuat otomatis bila belum ada) =====
const BUKTI_MAKS = 3 * 1024 * 1024;   // batas ukuran gambar bukti: 3 MB
function pastikan_kolom_bukti() {
    global $conn;
    $c = mysqli_query($conn, "SHOW COLUMNS FROM penjualan LIKE 'bukti_bayar'");
    if ($c && mysqli_num_rows($c) == 0) {
        mysqli_query($conn, "ALTER TABLE penjualan ADD bukti_bayar VARCHAR(100) NULL, ADD bukti_waktu DATETIME NULL");
    }
}
// Simpan gambar bukti transfer untuk pesanan $o (baris penjualan). Return pesan error (string) atau true bila berhasil
function simpan_bukti($o, $f) {
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) == UPLOAD_ERR_NO_FILE) return "Pilih foto bukti transfer dulu.";
    if ($f['error'] != UPLOAD_ERR_OK || $f['size'] > BUKTI_MAKS) return "Foto gagal diunggah. Ukuran maksimal 3 MB.";
    $info = @getimagesize($f['tmp_name']);
    $ekstensi = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($ekstensi[$info[2]])) return "File harus berupa gambar JPG, PNG, atau WEBP.";
    if ($o['status_kirim'] == 'batal') return "Pesanan ini sudah dibatalkan.";
    if ($o['total'] - $o['terbayar'] <= 0) return "Pesanan ini sudah lunas.";
    $dir = __DIR__ . "/uploads/bukti";
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $nama = "bukti_" . preg_replace('/[^A-Za-z0-9]/', '', $o['kode']) . "_" . date("dmY_His") . "." . $ekstensi[$info[2]];
    if (!move_uploaded_file($f['tmp_name'], "$dir/$nama")) return "Foto gagal disimpan, coba lagi.";
    if (!empty($o['bukti_bayar']) && is_file("$dir/" . basename($o['bukti_bayar']))) unlink("$dir/" . basename($o['bukti_bayar']));
    db("UPDATE penjualan SET bukti_bayar=?, bukti_waktu=NOW() WHERE id=?", "si", $nama, $o['id']);
    return true;
}
// Kotak unggah bukti (dipakai pesanan_berhasil.php dan pesanan_saya.php). $kembali = alamat tujuan setelah unggah
function form_bukti($r, $kembali) {
    $ada = !empty($r['bukti_bayar']); ?>
    <div class="unggah-bukti">
        <?php if ($ada) { ?>
            <p class="bukti-ok">&#10003; Bukti terkirim (<?= h(date("d/m/Y H:i", strtotime($r['bukti_waktu']))) ?>). Kami akan mengecek pembayaranmu.</p>
            <a class="bukti-lihat" href="uploads/bukti/<?= h($r['bukti_bayar']) ?>" target="_blank" rel="noopener"><img src="uploads/bukti/<?= h($r['bukti_bayar']) ?>" alt="Bukti transfer <?= h($r['kode']) ?>"></a>
        <?php } ?>
        <form method="POST" action="<?= h($kembali) ?>" enctype="multipart/form-data">
            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <label class="bukti-label"><?= $ada ? "Salah foto? Unggah ulang bukti transfer" : "Unggah bukti transfer" ?>
                <input type="file" name="bukti" accept="image/jpeg,image/png,image/webp" required>
            </label>
            <small>Format JPG, PNG, atau WEBP, maksimal 3 MB.</small>
            <button type="submit" name="aksi" value="upload_bukti" class="btn-pesan kecil"><?= $ada ? "Ganti Bukti" : "Kirim Bukti" ?></button>
        </form>
    </div>
<?php }

// Gambar produk: foto unggahan, atau ilustrasi SVG bawaan
function gambar_produk($p) {
    $slug = strtolower(preg_replace('/[^a-z0-9]/i', '', $p['rasa']));
    if (!empty($p['foto'])) { echo '<img src="uploads/' . h($p['foto']) . '" alt="' . h($p['nama']) . '">'; return; }
    if (in_array($slug, ['palembang', 'warnawarni', 'rambak', 'ubi'])) {
        $pj = stripos($p['nama'], 'panjang') !== false ? ' panjang' : '';
        echo '<svg class="seni' . $pj . '" viewBox="0 0 100 100" aria-hidden="true"><use href="#k-' . $slug . '"/></svg>';
    } else {
        echo '<span>' . h(mb_substr($p['rasa'], 0, 1)) . '</span>';
    }
}
function slug_rasa($rasa) { return strtolower(preg_replace('/[^a-z0-9]/i', '', $rasa)); }


// ===== Rute per sales & catatan antar (kolom dibuat otomatis bila belum ada) =====
function pastikan_kolom_rute() {
    global $conn;
    $c = mysqli_query($conn, "SHOW COLUMNS FROM rute LIKE 'sales_id'");
    if ($c && mysqli_num_rows($c) == 0) mysqli_query($conn, "ALTER TABLE rute ADD sales_id INT NULL");
    $c = mysqli_query($conn, "SHOW COLUMNS FROM penjualan LIKE 'tgl_antar'");
    if ($c && mysqli_num_rows($c) == 0) mysqli_query($conn, "ALTER TABLE penjualan ADD tgl_antar DATETIME NULL");
}

// ===== Buku alamat pelanggan (tabel dibuat otomatis bila belum ada) =====
function alamat_user($uid) {
    global $conn;
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS alamat_pelanggan (
        id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, label VARCHAR(30) NOT NULL DEFAULT 'Rumah',
        nama VARCHAR(100) NOT NULL, hp VARCHAR(30) NOT NULL, alamat TEXT NOT NULL, kota VARCHAR(80) NOT NULL,
        utama TINYINT(1) NOT NULL DEFAULT 0, INDEX (user_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    return db("SELECT * FROM alamat_pelanggan WHERE user_id=? ORDER BY utama DESC, id DESC", "i", $uid);
}

// ===== Laporan harian: sales & produksi gudang -> masuk ke admin -> rekap bulanan =====
// Tabel dibuat otomatis bila belum ada (tidak perlu import SQL lagi).
function pastikan_tabel_laporan() {
    global $conn;
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS laporan_sales (
        id INT AUTO_INCREMENT PRIMARY KEY,
        tanggal DATE NOT NULL, sales_id INT NOT NULL,
        jml_transaksi INT NOT NULL DEFAULT 0, jml_outlet INT NOT NULL DEFAULT 0, unit_terjual INT NOT NULL DEFAULT 0,
        omzet INT NOT NULL DEFAULT 0, kas_diterima INT NOT NULL DEFAULT 0, piutang INT NOT NULL DEFAULT 0,
        catatan TEXT NULL, detail MEDIUMTEXT NULL,
        dibuat_pada DATETIME NOT NULL, diperbarui_pada DATETIME NULL, dibaca TINYINT NOT NULL DEFAULT 0,
        UNIQUE KEY uq_sales_hari (tanggal, sales_id), INDEX (sales_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS laporan_produksi (
        id INT AUTO_INCREMENT PRIMARY KEY,
        tanggal DATE NOT NULL, gudang_id INT NOT NULL,
        produksi INT NOT NULL DEFAULT 0, nilai_produksi INT NOT NULL DEFAULT 0, stok_keluar INT NOT NULL DEFAULT 0,
        terjual INT NOT NULL DEFAULT 0, stok_akhir INT NOT NULL DEFAULT 0,
        catatan TEXT NULL, detail MEDIUMTEXT NULL,
        dibuat_pada DATETIME NOT NULL, diperbarui_pada DATETIME NULL, dibaca TINYINT NOT NULL DEFAULT 0,
        UNIQUE KEY uq_produksi_hari (tanggal)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

// Tanggal laporan yang boleh dikirim: hari ini atau kemarin (supaya tidak bisa mengubah laporan lama)
function tanggal_lapor_valid($t) {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$t)) return false;
    return $t <= date("Y-m-d") && $t >= date("Y-m-d", strtotime("-1 day"));
}

// Hitung otomatis isi laporan harian seorang sales dari data transaksi
function data_laporan_sales($sid, $tanggal) {
    $r = baris("SELECT COUNT(*) n, COUNT(DISTINCT outlet_id) outlet, COALESCE(SUM(total),0) omzet,
                       COALESCE(SUM(GREATEST(total-terbayar,0)),0) piutang
                FROM penjualan WHERE sales_id=? AND tanggal=? AND status_kirim<>'batal'", "is", $sid, $tanggal);
    $kas = baris("SELECT COALESCE(SUM(b.jumlah),0) t FROM pembayaran b JOIN penjualan p ON p.id=b.penjualan_id
                  WHERE p.sales_id=? AND b.tanggal=? AND p.status_kirim<>'batal'", "is", $sid, $tanggal)['t'];
    $produk = []; $unit = 0;
    $q = db("SELECT pr.nama, SUM(i.jumlah) jml, SUM(i.jumlah*i.harga) nilai
             FROM penjualan_item i JOIN penjualan p ON p.id=i.penjualan_id JOIN produk pr ON pr.id=i.produk_id
             WHERE p.sales_id=? AND p.tanggal=? AND p.status_kirim<>'batal' GROUP BY pr.id ORDER BY jml DESC", "is", $sid, $tanggal);
    while ($x = mysqli_fetch_assoc($q)) {
        $produk[] = ['nama' => $x['nama'], 'jumlah' => (int)$x['jml'], 'nilai' => (int)$x['nilai']];
        $unit += (int)$x['jml'];
    }
    $kiriman = [];
    $q = db("SELECT p.kode, COALESCE(o.nama, p.tujuan_nama, '-') tujuan, p.total, p.terbayar, p.status_kirim
             FROM penjualan p LEFT JOIN outlet o ON o.id=p.outlet_id
             WHERE p.sales_id=? AND p.tanggal=? AND p.status_kirim<>'batal' ORDER BY p.id", "is", $sid, $tanggal);
    while ($x = mysqli_fetch_assoc($q))
        $kiriman[] = ['kode' => $x['kode'], 'tujuan' => $x['tujuan'], 'total' => (int)$x['total'], 'terbayar' => (int)$x['terbayar'], 'status' => $x['status_kirim']];
    return ['jml_transaksi' => (int)$r['n'], 'jml_outlet' => (int)$r['outlet'], 'unit_terjual' => $unit,
            'omzet' => (int)$r['omzet'], 'kas_diterima' => (int)$kas, 'piutang' => (int)$r['piutang'],
            'produk' => $produk, 'kiriman' => $kiriman];
}

// Hitung otomatis laporan produksi gudang untuk satu tanggal (stok masuk = hasil produksi/batch baru)
function data_laporan_produksi($tanggal) {
    $per = [];
    $q = db("SELECT id, nama FROM produk ORDER BY nama");
    while ($x = mysqli_fetch_assoc($q))
        $per[$x['id']] = ['nama' => $x['nama'], 'masuk' => 0, 'nilai' => 0, 'keluar' => 0, 'terjual' => 0, 'stok' => 0, 'kedaluwarsa' => 0];

    $q = db("SELECT produk_id, SUM(jumlah_masuk) jml, SUM(jumlah_masuk*harga_beli) nilai FROM stok_batch WHERE tgl_masuk=? GROUP BY produk_id", "s", $tanggal);
    while ($x = mysqli_fetch_assoc($q)) if (isset($per[$x['produk_id']])) { $per[$x['produk_id']]['masuk'] = (int)$x['jml']; $per[$x['produk_id']]['nilai'] = (int)$x['nilai']; }

    $q = db("SELECT produk_id, SUM(jumlah) jml FROM stok_keluar WHERE tanggal=? GROUP BY produk_id", "s", $tanggal);
    while ($x = mysqli_fetch_assoc($q)) if (isset($per[$x['produk_id']])) $per[$x['produk_id']]['keluar'] = (int)$x['jml'];

    $q = db("SELECT i.produk_id, SUM(i.jumlah) jml FROM penjualan_item i JOIN penjualan p ON p.id=i.penjualan_id
             WHERE p.tanggal=? AND p.status_kirim<>'batal' GROUP BY i.produk_id", "s", $tanggal);
    while ($x = mysqli_fetch_assoc($q)) if (isset($per[$x['produk_id']])) $per[$x['produk_id']]['terjual'] = (int)$x['jml'];

    $q = db("SELECT produk_id, SUM(IF(tgl_kadaluarsa>=CURDATE(), sisa, 0)) layak, SUM(IF(tgl_kadaluarsa<CURDATE(), sisa, 0)) lewat
             FROM stok_batch GROUP BY produk_id");
    while ($x = mysqli_fetch_assoc($q)) if (isset($per[$x['produk_id']])) { $per[$x['produk_id']]['stok'] = (int)$x['layak']; $per[$x['produk_id']]['kedaluwarsa'] = (int)$x['lewat']; }

    $alasan = [];
    $q = db("SELECT pr.nama, k.jumlah, k.alasan FROM stok_keluar k JOIN produk pr ON pr.id=k.produk_id WHERE k.tanggal=? ORDER BY k.id", "s", $tanggal);
    while ($x = mysqli_fetch_assoc($q)) $alasan[] = ['nama' => $x['nama'], 'jumlah' => (int)$x['jumlah'], 'alasan' => $x['alasan']];

    $rows = []; $t = ['produksi' => 0, 'nilai_produksi' => 0, 'stok_keluar' => 0, 'terjual' => 0, 'stok_akhir' => 0];
    foreach ($per as $p) {
        $t['produksi'] += $p['masuk']; $t['nilai_produksi'] += $p['nilai']; $t['stok_keluar'] += $p['keluar'];
        $t['terjual'] += $p['terjual']; $t['stok_akhir'] += $p['stok'];
        if ($p['masuk'] || $p['keluar'] || $p['terjual'] || $p['stok'] || $p['kedaluwarsa']) $rows[] = $p;
    }
    return $t + ['produk' => $rows, 'alasan' => $alasan];
}

function simpan_laporan_sales($uid, $tanggal, $catatan) {
    $d = data_laporan_sales($uid, $tanggal);
    $detail = json_encode(['produk' => $d['produk'], 'kiriman' => $d['kiriman']], JSON_UNESCAPED_UNICODE);
    db("INSERT INTO laporan_sales (tanggal, sales_id, jml_transaksi, jml_outlet, unit_terjual, omzet, kas_diterima, piutang, catatan, detail, dibuat_pada)
        VALUES (?,?,?,?,?,?,?,?,?,?,NOW())
        ON DUPLICATE KEY UPDATE jml_transaksi=VALUES(jml_transaksi), jml_outlet=VALUES(jml_outlet), unit_terjual=VALUES(unit_terjual),
            omzet=VALUES(omzet), kas_diterima=VALUES(kas_diterima), piutang=VALUES(piutang), catatan=VALUES(catatan),
            detail=VALUES(detail), diperbarui_pada=NOW(), dibaca=0",
       "siiiiiiiss", $tanggal, $uid, $d['jml_transaksi'], $d['jml_outlet'], $d['unit_terjual'], $d['omzet'], $d['kas_diterima'], $d['piutang'], $catatan, $detail);
}

function simpan_laporan_produksi($uid, $tanggal, $catatan) {
    $d = data_laporan_produksi($tanggal);
    $detail = json_encode(['produk' => $d['produk'], 'alasan' => $d['alasan']], JSON_UNESCAPED_UNICODE);
    db("INSERT INTO laporan_produksi (tanggal, gudang_id, produksi, nilai_produksi, stok_keluar, terjual, stok_akhir, catatan, detail, dibuat_pada)
        VALUES (?,?,?,?,?,?,?,?,?,NOW())
        ON DUPLICATE KEY UPDATE gudang_id=VALUES(gudang_id), produksi=VALUES(produksi), nilai_produksi=VALUES(nilai_produksi),
            stok_keluar=VALUES(stok_keluar), terjual=VALUES(terjual), stok_akhir=VALUES(stok_akhir), catatan=VALUES(catatan),
            detail=VALUES(detail), diperbarui_pada=NOW(), dibaca=0",
       "siiiiiiss", $tanggal, $uid, $d['produksi'], $d['nilai_produksi'], $d['stok_keluar'], $d['terjual'], $d['stok_akhir'], $catatan, $detail);
}

// ===== SINKRON OTOMATIS: laporan sales & gudang langsung terekap dan masuk ke admin =====
// Tanpa menunggu tombol "Kirim": setiap transaksi / stok yang tercatat otomatis masuk ke tabel laporan.
//  - Laporan hari ini & kemarin  : dibuat / diperbarui terus (kalau angkanya berubah, ditandai "Baru" lagi untuk admin)
//  - Laporan tanggal lebih lama  : hanya dibuat bila belum ada (tidak menimpa laporan yang sudah tersimpan)
//  - Catatan yang ditulis sales / gudang tidak pernah ditimpa
function sinkron_laporan($dari, $sampai) {
    static $sudah = [];
    $ok = fn($t) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$t);
    if (!$ok($dari) || !$ok($sampai) || $dari > $sampai) return;
    if (strtotime($sampai) - strtotime($dari) > 800 * 86400) $dari = date('Y-m-d', strtotime($sampai . ' -800 day'));
    if (isset($sudah["$dari|$sampai"])) return;
    $sudah["$dari|$sampai"] = true;
    $hari_ini = date('Y-m-d');
    if ($sampai > $hari_ini) $sampai = $hari_ini;
    if ($dari > $sampai) return;
    $batas = date('Y-m-d', strtotime('-1 day'));   // tanggal >= batas masih boleh diperbarui

    // --- Laporan SALES: satu baris per (tanggal, sales) yang punya transaksi atau pembayaran ---
    $pasang = [];
    $q = db("SELECT DISTINCT p.tanggal, p.sales_id FROM penjualan p JOIN users u ON u.id=p.sales_id AND u.role='sales'
             WHERE p.tanggal BETWEEN ? AND ? AND p.status_kirim<>'batal'", "ss", $dari, $sampai);
    while ($x = mysqli_fetch_assoc($q)) $pasang[$x['tanggal'] . '|' . $x['sales_id']] = [$x['tanggal'], (int)$x['sales_id']];
    $q = db("SELECT DISTINCT b.tanggal, p.sales_id FROM pembayaran b JOIN penjualan p ON p.id=b.penjualan_id
             JOIN users u ON u.id=p.sales_id AND u.role='sales'
             WHERE b.tanggal BETWEEN ? AND ? AND p.status_kirim<>'batal'", "ss", $dari, $sampai);
    while ($x = mysqli_fetch_assoc($q)) $pasang[$x['tanggal'] . '|' . $x['sales_id']] = [$x['tanggal'], (int)$x['sales_id']];
    $q = db("SELECT tanggal, sales_id FROM laporan_sales WHERE tanggal BETWEEN ? AND ? AND tanggal>=?", "sss", $dari, $sampai, $batas);
    while ($x = mysqli_fetch_assoc($q)) $pasang[$x['tanggal'] . '|' . $x['sales_id']] = [$x['tanggal'], (int)$x['sales_id']];

    foreach ($pasang as [$tgl, $sid]) {
        $ada = baris("SELECT jml_transaksi, jml_outlet, unit_terjual, omzet, kas_diterima, piutang, detail FROM laporan_sales WHERE tanggal=? AND sales_id=?", "si", $tgl, $sid);
        if ($ada && $tgl < $batas) continue;
        $d = data_laporan_sales($sid, $tgl);
        $detail = json_encode(['produk' => $d['produk'], 'kiriman' => $d['kiriman']], JSON_UNESCAPED_UNICODE);
        if (!$ada) {
            db("INSERT INTO laporan_sales (tanggal, sales_id, jml_transaksi, jml_outlet, unit_terjual, omzet, kas_diterima, piutang, catatan, detail, dibuat_pada, dibaca)
                VALUES (?,?,?,?,?,?,?,?,NULL,?,NOW(),0) ON DUPLICATE KEY UPDATE id=id",
               "siiiiiiis", $tgl, $sid, $d['jml_transaksi'], $d['jml_outlet'], $d['unit_terjual'], $d['omzet'], $d['kas_diterima'], $d['piutang'], $detail);
        } elseif ((int)$ada['jml_transaksi'] != $d['jml_transaksi'] || (int)$ada['jml_outlet'] != $d['jml_outlet'] || (int)$ada['unit_terjual'] != $d['unit_terjual']
               || (int)$ada['omzet'] != $d['omzet'] || (int)$ada['kas_diterima'] != $d['kas_diterima'] || (int)$ada['piutang'] != $d['piutang'] || $ada['detail'] !== $detail) {
            db("UPDATE laporan_sales SET jml_transaksi=?, jml_outlet=?, unit_terjual=?, omzet=?, kas_diterima=?, piutang=?, detail=?, diperbarui_pada=NOW(), dibaca=0
                WHERE tanggal=? AND sales_id=?",
               "iiiiiissi", $d['jml_transaksi'], $d['jml_outlet'], $d['unit_terjual'], $d['omzet'], $d['kas_diterima'], $d['piutang'], $detail, $tgl, $sid);
        }
    }

    // --- Laporan PRODUKSI gudang: satu baris per tanggal yang ada stok masuk / keluar / penjualan ---
    $tanggal = [];
    foreach (["SELECT DISTINCT tgl_masuk t FROM stok_batch WHERE tgl_masuk BETWEEN ? AND ?",
              "SELECT DISTINCT tanggal t FROM stok_keluar WHERE tanggal BETWEEN ? AND ?",
              "SELECT DISTINCT tanggal t FROM penjualan WHERE tanggal BETWEEN ? AND ? AND status_kirim<>'batal'"] as $sql) {
        $q = db($sql, "ss", $dari, $sampai);
        while ($x = mysqli_fetch_assoc($q)) if ($x['t']) $tanggal[$x['t']] = true;
    }
    $q = db("SELECT tanggal FROM laporan_produksi WHERE tanggal BETWEEN ? AND ? AND tanggal>=?", "sss", $dari, $sampai, $batas);
    while ($x = mysqli_fetch_assoc($q)) $tanggal[$x['tanggal']] = true;

    $gudang_default = (($_SESSION['role'] ?? '') == 'gudang') ? (int)$_SESSION['user_login'] : 0;
    if (!$gudang_default) $gudang_default = (int)(baris("SELECT id FROM users WHERE role='gudang' ORDER BY id LIMIT 1")['id'] ?? 0);

    foreach (array_keys($tanggal) as $tgl) {
        $ada = baris("SELECT produksi, nilai_produksi, stok_keluar, terjual, stok_akhir, detail FROM laporan_produksi WHERE tanggal=?", "s", $tgl);
        if ($ada && $tgl < $batas) continue;
        $d = data_laporan_produksi($tgl);
        $detail = json_encode(['produk' => $d['produk'], 'alasan' => $d['alasan']], JSON_UNESCAPED_UNICODE);
        if (!$ada) {
            db("INSERT INTO laporan_produksi (tanggal, gudang_id, produksi, nilai_produksi, stok_keluar, terjual, stok_akhir, catatan, detail, dibuat_pada, dibaca)
                VALUES (?,?,?,?,?,?,?,NULL,?,NOW(),0) ON DUPLICATE KEY UPDATE id=id",
               "siiiiiis", $tgl, $gudang_default, $d['produksi'], $d['nilai_produksi'], $d['stok_keluar'], $d['terjual'], $d['stok_akhir'], $detail);
        } elseif ((int)$ada['produksi'] != $d['produksi'] || (int)$ada['nilai_produksi'] != $d['nilai_produksi'] || (int)$ada['stok_keluar'] != $d['stok_keluar']
               || (int)$ada['terjual'] != $d['terjual'] || (int)$ada['stok_akhir'] != $d['stok_akhir'] || $ada['detail'] !== $detail) {
            db("UPDATE laporan_produksi SET produksi=?, nilai_produksi=?, stok_keluar=?, terjual=?, stok_akhir=?, detail=?, diperbarui_pada=NOW(), dibaca=0 WHERE tanggal=?",
               "iiiiiss", $d['produksi'], $d['nilai_produksi'], $d['stok_keluar'], $d['terjual'], $d['stok_akhir'], $detail, $tgl);
        }
    }
}

// Rekap bulanan = jumlah dari laporan harian yang sudah dikirim. $bulan format "YYYY-MM"
function rekap_bulanan($bulan) {
    $R = ['sales' => [], 'hari_sales' => [], 'produk_jual' => [], 'produksi' => [], 'hari_prod' => [], 'produk_prod' => [],
          'tot_sales' => ['hari' => 0, 'transaksi' => 0, 'outlet' => 0, 'unit' => 0, 'omzet' => 0, 'kas' => 0, 'piutang' => 0],
          'tot_prod' => ['hari' => 0, 'produksi' => 0, 'nilai' => 0, 'keluar' => 0, 'terjual' => 0, 'stok_akhir' => 0]];

    // Per sales (semua sales ditampilkan, termasuk yang belum mengirim laporan)
    $q = db("SELECT u.id, u.nama, COUNT(l.id) hari, COALESCE(SUM(l.jml_transaksi),0) transaksi, COALESCE(SUM(l.jml_outlet),0) outlet,
                    COALESCE(SUM(l.unit_terjual),0) unit, COALESCE(SUM(l.omzet),0) omzet, COALESCE(SUM(l.kas_diterima),0) kas, COALESCE(SUM(l.piutang),0) piutang
             FROM users u LEFT JOIN laporan_sales l ON l.sales_id=u.id AND DATE_FORMAT(l.tanggal,'%Y-%m')=?
             WHERE u.role='sales' GROUP BY u.id ORDER BY omzet DESC, u.nama", "s", $bulan);
    while ($x = mysqli_fetch_assoc($q)) {
        $R['sales'][] = $x;
        foreach (['transaksi', 'outlet', 'unit', 'omzet', 'kas', 'piutang'] as $k) $R['tot_sales'][$k] += (int)$x[$k];
    }
    // Per hari (gabungan semua sales) + rincian per produk dari detail harian
    $q = db("SELECT tanggal, COUNT(*) laporan, SUM(jml_transaksi) transaksi, SUM(unit_terjual) unit, SUM(omzet) omzet, SUM(kas_diterima) kas
             FROM laporan_sales WHERE DATE_FORMAT(tanggal,'%Y-%m')=? GROUP BY tanggal ORDER BY tanggal", "s", $bulan);
    while ($x = mysqli_fetch_assoc($q)) $R['hari_sales'][] = $x;
    $R['tot_sales']['hari'] = count($R['hari_sales']);
    $q = db("SELECT detail FROM laporan_sales WHERE DATE_FORMAT(tanggal,'%Y-%m')=?", "s", $bulan);
    while ($x = mysqli_fetch_assoc($q)) {
        $d = json_decode((string)$x['detail'], true);
        foreach (($d['produk'] ?? []) as $p) {
            $R['produk_jual'][$p['nama']]['jumlah'] = ($R['produk_jual'][$p['nama']]['jumlah'] ?? 0) + $p['jumlah'];
            $R['produk_jual'][$p['nama']]['nilai']  = ($R['produk_jual'][$p['nama']]['nilai'] ?? 0) + $p['nilai'];
        }
    }
    uasort($R['produk_jual'], fn($a, $b) => $b['jumlah'] <=> $a['jumlah']);

    // Produksi gudang per hari
    $q = db("SELECT tanggal, produksi, nilai_produksi, stok_keluar, terjual, stok_akhir, detail FROM laporan_produksi
             WHERE DATE_FORMAT(tanggal,'%Y-%m')=? ORDER BY tanggal", "s", $bulan);
    while ($x = mysqli_fetch_assoc($q)) {
        $d = json_decode((string)$x['detail'], true);
        unset($x['detail']);
        $R['hari_prod'][] = $x;
        $R['tot_prod']['produksi'] += (int)$x['produksi']; $R['tot_prod']['nilai'] += (int)$x['nilai_produksi'];
        $R['tot_prod']['keluar'] += (int)$x['stok_keluar']; $R['tot_prod']['terjual'] += (int)$x['terjual'];
        $R['tot_prod']['stok_akhir'] = (int)$x['stok_akhir'];   // stok akhir = angka laporan terakhir bulan itu
        foreach (($d['produk'] ?? []) as $p) {
            $n = $p['nama'];
            $R['produk_prod'][$n]['masuk']   = ($R['produk_prod'][$n]['masuk'] ?? 0) + $p['masuk'];
            $R['produk_prod'][$n]['nilai']   = ($R['produk_prod'][$n]['nilai'] ?? 0) + $p['nilai'];
            $R['produk_prod'][$n]['keluar']  = ($R['produk_prod'][$n]['keluar'] ?? 0) + $p['keluar'];
            $R['produk_prod'][$n]['terjual'] = ($R['produk_prod'][$n]['terjual'] ?? 0) + $p['terjual'];
            $R['produk_prod'][$n]['stok']    = $p['stok'];   // laporan terakhir menimpa
        }
    }
    $R['tot_prod']['hari'] = count($R['hari_prod']);
    ksort($R['produk_prod']);
    return $R;
}

function nama_bulan_id($ym) {   // "2026-12" -> "Desember 2026"
    $n = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    return $n[(int)substr($ym, 5, 2)] . ' ' . substr($ym, 0, 4);
}

// ===== Pembaruan struktur database otomatis (aman dijalankan berulang) =====
// Menambahkan kolom/index yang dibutuhkan versi ini ke database lama, tanpa perlu import ulang SQL.
const VERSI_SKEMA = 3;
function ada_kolom($tabel, $kolom) {
    global $conn;
    $c = mysqli_query($conn, "SHOW COLUMNS FROM `$tabel` LIKE '" . mysqli_real_escape_string($conn, $kolom) . "'");
    return $c && mysqli_num_rows($c) > 0;
}
function ada_index($tabel, $nama) {
    global $conn;
    $c = mysqli_query($conn, "SHOW INDEX FROM `$tabel` WHERE Key_name='" . mysqli_real_escape_string($conn, $nama) . "'");
    return $c && mysqli_num_rows($c) > 0;
}
function pastikan_skema() {
    global $conn;
    if (($_SESSION['versi_skema'] ?? 0) >= VERSI_SKEMA) return;
    try {
        pastikan_kolom_bukti();
        pastikan_kolom_rute();
        pastikan_tabel_laporan();
        if (!ada_kolom('users', 'gagal_login'))
            mysqli_query($conn, "ALTER TABLE users ADD gagal_login INT NOT NULL DEFAULT 0, ADD kunci_sampai DATETIME NULL");
        $index = [
            ['penjualan', 'uq_kode',       "ADD UNIQUE KEY uq_kode (kode)"],
            ['penjualan', 'idx_tanggal',   "ADD KEY idx_tanggal (tanggal)"],
            ['penjualan', 'idx_sales_tgl', "ADD KEY idx_sales_tgl (sales_id, tanggal)"],
            ['penjualan', 'idx_pelanggan', "ADD KEY idx_pelanggan (pelanggan_id)"],
            ['penjualan', 'idx_outlet',    "ADD KEY idx_outlet (outlet_id)"],
            ['penjualan', 'idx_status',    "ADD KEY idx_status (status_kirim, jenis)"],
            ['stok_batch', 'idx_fifo',     "ADD KEY idx_fifo (produk_id, tgl_kadaluarsa)"],
            ['stok_batch', 'idx_masuk',    "ADD KEY idx_masuk (tgl_masuk)"],
            ['stok_keluar', 'idx_tanggal', "ADD KEY idx_tanggal (tanggal)"],
            ['pembayaran', 'idx_tanggal',  "ADD KEY idx_tanggal (tanggal)"],
        ];
        foreach ($index as [$t, $n, $sql]) {
            if (ada_index($t, $n)) continue;
            try { mysqli_query($conn, "ALTER TABLE `$t` $sql"); } catch (Throwable $e) { /* mis. kode kembar di data lama */ }
        }
        $_SESSION['versi_skema'] = VERSI_SKEMA;
    } catch (Throwable $e) { /* lanjutkan; dicoba lagi di permintaan berikutnya */ }
}
pastikan_skema();
batal_otomatis();
?>