<?php
include 'fungsi.php';
include 'layout_toko.php';
cek_login(['pelanggan']);
$uid = (int)$_SESSION['user_login'];
alamat_user($uid);   // memastikan tabel ada

$dari_checkout = ($_REQUEST['kembali'] ?? '') == 'checkout';
$balik = $dari_checkout ? "alamat_saya.php?kembali=checkout" : "alamat_saya.php";

// ===== Simpan (tambah / ubah) =====
if (isset($_POST['simpan'])) {
    $id = (int)($_POST['id'] ?? 0);
    $label = trim($_POST['label'] ?? '') ?: 'Rumah';
    $nama = trim($_POST['nama']); $hp = trim($_POST['hp']);
    $alamat = trim($_POST['alamat']); $kota = trim($_POST['kota']);
    if ($nama == '' || $hp == '' || $alamat == '' || $kota == '') {
        $_SESSION['flash'] = ['gagal', "Lengkapi semua data alamat."];
        header("Location: $balik"); exit;
    }
    $jumlah = baris("SELECT COUNT(*) n FROM alamat_pelanggan WHERE user_id=?", "i", $uid)['n'];
    $utama = (isset($_POST['utama']) || $jumlah == 0) ? 1 : 0;
    if ($utama) db("UPDATE alamat_pelanggan SET utama=0 WHERE user_id=?", "i", $uid);
    if ($id && baris("SELECT id FROM alamat_pelanggan WHERE id=? AND user_id=?", "ii", $id, $uid)) {
        db("UPDATE alamat_pelanggan SET label=?, nama=?, hp=?, alamat=?, kota=? WHERE id=?", "sssssi", $label, $nama, $hp, $alamat, $kota, $id);
        if ($utama) db("UPDATE alamat_pelanggan SET utama=1 WHERE id=?", "i", $id);
    } else {
        db("INSERT INTO alamat_pelanggan (user_id, label, nama, hp, alamat, kota, utama) VALUES (?,?,?,?,?,?,?)", "isssssi", $uid, $label, $nama, $hp, $alamat, $kota, $utama);
    }
    $_SESSION['flash'] = ['ok', "Alamat berhasil disimpan."];
    header("Location: " . ($dari_checkout ? "checkout.php" : "alamat_saya.php")); exit;
}
// ===== Jadikan utama =====
if (isset($_POST['jadi_utama'])) {
    $id = (int)$_POST['jadi_utama'];
    if (baris("SELECT id FROM alamat_pelanggan WHERE id=? AND user_id=?", "ii", $id, $uid)) {
        db("UPDATE alamat_pelanggan SET utama=0 WHERE user_id=?", "i", $uid);
        db("UPDATE alamat_pelanggan SET utama=1 WHERE id=?", "i", $id);
    }
    header("Location: $balik"); exit;
}
// ===== Hapus =====
if (isset($_POST['hapus'])) {
    $id = (int)$_POST['hapus'];
    $a = baris("SELECT utama FROM alamat_pelanggan WHERE id=? AND user_id=?", "ii", $id, $uid);
    if ($a) {
        db("DELETE FROM alamat_pelanggan WHERE id=?", "i", $id);
        if ($a['utama']) db("UPDATE alamat_pelanggan SET utama=1 WHERE user_id=? ORDER BY id DESC LIMIT 1", "i", $uid);
        $_SESSION['flash'] = ['ok', "Alamat dihapus."];
    }
    header("Location: $balik"); exit;
}

$e = isset($_GET['edit']) ? baris("SELECT * FROM alamat_pelanggan WHERE id=? AND user_id=?", "ii", (int)$_GET['edit'], $uid) : null;
$u = baris("SELECT nama FROM users WHERE id=?", "i", $uid);
$daftar = [];
$q = alamat_user($uid);
while ($r = mysqli_fetch_assoc($q)) $daftar[] = $r;
$tampil_form = $e || !$daftar || isset($_GET['baru']);

toko_atas("Alamat Saya", "hal-akun");
?>
<section class="hero kecil">
    <h1>Alamat Saya</h1>
    <p>Simpan alamat sekali, lalu tinggal pilih saat checkout.</p>
</section>

