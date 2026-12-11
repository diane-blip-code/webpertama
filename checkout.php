<?php
include 'fungsi.php';
include 'layout_toko.php';
cek_login(['pelanggan']);

$dipilih = $_SESSION['co_items'] ?? [];
if (!$dipilih) { header("Location: keranjang.php"); exit; }
$dari = $_SESSION['co_dari'] ?? 'keranjang';

// Susun daftar barang yang akan dibeli (stok dicek ulang)
$rows = []; $subtotal = 0; $masalah = [];
foreach ($dipilih as $pid => $qty) {
    $p = baris("SELECT * FROM produk WHERE id=? AND aktif=1", "i", $pid);
    if (!$p) continue;
    $stok = stok_produk($pid);
    if ($stok < 1) { $masalah[] = "{$p['nama']} sudah habis."; continue; }
    if ($qty > $stok) { $masalah[] = "Jumlah {$p['nama']} disesuaikan menjadi $stok sesuai stok."; $qty = $stok; }
    $p['qty'] = (int)$qty;
    $rows[] = $p;
    $subtotal += $p['harga'] * $qty;
}
if (!$rows) {
    unset($_SESSION['co_items'], $_SESSION['co_dari']);
    $_SESSION['flash'] = ['gagal', "Produk yang dipilih sudah tidak tersedia."];
    header("Location: keranjang.php"); exit;
}

// Alamat diambil dari buku alamat; kalau belum ada, minta pelanggan menambah dulu
$daftar_alamat = [];
$qa = alamat_user($_SESSION['user_login']);
while ($a = mysqli_fetch_assoc($qa)) $daftar_alamat[] = $a;
if (!$daftar_alamat) {
    $_SESSION['flash'] = ['ok', "Tambahkan alamat pengiriman dulu, cukup sekali saja."];
    header("Location: alamat_saya.php?kembali=checkout"); exit;
}

// ===== Buat pesanan =====
if (isset($_POST['buat_pesanan'])) {
    $eks = $_POST['ekspedisi'] ?? '';
    $al = baris("SELECT * FROM alamat_pelanggan WHERE id=? AND user_id=?", "ii", (int)($_POST['alamat_id'] ?? 0), $_SESSION['user_login']);
    if (!$al) {
        $error = "Pilih alamat pengiriman.";
    } elseif (!isset($EKSPEDISI[$eks])) {
        $error = "Pilih jasa pengiriman terlebih dahulu.";
    } elseif (($dalam = alamat_dalam_kota($al['kota'])) !== null && (bool)$EKSPEDISI[$eks][1] === $dalam) {
        $error = $dalam ? "Alamat ini berada di dalam kota, silakan pilih Kurir Toko."
                        : "Alamat ini di luar kota, silakan pilih JNE, J&T, atau Cargo.";
    } else {
        [$ongkir, $luar] = $EKSPEDISI[$eks];
        $items = [];
        foreach ($rows as $r) $items[$r['id']] = $r['qty'];
        $hasil = buat_penjualan([
            'jenis'         => 'etalase',
            'pelanggan_id'  => $_SESSION['user_login'],
            'tujuan_nama'   => $al['nama'],
            'tujuan_hp'     => $al['hp'],
            'tujuan_alamat' => $al['alamat'],
            'tujuan_kota'   => $al['kota'],
            'ekspedisi'     => $eks,
            'luar_kota'     => $luar,
            'ongkir'        => $ongkir,
            'jatuh_tempo'   => date("Y-m-d", strtotime("+2 days")),
        ], $items);

        if (is_int($hasil)) {
            if ($dari == 'keranjang') {            // buang hanya yang sudah dipesan
                $k = keranjang();
                foreach ($items as $pid => $q) unset($k[$pid]);
                simpan_keranjang($k);
            }
            unset($_SESSION['co_items'], $_SESSION['co_dari']);
            header("Location: pesanan_berhasil.php?id=" . $hasil); exit;
        }
        $error = $hasil;
    }
}

$f_eks = $_POST['ekspedisi'] ?? '';
$jml_barang = 0; foreach ($rows as $r) $jml_barang += $r['qty'];
$f_alamat_id = (int)($_POST['alamat_id'] ?? $daftar_alamat[0]['id']);

toko_atas("Checkout");
?>
<section class="hero kecil hero-co">
    <span class="lencana">Hampir selesai</span>
    <h1>Checkout</h1>
    <p>Periksa pesanan, pilih alamat, lalu pilih pengiriman.</p>
</section>
<?php langkah_pesan(2); ?>
<ul class="ciri-co" aria-label="Keunggulan belanja">
    <li><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2l8 3v6c0 5-3.4 9.4-8 11-4.6-1.6-8-6-8-11V5l8-3z"/><path d="M8 12l3 3 5-6"/></svg>Stok langsung diamankan</li>
    <li><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18M7 15h3"/></svg>Bayar maksimal 2 hari</li>
    <li><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7h11v9H3zM14 10h4l3 3v3h-7z"/><circle cx="7" cy="18" r="1.6"/><circle cx="17" cy="18" r="1.6"/></svg>Dalam &amp; luar kota</li>
