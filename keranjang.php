<?php
include 'fungsi.php';
include 'layout_toko.php';
cek_login(['pelanggan']);

// Halaman tujuan setelah aksi (hanya nama file lokal yang diizinkan)
function tujuan_kembali() {
    $k = $_POST['kembali'] ?? '';
    return preg_match('/^[a-z_]+\.php(\?[a-z0-9=&_%+.\-]*)?(#[a-z]+)?$/i', $k) ? $k : 'keranjang.php';
}
function ambil_produk_aktif($pid) {
    return baris("SELECT id, nama, harga FROM produk WHERE id=? AND aktif=1", "i", $pid);
}

// ===== Tambah ke keranjang =====
if (isset($_POST['tambah'])) {
    $pid = (int)$_POST['pid']; $qty = max(1, (int)($_POST['qty'] ?? 1));
    $p = ambil_produk_aktif($pid); $stok = $p ? stok_produk($pid) : 0;
    if (!$p || $stok < 1) {
        $_SESSION['flash'] = ['gagal', "Produk tidak tersedia."];
    } else {
        $k = keranjang();
        $baru = ($k[$pid] ?? 0) + $qty;
        $k[$pid] = min($baru, $stok);
        simpan_keranjang($k);
        $_SESSION['flash'] = ['ok', $baru > $stok
            ? "{$p['nama']} dimasukkan ke keranjang (jumlah dibatasi sesuai stok: $stok)."
            : "{$p['nama']} ditambahkan ke keranjang."];
    }
    header("Location: " . tujuan_kembali()); exit;
}

// ===== Ubah jumlah (dipanggil lewat fetch dari halaman keranjang) =====
if (isset($_POST['ubah'])) {
    header('Content-Type: application/json');
    $pid = (int)$_POST['pid']; $qty = (int)$_POST['qty'];
    $k = keranjang();
    if (!isset($k[$pid])) { echo json_encode(['ok' => false]); exit; }
    $stok = stok_produk($pid);
    $k[$pid] = max(1, min($qty, max($stok, 1)));
    simpan_keranjang($k);
    echo json_encode(['ok' => true, 'qty' => $k[$pid], 'stok' => $stok]); exit;
}

// ===== Hapus dari keranjang (satu item, atau semua yang dicentang) =====
if (isset($_POST['hapus_satu']) || isset($_POST['hapus'])) {
    $k = keranjang();
    $daftar = isset($_POST['hapus_satu']) ? [$_POST['hapus_satu']] : (array)($_POST['pilih'] ?? []);
    foreach ($daftar as $pid) unset($k[(int)$pid]);
    simpan_keranjang($k);
    $_SESSION['flash'] = ['ok', "Produk dihapus dari keranjang."];
    header("Location: keranjang.php"); exit;
}

// ===== Beli sekarang (langsung checkout 1 produk) =====
if (isset($_POST['langsung'])) {
    $pid = (int)$_POST['pid']; $qty = max(1, (int)($_POST['qty'] ?? 1));
    $p = ambil_produk_aktif($pid); $stok = $p ? stok_produk($pid) : 0;
    if (!$p || $stok < 1) {
        $_SESSION['flash'] = ['gagal', "Produk tidak tersedia."];
        header("Location: " . tujuan_kembali()); exit;
    }
    $_SESSION['co_items'] = [$pid => min($qty, $stok)];
    $_SESSION['co_dari'] = 'langsung';
    header("Location: checkout.php"); exit;
}

// ===== Checkout produk yang dicentang =====
if (isset($_POST['checkout'])) {
    $k = keranjang(); $pilih = [];
    foreach ((array)($_POST['pilih'] ?? []) as $pid) {
        $pid = (int)$pid;
        if (isset($k[$pid])) $pilih[$pid] = $k[$pid];
    }
    if (!$pilih) {
        $_SESSION['flash'] = ['gagal', "Centang minimal satu produk untuk di-checkout."];
        header("Location: keranjang.php"); exit;
    }
    $_SESSION['co_items'] = $pilih;
    $_SESSION['co_dari'] = 'keranjang';
    header("Location: checkout.php"); exit;
}

