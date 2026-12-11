<?php
include 'fungsi.php';
include 'layout_toko.php';
pulihkan_login();

$id = (int)($_GET['id'] ?? 0);
$p = baris("SELECT p.*, COALESCE((SELECT SUM(i.jumlah) FROM penjualan_item i JOIN penjualan j ON j.id=i.penjualan_id
                                   WHERE i.produk_id=p.id AND j.status_kirim<>'batal'),0) AS terjual
            FROM produk p WHERE p.id=? AND p.aktif=1", "i", $id);
if (!$p) { header("Location: index.php"); exit; }

$stok = stok_produk($id);
$slug = slug_rasa($p['rasa']);
$pelanggan = sudah_login() && !pekerja();

toko_atas($p['nama']);
?>
<nav class="remah" aria-label="Navigasi"><a href="index.php">Beranda</a> &rsaquo; <a href="index.php#etalase">Menu</a> &rsaquo; <span><?= h($p['nama']) ?></span></nav>

<section class="detail rasa-<?= h($slug) ?>">
    <div class="foto detail-foto"><?php gambar_produk($p); ?></div>

    <form method="POST" action="keranjang.php" class="detail-info">
        <input type="hidden" name="pid" value="<?= $p['id'] ?>">
        <input type="hidden" name="kembali" value="produk.php?id=<?= $p['id'] ?>">
        <span class="rasa"><?= h($p['rasa']) ?></span>
        <h1><?= h($p['nama']) ?></h1>
        <div class="meta-produk">
            <span>Terjual <b><?= (int)$p['terjual'] ?></b></span>
            <span class="stok <?= $stok > 0 ? ($stok <= 20 ? 'tipis' : '') : 'habis' ?>"><?= $stok > 0 ? ($stok <= 20 ? "Sisa $stok" : "Stok tersedia") : "Stok habis" ?></span>
        </div>
        <div class="harga-besar"><?= rupiah($p['harga']) ?><small>/ <?= h($p['satuan']) ?></small></div>

        <dl class="spek">
            <dt>Rasa</dt><dd><?= h($p['rasa']) ?></dd>
            <dt>Satuan</dt><dd><?= h($p['satuan']) ?></dd>
            <dt>Pengiriman</dt><dd>Dalam kota &amp; luar kota</dd>
            <dt>Pembayaran</dt><dd>Transfer, maksimal 2 hari setelah pesan</dd>
        </dl>

        <?php if ($stok < 1) { ?>
            <p class="info-kartu">Maaf, produk ini sedang habis.</p>
        <?php } elseif ($pelanggan) { ?>
            <div class="qty besar">
                <span>Jumlah</span>
                <div class="stepper">
                    <button type="button" class="qty-btn" data-d="-1" aria-label="Kurangi jumlah">&minus;</button>
                    <input type="number" name="qty" min="1" max="<?= $stok ?>" value="1" class="inp-qty" aria-label="Jumlah">
                    <button type="button" class="qty-btn" data-d="1" aria-label="Tambah jumlah">+</button>
                </div>
                <small>Tersedia <?= $stok ?> <?= h($p['satuan']) ?></small>
            </div>
            <div class="aksi-detail">
                <button type="submit" name="tambah" value="1" class="btn-garis">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M2 3h3l2.6 12.2a1 1 0 0 0 1 .8h8.9a1 1 0 0 0 1-.8L20 7H6"/></svg>
                    Masukkan Keranjang
                </button>
                <button type="submit" name="langsung" value="1" class="btn-pesan">Beli Sekarang</button>
            </div>
        <?php } elseif (pekerja()) { ?>
            <p class="info-kartu">Akun pekerja tidak dapat memesan lewat etalase.</p>
        <?php } else { ?>
            <a class="btn-pesan inline" href="login.php">Masuk untuk Memesan</a>
        <?php } ?>
    </form>
</section>

<section class="deskripsi-produk">
    <h2 class="judul-seksi kecil">Deskripsi Produk</h2>
    <p><?= nl2br(h($p['deskripsi'] ?: 'Kerupuk renyah buatan Kerupuk Nalar Rasa.')) ?></p>
</section>

<script>
document.querySelectorAll(".qty-btn").forEach(function (b) {
    b.addEventListener("click", function () {
        var inp = b.parentNode.querySelector(".inp-qty");
        var v = (parseInt(inp.value) || 1) + parseInt(b.dataset.d);
        inp.value = Math.max(parseInt(inp.min) || 1, Math.min(parseInt(inp.max), v));
    });
});
</script>
<?php toko_bawah(); ?>