</ul>

<?php foreach ($masalah as $m) echo "<div class='notif'>" . h($m) . "</div>"; ?>
<?php if (isset($error)) echo "<div class='notif'>" . h($error) . "</div>"; ?>

<form method="POST" class="checkout" id="form-co">
    <input type="hidden" name="buat_pesanan" value="1">
    <div class="co-kiri">

        <section class="co-kotak">
            <h2><span class="no">1</span> Alamat Pengiriman</h2>
            <div class="pilihan">
            <?php foreach ($daftar_alamat as $a) { $dk = alamat_dalam_kota($a['kota']); ?>
                <label class="opsi opsi-alamat">
                    <input type="radio" name="alamat_id" value="<?= $a['id'] ?>" data-dalam="<?= $dk === null ? '' : (int)$dk ?>" <?= $f_alamat_id == $a['id'] ? 'checked' : '' ?> required>
                    <span class="opsi-isi">
                        <span class="al-atas"><b><?= h($a['nama']) ?></b><span class="al-hp"><?= h($a['hp']) ?></span></span>
                        <span class="al-badge">
                            <span class="label-alamat"><?= h($a['label']) ?></span><?= $a['utama'] ? '<span class="label-alamat utama">Utama</span>' : '' ?><?= $dk === null ? '' : ($dk ? '<span class="label-alamat dalam">Dalam kota</span>' : '<span class="label-alamat luar">Luar kota</span>') ?>
                        </span>
                        <small><?= h($a['alamat']) ?>, <?= h($a['kota']) ?></small>
                    </span>
                </label>
            <?php } ?>
            </div>
            <p class="ubah-link"><a href="alamat_saya.php?kembali=checkout">Tambah / ubah alamat</a></p>
        </section>

        <section class="co-kotak">
            <h2><span class="no">2</span> Produk Dipesan</h2>
            <?php foreach ($rows as $r) { ?>
            <div class="co-produk rasa-<?= h(slug_rasa($r['rasa'])) ?>">
                <div class="foto kecil-foto"><?php gambar_produk($r); ?></div>
                <div class="co-nama"><b><?= h($r['nama']) ?></b><small><?= h($r['rasa']) ?> &middot; <?= rupiah($r['harga']) ?> / <?= h($r['satuan']) ?></small></div>
                <div class="co-qty">x<?= $r['qty'] ?></div>
                <div class="co-sub"><?= rupiah($r['harga'] * $r['qty']) ?></div>
            </div>
            <?php } ?>
            <p class="ubah-link"><a href="<?= $dari == 'keranjang' ? 'keranjang.php' : 'produk.php?id=' . $rows[0]['id'] ?>">Ubah jumlah pesanan</a></p>
        </section>

        <section class="co-kotak">
            <h2><span class="no">3</span> Opsi Pengiriman</h2>
            <div class="pilihan">
            <?php foreach ($EKSPEDISI as $nm => $ev) { ?>
                <label class="opsi opsi-kirim">
                    <span class="ikon-kirim<?= $ev[1] ? ' luar' : '' ?>" aria-hidden="true"><?php if ($ev[1]) { ?><svg viewBox="0 0 24 24"><path d="M3 7h11v9H3zM14 10h4l3 3v3h-7z"/><circle cx="7" cy="18" r="1.6"/><circle cx="17" cy="18" r="1.6"/></svg><?php } else { ?><svg viewBox="0 0 24 24"><path d="M4 10l1.5-5h13L20 10M4 10v9h16v-9M4 10h16M9 19v-5h6v5"/></svg><?php } ?></span>
                    <input type="radio" name="ekspedisi" value="<?= h($nm) ?>" data-ongkir="<?= $ev[0] ?>" data-luar="<?= $ev[1] ?>" <?= $f_eks === $nm ? 'checked' : '' ?> required>
                    <span class="opsi-isi"><b><?= h($nm) ?></b><small class="ket-kirim" data-asli="<?= $ev[1] ? "Pengiriman ke luar kota" : "Diantar langsung oleh toko" ?>"><?= $ev[1] ? "Pengiriman ke luar kota" : "Diantar langsung oleh toko" ?></small></span>
                    <span class="opsi-harga"><?= rupiah($ev[0]) ?></span>
                </label>
            <?php } ?>
            </div>
            <?php if (KOTA_TOKO !== "") { ?><p class="catatan" id="info-kirim">Pilihan pengiriman menyesuaikan kota alamat yang kamu pilih.</p><?php } ?>
        </section>

        <section class="co-kotak">
            <h2><span class="no">4</span> Metode Pembayaran</h2>
            <div class="pilihan">
                <div class="kartu-bank">
                    <div class="kb-baris"><span class="kb-chip"></span><b class="kb-nama">Transfer Bank <?= h(BANK_NAMA) ?></b></div>
                    <div class="kb-nomor"><?= h(BANK_REK) ?></div>
                    <div class="kb-baris"><small>a.n. <?= h(BANK_ATAS) ?></small><small>Bayar sebelum <?= tgl(date("Y-m-d", strtotime("+2 days"))) ?></small></div>
                </div>
            </div>
            <p class="catatan">Bayar maksimal <b>2 hari</b> setelah pesanan dibuat (sebelum <?= tgl(date("Y-m-d", strtotime("+2 days"))) ?>). Setelah transfer, unggah foto bukti transfer di halaman pesanan.</p>
        </section>

    <aside class="co-kanan">
        <div class="co-ringkas">
            <h2>Rincian Pembayaran</h2>
            <div><span>Subtotal (<?= $jml_barang ?> barang)</span><b id="r-sub"><?= rupiah($subtotal) ?></b></div>
            <div><span>Ongkos kirim</span><b id="r-ong">&ndash;</b></div>
            <div class="total"><span>Total pembayaran</span><b id="r-tot"><?= rupiah($subtotal) ?></b></div>
            <button type="submit" class="btn-pesan btn-buat">Buat Pesanan</button>
            <p class="kecil-info">Dengan menekan tombol ini, stok langsung kami amankan untukmu. Bayar maksimal 2 hari setelahnya.</p>
        </div>
    </aside>
    </div>


    <div class="bar-bawah bar-co" aria-label="Ringkasan total">
        <div class="bar-isi">
            <div class="bar-total"><span>Total pembayaran</span><strong id="r-tot2"><?= rupiah($subtotal) ?></strong></div>
            <button type="submit" class="btn-pesan btn-buat">Buat Pesanan</button>
        </div>
    </div>