// ===== Tampilan keranjang =====
$baris_k = [];
foreach (keranjang() as $pid => $qty) {
    $p = baris("SELECT * FROM produk WHERE id=? AND aktif=1", "i", $pid);
    if (!$p) { $k = keranjang(); unset($k[$pid]); simpan_keranjang($k); continue; }   // produk sudah dinonaktifkan
    $p['stok'] = stok_produk($pid);
    $p['qty'] = min($qty, max($p['stok'], 1));
    $baris_k[] = $p;
}

toko_atas("Keranjang", "hal-akun");
?>
<section class="hero kecil">
    <h1>Keranjang Belanja</h1>
    <p>Centang kerupuk yang ingin kamu checkout sekarang.</p>
</section>
<?php langkah_pesan(1); ?>

<?php if (!$baris_k) { ?>
    <div class="kosong-besar">
        <svg viewBox="0 0 24 24" width="64" height="64" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M2 3h3l2.6 12.2a1 1 0 0 0 1 .8h8.9a1 1 0 0 0 1-.8L20 7H6"/></svg>
        <h2>Keranjangmu masih kosong</h2>
        <p>Yuk pilih kerupuk favoritmu dulu.</p>
        <a class="btn-pesan inline" href="index.php#etalase">Belanja Sekarang</a>
    </div>
<?php } else { ?>
<form method="POST" id="form-keranjang" class="keranjang">
    <div class="kr-daftar">
        <div class="kr-tabel">
            <div class="kr-kolom">
                <label class="cek-kr kr-semua"><input type="checkbox" id="pilih-semua"> <span>Pilih semua (<?= count($baris_k) ?> produk)</span></label>
                <button type="submit" name="hapus" value="1" class="btn-teks-merah" id="btn-hapus" disabled
                        onclick="return confirm('Hapus produk yang dicentang dari keranjang?')">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14"/></svg>
                    Hapus yang dicentang
                </button>
            </div>

            <?php foreach ($baris_k as $p) {
                $habis = $p['stok'] < 1; ?>
            <div class="kr-item rasa-<?= h(slug_rasa($p['rasa'])) ?><?= $habis ? ' habis' : '' ?>" data-pid="<?= $p['id'] ?>" data-harga="<?= $p['harga'] ?>" data-stok="<?= $p['stok'] ?>">
                <label class="cek-kr c-cek"><input type="checkbox" class="pilih" name="pilih[]" value="<?= $p['id'] ?>" <?= $habis ? 'disabled' : '' ?> aria-label="Pilih <?= h($p['nama']) ?>"></label>
                <a class="kr-foto foto c-foto" href="produk.php?id=<?= $p['id'] ?>"><?php gambar_produk($p); ?></a>
                <div class="kr-info c-info">
                    <a class="kr-nama" href="produk.php?id=<?= $p['id'] ?>"><?= h($p['nama']) ?></a>
                    <div class="kr-tag">
                        <span class="rasa"><?= h($p['rasa']) ?></span>
                        <?php if ($habis) { ?>
                            <span class="stok habis">Stok habis</span>
                        <?php } elseif ($p['stok'] <= 20) { ?>
                            <span class="stok tipis">Sisa <?= $p['stok'] ?></span>
                        <?php } ?>
                    </div>
                    <div class="kr-harga"><?= rupiah($p['harga']) ?> <small>/ <?= h($p['satuan']) ?></small></div>
                    <span class="batas-stok" hidden>Maksimal sesuai stok</span>
                </div>
                <div class="stepper kr-qty c-qty">
                    <button type="button" class="qty-btn" data-d="-1" aria-label="Kurangi" <?= $habis ? 'disabled' : '' ?>>&minus;</button>
                    <input type="number" class="inp-qty" min="1" max="<?= max($p['stok'], 1) ?>" value="<?= $p['qty'] ?>" aria-label="Jumlah <?= h($p['nama']) ?>" <?= $habis ? 'disabled' : '' ?>>
                    <button type="button" class="qty-btn" data-d="1" aria-label="Tambah" <?= $habis ? 'disabled' : '' ?>>+</button>
                </div>
                <div class="kr-sub c-sub"><small>Subtotal</small><b class="sub"><?= rupiah($p['harga'] * $p['qty']) ?></b></div>
                <button type="submit" name="hapus_satu" value="<?= $p['id'] ?>" class="kr-hapus c-hapus" aria-label="Hapus <?= h($p['nama']) ?>">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14"/></svg>
                </button>
            </div>
            <?php } ?>

            <div class="kr-kaki"><a class="lanjut-belanja" href="index.php#etalase">+ Tambah produk lain</a></div>
        </div>
    </div>

    <aside class="kr-ringkas" aria-label="Ringkasan belanja">
        <h2>Ringkasan Belanja</h2>
        <div class="rr-baris"><span>Produk dipilih</span><b><span id="n-pilih">0</span> jenis</b></div>
        <div class="rr-baris rr-ongkir"><span>Ongkir</span><b>Dipilih di checkout</b></div>
        <div class="rr-baris total"><span>Total</span><strong id="total-pilih">Rp 0</strong></div>
        <button type="submit" name="checkout" value="1" class="btn-pesan" id="btn-co" disabled>Checkout</button>
    </aside>
</form>

<script>
function rp(n) { return "Rp " + n.toLocaleString("id-ID"); }
var form = document.getElementById("form-keranjang");
var items = form.querySelectorAll(".kr-item");
var semua = document.getElementById("pilih-semua");

function hitung() {
    var n = 0, tot = 0, dipilih = 0, bisa = 0;
    items.forEach(function (it) {
        var cb = it.querySelector(".pilih");
        var qty = parseInt(it.querySelector(".inp-qty").value) || 0;
        var harga = parseInt(it.dataset.harga);
        it.querySelector(".sub").textContent = rp(qty * harga);
        if (!cb.disabled) bisa++;
        if (cb.checked) { n++; tot += qty * harga; }
    });
    document.getElementById("n-pilih").textContent = n;
    document.getElementById("total-pilih").textContent = rp(tot);
    document.getElementById("btn-co").disabled = n === 0;
    document.getElementById("btn-hapus").disabled = n === 0;
    semua.checked = bisa > 0 && n === bisa;
}
semua.addEventListener("change", function () {
    items.forEach(function (it) { var cb = it.querySelector(".pilih"); if (!cb.disabled) cb.checked = semua.checked; });
    hitung();
});
items.forEach(function (it) {
    var inp = it.querySelector(".inp-qty");
    var stok = parseInt(it.dataset.stok);
    function kirim() {
        var q = Math.max(1, Math.min(parseInt(inp.value) || 1, Math.max(stok, 1)));
        var diminta = parseInt(inp.value) || 1;
        inp.value = q; hitung();
        it.querySelector(".batas-stok").hidden = !(diminta > q && q === stok);
        it.querySelector("[data-d='1']").disabled = (q >= stok);
        var fd = new FormData();
        fd.append("ubah", "1"); fd.append("pid", it.dataset.pid); fd.append("qty", q);
        var tk = document.querySelector("meta[name=csrf-token]"); if (tk) fd.append("_csrf", tk.content);
        fetch("keranjang.php", { method: "POST", body: fd, credentials: "same-origin" })
            .then(function (r) { return r.json(); })
            .then(function (d) { if (!d.ok) location.reload(); })
            .catch(function () { /* jumlah tetap tersimpan lagi saat checkout */ });
    }
    it.querySelector(".pilih").addEventListener("change", hitung);
    it.querySelectorAll(".qty-btn").forEach(function (b) {
        b.addEventListener("click", function () { inp.value = (parseInt(inp.value) || 1) + parseInt(b.dataset.d); kirim(); });
    });
    inp.addEventListener("change", kirim);
    inp.addEventListener("keydown", function (e) { if (e.key === "Enter") { e.preventDefault(); kirim(); } });
    if (stok > 0 && (parseInt(inp.value) || 1) >= stok) it.querySelector("[data-d='1']").disabled = true;
});
hitung();
</script>
<?php } ?>
<?php toko_bawah(); ?>