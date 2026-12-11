<?php
include 'fungsi.php';
include 'layout_toko.php';
cek_login(['pelanggan']);
$uid = (int)$_SESSION['user_login'];
pastikan_kolom_bukti();

// ===== Aksi pelanggan =====
if (isset($_POST['aksi'])) {
    $id = (int)($_POST['id'] ?? 0);
    $o = baris("SELECT * FROM penjualan WHERE id=? AND pelanggan_id=?", "ii", $id, $uid);
    if (!$o) { header("Location: pesanan_saya.php"); exit; }

    if ($_POST['aksi'] == 'upload_bukti') {
        $hasil = simpan_bukti($o, $_FILES['bukti'] ?? null);
        $_SESSION['flash'] = $hasil === true ? ['ok', "Bukti transfer untuk pesanan {$o['kode']} terkirim. Kami akan segera mengeceknya."] : ['gagal', $hasil];
        header("Location: pesanan_saya.php?tab=belumbayar"); exit;
    }
    if ($_POST['aksi'] == 'batal') {
        // Hanya boleh dibatalkan selama belum dibayar & belum diproses
        $_SESSION['flash'] = batalkan_pesanan($o) ? ['ok', "Pesanan {$o['kode']} dibatalkan."]
                                                  : ['gagal', "Pesanan ini sudah tidak bisa dibatalkan."];
        header("Location: pesanan_saya.php?tab=batal"); exit;
    }
    if ($_POST['aksi'] == 'terima') {
        if ($o['status_kirim'] == 'dikirim') {
            db("UPDATE penjualan SET status_kirim='diterima' WHERE id=?", "i", $id);
            $_SESSION['flash'] = ['ok', "Terima kasih! Pesanan {$o['kode']} ditandai selesai."];
        }
        header("Location: pesanan_saya.php?tab=selesai"); exit;
    }
    if ($_POST['aksi'] == 'beli_lagi') {
        $k = keranjang(); $masuk = 0;
        $it = db("SELECT i.produk_id, i.jumlah FROM penjualan_item i JOIN produk p ON p.id=i.produk_id WHERE i.penjualan_id=? AND p.aktif=1", "i", $id);
        while ($x = mysqli_fetch_assoc($it)) {
            $stok = stok_produk($x['produk_id']);
            if ($stok < 1) continue;
            $k[$x['produk_id']] = min(($k[$x['produk_id']] ?? 0) + $x['jumlah'], $stok);
            $masuk++;
        }
        simpan_keranjang($k);
        $_SESSION['flash'] = $masuk ? ['ok', "Produk dari pesanan {$o['kode']} dimasukkan ke keranjang."]
                                    : ['gagal', "Produk pada pesanan ini sedang tidak tersedia."];
        header("Location: " . ($masuk ? "keranjang.php" : "pesanan_saya.php")); exit;
    }
}

$TAB = ["semua" => "Semua", "belumbayar" => "Belum Bayar", "dikemas" => "Dikemas", "dikirim" => "Dikirim", "selesai" => "Selesai", "batal" => "Dibatalkan"];
$LABEL = ["belumbayar" => "Menunggu pembayaran", "dikemas" => "Sedang dikemas", "dikirim" => "Dalam pengiriman", "selesai" => "Selesai", "batal" => "Dibatalkan"];
$tab = $_GET['tab'] ?? 'semua';
if (!isset($TAB[$tab])) $tab = 'semua';

