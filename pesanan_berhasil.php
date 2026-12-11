<?php
include 'fungsi.php';
include 'layout_toko.php';
cek_login(['pelanggan']);

pastikan_kolom_bukti();
$id_pesanan = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$r = baris("SELECT * FROM penjualan WHERE id=? AND pelanggan_id=?", "ii", $id_pesanan, $_SESSION['user_login']);
if (!$r) { header("Location: pesanan_saya.php"); exit; }

if (($_POST['aksi'] ?? '') == 'batal') {
    $_SESSION['flash'] = batalkan_pesanan($r) ? ['ok', "Pesanan {$r['kode']} dibatalkan."] : ['gagal', "Pesanan ini sudah tidak bisa dibatalkan."];
    header("Location: pesanan_saya.php?tab=batal"); exit;
}
if (($_POST['aksi'] ?? '') == 'upload_bukti') {
    $hasil = simpan_bukti($r, $_FILES['bukti'] ?? null);
    $_SESSION['flash'] = $hasil === true ? ['ok', "Bukti transfer terkirim. Kami akan segera mengecek pembayaranmu."] : ['gagal', $hasil];
    header("Location: pesanan_berhasil.php?id=" . $r['id']); exit;
}

$items = [];
$qi = db("SELECT i.jumlah, i.harga, pr.nama, pr.rasa, pr.foto, pr.satuan
          FROM penjualan_item i JOIN produk pr ON pr.id=i.produk_id WHERE i.penjualan_id=?", "i", $r['id']);
while ($x = mysqli_fetch_assoc($qi)) $items[] = $x;

$subtotal = $r['total'] - $r['ongkir'];
$sisa = $r['total'] - $r['terbayar'];
$angka_rek = preg_replace('/\D/', '', BANK_REK);

toko_atas("Pesanan Berhasil");
?>
<div class="berhasil">
    <?php langkah_pesan(3); ?>
    <div class="centang" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="44" height="44" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
    </div>
    <h1>Pesanan Berhasil Dibuat</h1>
    <p>Terima kasih! Selesaikan pembayaran agar pesananmu segera kami siapkan.</p>

    <div class="tempo-kotak">
        <span>Bayar sebelum</span>
        <b><?= tgl($r['jatuh_tempo']) ?></b>
        <em><?= h(teks_sisa_hari($r['jatuh_tempo'])) ?></em>
    </div>

    <h2 class="judul-cara">Cara pembayaran</h2>
    <div class="berhasil-kotak">
        <div><span>Kode pesanan</span>
            <b class="dengan-salin"><?= h($r['kode']) ?> <button type="button" class="btn-salin" data-salin="<?= h($r['kode']) ?>">Salin</button></b></div>
        <div><span>Transfer ke</span>
            <b class="dengan-salin"><?= h(BANK_NAMA) ?> <?= h(BANK_REK) ?> <button type="button" class="btn-salin" data-salin="<?= h($angka_rek) ?>">Salin</button><br><small>a.n. <?= h(BANK_ATAS) ?></small></b></div>
        <div><span>Jumlah transfer</span>
            <b class="dengan-salin"><span class="besar"><?= rupiah($sisa) ?></span> <button type="button" class="btn-salin" data-salin="<?= (int)$sisa ?>">Salin</button></b></div>
    </div>

    <ol class="cara-bayar">
        <li><b>Transfer</b> sesuai jumlah di atas ke rekening <?= h(BANK_NAMA) ?> toko.</li>
        <li><b>Unggah bukti transfer</b> lewat form di bawah ini.</li>
        <li><b>Pesanan dikemas</b> setelah pembayaran kami cek, statusnya terlihat di Pesanan Saya.</li>
    </ol>
    <?php form_bukti($r, "pesanan_berhasil.php?id=" . $r['id']); ?>

    <section class="ringkas-pesanan">
        <h2>Ringkasan Pesanan</h2>
        <?php foreach ($items as $x) { ?>
            <div class="p-item rasa-<?= h(slug_rasa($x['rasa'])) ?>">
                <div class="foto kecil-foto"><?php gambar_produk($x); ?></div>
                <div class="p-nama"><b><?= h($x['nama']) ?></b><small><?= h($x['rasa']) ?></small></div>
                <div class="p-harga"><small>x<?= (int)$x['jumlah'] ?></small> <?= rupiah($x['harga'] * $x['jumlah']) ?></div>
            </div>
        <?php } ?>
        <div class="rs-baris"><span>Subtotal</span><b><?= rupiah($subtotal) ?></b></div>
        <div class="rs-baris"><span>Ongkir (<?= h($r['ekspedisi']) ?>)</span><b><?= rupiah($r['ongkir']) ?></b></div>
        <div class="rs-baris total"><span>Total</span><b><?= rupiah($r['total']) ?></b></div>
        <p class="tujuan">Dikirim ke <b><?= h($r['tujuan_nama']) ?></b> (<?= h($r['tujuan_hp']) ?>), <?= h($r['tujuan_alamat']) ?>, <?= h($r['tujuan_kota']) ?></p>
    </section>

    <?php if ($r['status_kirim'] == 'baru' && $r['terbayar'] == 0) { ?>
    <form method="POST" action="pesanan_berhasil.php?id=<?= (int)$r['id'] ?>" class="aksi-berhasil">
        <button type="submit" name="aksi" value="batal" class="btn-garis" onclick="return confirm('Batalkan pesanan <?= h($r['kode']) ?>? Stok akan dikembalikan.')">Batalkan Pesanan</button>
        <a class="btn-pesan inline" href="pesanan_saya.php?tab=belumbayar">Lanjutkan Pemesanan</a>
    </form>
    <?php } else { ?>
    <div class="aksi-berhasil">
        <a class="btn-garis" href="index.php#etalase">Lanjut Belanja</a>
        <a class="btn-pesan inline" href="pesanan_saya.php">Lihat Pesanan Saya</a>
    </div>
    <?php } ?>
</div>
<?php toko_bawah(); ?>