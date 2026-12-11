<?php
// Kerangka tampilan PELANGGAN / PENGUNJUNG
function toko_atas($judul, $kelas = '') { ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h($judul) ?> | Kerupuk Nalar Rasa</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Alfa+Slab+One&family=Nunito:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style_etalase.css">
</head>
<body<?= $kelas !== '' ? ' class="' . h($kelas) . '"' : '' ?>>
<svg width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false">
    <symbol id="k-palembang" viewBox="0 0 100 100">
        <path d="M8 50c14-26 44-34 66-18l18-12v60L74 68C52 84 22 76 8 50z" fill="#F4C879" stroke="#C98A2B" stroke-width="4" stroke-linejoin="round"/>
        <circle cx="28" cy="46" r="4" fill="#8a5a14"/>
        <path d="M42 40c8 10 8 16 0 24M56 36c8 12 8 22 0 30" fill="none" stroke="#E0A650" stroke-width="3" stroke-linecap="round"/>
    </symbol>
    <symbol id="k-warnawarni" viewBox="0 0 100 100">
        <circle cx="34" cy="38" r="26" fill="#F27C9B" stroke="#C94A6E" stroke-width="4"/>
        <circle cx="66" cy="42" r="26" fill="#F7D154" stroke="#C9A02A" stroke-width="4"/>
        <circle cx="50" cy="68" r="26" fill="#6CC38A" stroke="#3E9360" stroke-width="4"/>
        <g fill="#fff" opacity=".6"><circle cx="30" cy="34" r="4"/><circle cx="68" cy="38" r="4"/><circle cx="50" cy="70" r="4"/></g>
    </symbol>
    <symbol id="k-rambak" viewBox="0 0 100 100">
        <path d="M10 40c0-18 22-22 34-12 10-12 34-10 40 6 12 4 10 24-2 28 2 14-20 20-30 10-10 10-34 6-38-8-10-4-12-16-4-24z" fill="#EFC78A" stroke="#B9842F" stroke-width="4" stroke-linejoin="round"/>
        <path d="M26 46c10 6 18 6 28 0M40 62c10 4 20 2 28-6" fill="none" stroke="#D9A860" stroke-width="3" stroke-linecap="round"/>
    </symbol>
    <symbol id="k-ubi" viewBox="0 0 100 100">
        <circle cx="50" cy="50" r="38" fill="#F6B04A" stroke="#8A4FB0" stroke-width="7"/>
        <circle cx="50" cy="50" r="24" fill="none" stroke="#E98F2B" stroke-width="3"/>
        <circle cx="50" cy="50" r="10" fill="none" stroke="#E98F2B" stroke-width="3"/>
        <circle cx="50" cy="50" r="38" fill="none" stroke="#fff" stroke-width="2" stroke-dasharray="3 7" opacity=".6"/>
    </symbol>
</svg>
<header class="topbar">
    <a class="logo" href="index.php"><img src="gambar/logo.png" alt="" class="logo-img">Kerupuk <em>Nalar Rasa</em></a>
    <nav>
        <a href="index.php#etalase">Etalase</a>
        <a href="index.php#cara-pesan">Cara Pesan</a>
        <?php if (sudah_login() && !pekerja()) { $nk = jumlah_keranjang(); ?>
            <a class="nav-keranjang" href="keranjang.php" aria-label="Keranjang, <?= $nk ?> produk">
                <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M2 3h3l2.6 12.2a1 1 0 0 0 1 .8h8.9a1 1 0 0 0 1-.8L20 7H6"/></svg>
                <?php if ($nk > 0) { ?><span class="lencana-keranjang"><?= $nk ?></span><?php } ?>
            </a>
            <a href="pesanan_saya.php">Pesanan Saya</a>
            <a href="alamat_saya.php">Alamat</a>
        <?php } ?>
        <?php if (pekerja()) { ?><a href="pekerja/dashboard.php">Panel Pekerja</a><?php } ?>
        <?php if (sudah_login()) { ?>
            <span class="halo">Halo, <?= h($_SESSION['nama']) ?></span>
            <a class="btn-keluar" href="logout.php">Keluar</a>
        <?php } else { ?>
            <a href="login.php">Masuk</a>
            <a class="btn-daftar" href="register.php">Daftar</a>
        <?php } ?>
    </nav>
</header>
<?php if (!empty($_SESSION['flash'])) { [$jenis, $pesan] = $_SESSION['flash']; unset($_SESSION['flash']); ?>
<div class="flash flash-<?= h($jenis) ?>" role="status"><?= h($pesan) ?></div>
<?php } ?>
<?php }

// Penunjuk langkah pemesanan: 1 Keranjang, 2 Checkout, 3 Pembayaran, 4 Selesai
function langkah_pesan($aktif) {
    $nama = ["Keranjang", "Checkout", "Pembayaran", "Selesai"]; ?>
<ol class="stepper-pesan" aria-label="Langkah pemesanan">
    <?php foreach ($nama as $i => $n) { $no = $i + 1; $kelas = $no < $aktif ? 'lewat' : ($no == $aktif ? 'kini' : ''); ?>
        <li class="<?= $kelas ?>"<?= $no == $aktif ? ' aria-current="step"' : '' ?>><span class="no"><?= $no < $aktif ? '&#10003;' : $no ?></span><span class="nm"><?= $n ?></span></li>
    <?php } ?>
</ol>
<?php }

function toko_bawah() { ?>
<footer class="kaki">
    <strong>Kerupuk Nalar Rasa</strong>
    <span>Pemesanan dalam kota dan pengiriman ke luar kota. Hubungi kami lewat WhatsApp untuk pesanan partai besar.<?php if (WA_TOKO !== "") { ?> <a href="<?= h(link_wa('Halo ' . NAMA_TOKO . ', saya ingin bertanya.')) ?>" target="_blank" rel="noopener">Chat WhatsApp</a><?php } ?></span>
</footer>
<script>
// Tombol salin: <button data-salin="teks">
document.querySelectorAll("[data-salin]").forEach(function (b) {
    b.addEventListener("click", function () {
        var t = b.dataset.salin, awal = b.textContent;
        function ok() { b.textContent = "Tersalin \u2713"; b.classList.add("tersalin"); setTimeout(function () { b.textContent = awal; b.classList.remove("tersalin"); }, 1800); }
        if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(t).then(ok); return; }
        var ta = document.createElement("textarea"); ta.value = t; ta.style.position = "fixed"; ta.style.opacity = "0";
        document.body.appendChild(ta); ta.select(); try { document.execCommand("copy"); ok(); } catch (e) {} ta.remove();
    });
});
</script>
</body>
</html>
<?php } ?>