</form>

<script>
function rp(n) { return "Rp " + n.toLocaleString("id-ID"); }
var sub = <?= (int)$subtotal ?>;
var form = document.getElementById("form-co");
var radEks = Array.prototype.slice.call(document.querySelectorAll("input[name=ekspedisi]"));

// Jasa pengiriman yang cocok dengan kota alamat terpilih
function sesuaikanKurir() {
    var al = document.querySelector("input[name=alamat_id]:checked");
    var dalam = al ? al.dataset.dalam : "";          // "1" dalam kota, "0" luar kota, "" belum diatur
    var bisa = [];
    radEks.forEach(function (r) {
        var luar = r.dataset.luar === "1";
        var cocok = dalam === "" || (luar === (dalam === "0"));
        r.disabled = !cocok;
        var opsi = r.closest(".opsi"), ket = opsi.querySelector(".ket-kirim");
        opsi.classList.toggle("nonaktif", !cocok);
        ket.textContent = cocok ? ket.dataset.asli : (luar ? "Hanya untuk alamat luar kota" : "Hanya untuk alamat dalam kota");
        if (!cocok && r.checked) r.checked = false;
        if (cocok) bisa.push(r);
    });
    if (bisa.length === 1 && !radEks.some(function (r) { return r.checked; })) bisa[0].checked = true;
}

function hitung() {
    var r = document.querySelector("input[name=ekspedisi]:checked");
    var ong = r ? parseInt(r.dataset.ongkir) || 0 : 0;
    document.getElementById("r-ong").textContent = r ? rp(ong) : "\u2013";
    document.getElementById("r-tot").textContent = rp(sub + ong);
    document.getElementById("r-tot2").textContent = rp(sub + ong);
    document.querySelectorAll(".opsi").forEach(function (o) { o.classList.toggle("dipilih", o.querySelector("input").checked); });
}
document.querySelectorAll("input[name=alamat_id]").forEach(function (r) { r.addEventListener("change", function () { sesuaikanKurir(); hitung(); }); });
radEks.forEach(function (r) { r.addEventListener("change", hitung); });
sesuaikanKurir(); hitung();

// Cegah klik ganda: tombol dikunci setelah pesanan dikirim
var terkirim = false;
form.addEventListener("submit", function (e) {
    if (terkirim) { e.preventDefault(); return; }
    terkirim = true;
    document.querySelectorAll(".btn-buat").forEach(function (b) { b.disabled = true; b.textContent = "Memproses pesanan\u2026"; });
});
window.addEventListener("pageshow", function (e) {      // tombol Kembali di browser
    if (e.persisted) { terkirim = false; document.querySelectorAll(".btn-buat").forEach(function (b) { b.disabled = false; b.textContent = "Buat Pesanan"; }); }
});
</script>
<?php toko_bawah(); ?>