<div class="alamat-wrap">
    <div class="al-alat">
        <p class="al-jumlah"><b><?= count($daftar) ?></b> alamat tersimpan</p>
        <?php if (!$tampil_form) { ?>
            <a class="btn-garis kecil" href="alamat_saya.php?baru=1<?= $dari_checkout ? '&kembali=checkout' : '' ?>">+ Tambah alamat baru</a>
        <?php } ?>
    </div>

    <?php if ($daftar) { ?>
    <div class="al-grid">
    <?php foreach ($daftar as $a) { $dk = alamat_dalam_kota($a['kota']); ?>
        <article class="kartu-alamat<?= $a['utama'] ? ' utama' : '' ?>">
            <header class="al-kepala">
                <div class="al-badge">
                    <span class="label-alamat"><?= h($a['label']) ?></span>
                    <?= $a['utama'] ? '<span class="label-alamat utama">Utama</span>' : '' ?>
                    <?= $dk === null ? '' : ($dk ? '<span class="label-alamat dalam">Dalam kota</span>' : '<span class="label-alamat luar">Luar kota</span>') ?>
                </div>
            </header>
            <div class="al-isi">
                <b class="al-nama"><?= h($a['nama']) ?></b>
                <p class="al-baris"><svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.9.7 2.8a2 2 0 0 1-.5 2.1L8 9.9a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2z"/></svg><span><?= h($a['hp']) ?></span></p>
                <p class="al-baris"><svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s7-6.2 7-12a7 7 0 0 0-14 0c0 5.8 7 12 7 12z"/><circle cx="12" cy="10" r="2.5"/></svg><span><?= h($a['alamat']) ?>, <?= h($a['kota']) ?></span></p>
            </div>
            <form method="POST" class="aksi-alamat">
                <input type="hidden" name="kembali" value="<?= $dari_checkout ? 'checkout' : '' ?>">
                <a href="alamat_saya.php?edit=<?= $a['id'] ?><?= $dari_checkout ? '&kembali=checkout' : '' ?>">Ubah</a>
                <?php if (!$a['utama']) { ?><button name="jadi_utama" value="<?= $a['id'] ?>">Jadikan utama</button><?php } ?>
                <button name="hapus" value="<?= $a['id'] ?>" class="merah" onclick="return confirm('Hapus alamat ini?')">Hapus</button>
            </form>
        </article>
    <?php } ?>
    </div>
    <?php } ?>

<?php if ($tampil_form) { ?>
    <form method="POST" class="form-alamat" id="form-alamat">
        <h2><?= $e ? "Ubah Alamat" : "Tambah Alamat Baru" ?></h2>
        <input type="hidden" name="kembali" value="<?= $dari_checkout ? 'checkout' : '' ?>">
        <?php if ($e) echo "<input type='hidden' name='id' value='" . (int)$e['id'] . "'>"; ?>

        <fieldset class="fa-grup">
            <legend><span class="no">1</span> Data penerima</legend>
            <div class="form-grid">
                <div><label for="nama">Nama penerima</label><input id="nama" type="text" name="nama" value="<?= h($e['nama'] ?? ($u['nama'] ?? ($_SESSION['nama'] ?? ''))) ?>" required></div>
                <div><label for="hp">No. HP penerima</label><input id="hp" type="text" inputmode="tel" name="hp" value="<?= h($e['hp'] ?? '') ?>" placeholder="08xxxxxxxxxx" required></div>
            </div>
        </fieldset>

        <fieldset class="fa-grup">
            <legend><span class="no">2</span> Alamat tujuan</legend>
            <div class="form-grid">
                <div><label for="label">Label alamat</label><input id="label" type="text" name="label" value="<?= h($e['label'] ?? 'Rumah') ?>" placeholder="Rumah / Kantor / Toko"></div>
                <div><label for="kota">Kota tujuan</label><input id="kota" type="text" name="kota" value="<?= h($e['kota'] ?? '') ?>" placeholder="Contoh: Pekanbaru / Medan" required></div>
                <div class="penuh"><label for="alamat">Alamat lengkap</label><textarea id="alamat" name="alamat" rows="3" placeholder="Nama jalan, nomor rumah, RT/RW, kelurahan, patokan" required><?= h($e['alamat'] ?? '') ?></textarea></div>
            </div>
        </fieldset>

        <label class="cek-kr fa-utama"><input type="checkbox" name="utama" <?= ($e['utama'] ?? 0) || !$daftar ? 'checked' : '' ?>> Jadikan alamat utama</label>
        <div class="fa-aksi">
            <?php if ($daftar) { ?><a class="btn-garis kecil" href="<?= $balik ?>">Batal</a><?php } ?>
            <button type="submit" name="simpan" value="1" class="btn-pesan kecil">Simpan Alamat</button>
        </div>
    </form>
<?php } elseif ($dari_checkout) { ?>
    <div class="al-kembali"><a class="btn-pesan inline" href="checkout.php">Kembali ke Checkout</a></div>
<?php } ?>
</div>
<?php toko_bawah(); ?>