// Ambil semua pesanan + itemnya sekali jalan, lalu kelompokkan per tab
$pesanan = []; $hitung = array_fill_keys(array_keys($TAB), 0);
$q = db("SELECT * FROM penjualan WHERE pelanggan_id=? ORDER BY id DESC", "i", $uid);
while ($r = mysqli_fetch_assoc($q)) {
    $r['tab'] = tab_pesanan($r);
    $r['items'] = [];
    $hitung['semua']++; $hitung[$r['tab']]++;
    $pesanan[$r['id']] = $r;
}
if ($pesanan) {
    $ids = implode(",", array_map('intval', array_keys($pesanan)));   // id angka dari DB
    $qi = mysqli_query($conn, "SELECT i.penjualan_id, i.jumlah, i.harga, pr.nama, pr.rasa, pr.foto, pr.satuan
                               FROM penjualan_item i JOIN produk pr ON pr.id=i.produk_id WHERE i.penjualan_id IN ($ids)");
    while ($x = mysqli_fetch_assoc($qi)) $pesanan[$x['penjualan_id']]['items'][] = $x;
}

toko_atas("Pesanan Saya", "hal-akun");
?>
<section class="hero kecil">
    <h1>Pesanan Saya</h1>
    <p>Pantau pembayaran dan pengiriman pesananmu di sini.</p>
</section>

<div class="tab-pesanan" role="tablist">
    <?php foreach ($TAB as $k => $nm) { ?>
        <a role="tab" aria-selected="<?= $tab == $k ? 'true' : 'false' ?>" class="<?= $tab == $k ? 'aktif' : '' ?>" href="pesanan_saya.php?tab=<?= $k ?>">
            <?= $nm ?><?php if ($hitung[$k] > 0 && in_array($k, ['belumbayar', 'dikemas', 'dikirim'])) { ?><span class="hit"><?= $hitung[$k] ?></span><?php } ?>
        </a>
    <?php } ?>
</div>

<div class="daftar-pesanan">
<?php
$ada = false;
foreach ($pesanan as $r) {
    if ($tab != 'semua' && $r['tab'] != $tab) continue;
    $ada = true;
    $sisa = $r['total'] - $r['terbayar'];
    $subtotal = $r['total'] - $r['ongkir'];
    $telat = $r['tab'] == 'belumbayar' && $r['jatuh_tempo'] && $r['jatuh_tempo'] < date("Y-m-d");
?>
    <article class="pesanan">
        <header class="p-kepala">
            <div class="p-kode"><strong><?= h($r['kode']) ?></strong><small>Dipesan <?= tgl($r['tanggal']) ?></small></div>
            <span class="status s-<?= $r['tab'] ?>"><?= $LABEL[$r['tab']] ?></span>
        </header>

        <?php if ($r['tab'] != 'batal') { [$tahap, $selesai_n] = garis_waktu($r); ?>
        <ol class="garis-waktu" aria-label="Perjalanan pesanan">
            <?php foreach ($tahap as $i => $nmt) { $no = $i + 1; $k = $no <= $selesai_n ? 'lewat' : ($no == $selesai_n + 1 ? 'kini' : ''); ?>
                <li class="<?= $k ?>"><span class="titik"><?= $no <= $selesai_n ? '&#10003;' : '' ?></span><span class="nm"><?= $nmt ?></span></li>
            <?php } ?>
        </ol>
        <?php } ?>

        <section class="p-bagian">
            <h3 class="p-label">Produk dipesan <span>(<?= count($r['items']) ?>)</span></h3>
            <div class="p-items">
            <?php foreach ($r['items'] as $x) { ?>
                <div class="p-item rasa-<?= h(slug_rasa($x['rasa'])) ?>">
                    <div class="foto kecil-foto"><?php gambar_produk($x); ?></div>
                    <div class="p-nama"><b><?= h($x['nama']) ?></b><small><?= h($x['rasa']) ?> &middot; <?= rupiah($x['harga']) ?> / <?= h($x['satuan']) ?></small></div>
                    <div class="p-qty">x<?= (int)$x['jumlah'] ?></div>
                    <div class="p-harga"><?= rupiah($x['harga'] * $x['jumlah']) ?></div>
                </div>
            <?php } ?>
            </div>
        </section>

        <div class="p-info">
            <section class="p-blok">
                <h3 class="p-label">Alamat pengiriman</h3>
                <p class="p-penerima"><b><?= h($r['tujuan_nama']) ?></b><?php if (!empty($r['tujuan_hp'])) { ?><span class="p-hp"><?= h($r['tujuan_hp']) ?></span><?php } ?></p>
                <p class="p-alamat"><?= h($r['tujuan_alamat']) ?>, <?= h($r['tujuan_kota']) ?></p>
                <?php if ($r['luar_kota']) { ?><span class="label-alamat luar">Luar kota</span><?php } else { ?><span class="label-alamat dalam">Dalam kota</span><?php } ?>
            </section>
            <section class="p-blok">
                <h3 class="p-label">Pengiriman</h3>
                <p class="p-penerima"><b><?= h($r['ekspedisi']) ?></b></p>
                <?php if ($r['resi']) { ?>
                    <p class="p-alamat">No. resi: <b><?= h($r['resi']) ?></b></p>
                    <button type="button" class="btn-salin" data-salin="<?= h($r['resi']) ?>">Salin resi</button>
                <?php } else { ?>
                    <p class="p-alamat p-redup">Nomor resi belum tersedia</p>
                <?php } ?>
            </section>
        </div>

        <dl class="p-bayar">
            <div><dt>Subtotal</dt><dd><?= rupiah($subtotal) ?></dd></div>
            <div><dt>Ongkos kirim</dt><dd><?= rupiah($r['ongkir']) ?></dd></div>
            <div class="total"><dt>Total</dt><dd><?= rupiah($r['total']) ?></dd></div>
            <?php if ($r['tab'] != 'batal') { ?>
                <div class="<?= $sisa > 0 ? 'kurang' : 'lunas' ?>"><dt>Status bayar</dt><dd><?= $sisa > 0 ? "Sisa tagihan " . rupiah($sisa) : "Lunas" ?></dd></div>
            <?php } ?>
        </dl>

        <?php if ($r['tab'] == 'belumbayar') { ?>
            <div class="kotak-bayar<?= $telat ? ' telat' : '' ?>">
                <div class="kb-atas">
                    <b><?= $telat ? "Batas pembayaran sudah lewat, segera hubungi toko" : "Bayar sebelum " . tgl($r['jatuh_tempo']) ?></b>
                    <span class="sisa-hari"><?= h(teks_sisa_hari($r['jatuh_tempo'])) ?></span>
                </div>
                <p>Transfer <b><?= rupiah($sisa) ?></b> ke <b><?= h(BANK_NAMA) ?> <?= h(BANK_REK) ?></b> a.n. <?= h(BANK_ATAS) ?>, lalu unggah foto bukti transfernya di bawah ini.</p>
                <div class="kb-aksi">
                    <button type="button" class="btn-salin" data-salin="<?= h(preg_replace('/\D/', '', BANK_REK)) ?>">Salin rekening</button>
                    <button type="button" class="btn-salin" data-salin="<?= (int)$sisa ?>">Salin jumlah</button>
                </div>
                <?php form_bukti($r, "pesanan_saya.php?tab=belumbayar"); ?>
            </div>
        <?php } ?>

        <form method="POST" class="aksi-pesanan">
            <input type="hidden" name="id" value="<?= $r['id'] ?>">
            <?php if ($r['status_kirim'] == 'baru' && $r['terbayar'] == 0) { ?>
                <button type="submit" name="aksi" value="batal" class="btn-garis kecil" onclick="return confirm('Batalkan pesanan <?= h($r['kode']) ?>?')">Batalkan Pesanan</button>
            <?php } ?>
            <?php if ($r['tab'] == 'dikirim') { ?>
                <button type="submit" name="aksi" value="terima" class="btn-pesan kecil" onclick="return confirm('Pesanan sudah kamu terima dengan baik?')">Pesanan Diterima</button>
            <?php } ?>
            <?php if (in_array($r['tab'], ['selesai', 'batal'])) { ?>
                <button type="submit" name="aksi" value="beli_lagi" class="btn-pesan kecil">Beli Lagi</button>
            <?php } ?>
        </form>
    </article>
<?php }
if (!$ada) { ?>
    <div class="kosong-besar">
        <h2>Belum ada pesanan</h2>
        <p><?= $tab == 'semua' ? "Yuk pesan kerupuk favoritmu." : "Tidak ada pesanan pada status ini." ?></p>
        <a class="btn-pesan inline" href="index.php#etalase">Lihat Etalase</a>
    </div>
<?php } ?>
</div>
<?php toko_bawah(); ?>