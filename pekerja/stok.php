<?php include '_atas.php';

// ===== Tambah / ubah / hapus batch stok hasil produksi =====
function pesan_stok($teks, $ke = 'stok.php') {
    selesai($teks, $ke ?: null);
}
if (isset($_POST['simpan'])) {
    if ((int)$_POST['produk_id'] <= 0) pesan_stok('Pilih produk terlebih dahulu', '');
    if ((int)$_POST['jumlah'] <= 0) pesan_stok('Jumlah harus lebih dari 0', '');
    if (!tanggal_valid($_POST['tgl_kadaluarsa'] ?? '') || !tanggal_valid($_POST['tgl_masuk'] ?? '')) pesan_stok('Isi tanggal produksi dan kadaluarsa dengan benar', '');
    if ($_POST['tgl_masuk'] > date("Y-m-d")) pesan_stok('Tanggal produksi tidak boleh di masa depan', '');
    if ($_POST['tgl_kadaluarsa'] <= $_POST['tgl_masuk']) pesan_stok('Tanggal kadaluarsa harus setelah tanggal produksi', '');
    if ($_POST['tgl_kadaluarsa'] < date("Y-m-d")) pesan_stok('Tanggal kadaluarsa sudah lewat, stok ini tidak akan dihitung sebagai stok tersedia', '');
    try {
        db("INSERT INTO stok_batch (produk_id, tgl_masuk, tgl_kadaluarsa, jumlah_masuk, sisa, harga_beli) VALUES (?,?,?,?,?,?)",
           "issiii", (int)$_POST['produk_id'], $_POST['tgl_masuk'], $_POST['tgl_kadaluarsa'], (int)$_POST['jumlah'], (int)$_POST['jumlah'], (int)$_POST['harga_beli']);
    } catch (Throwable $ex) {
        pesan_stok('Gagal menyimpan hasil produksi, periksa kembali isian', '');
    }
    pesan_stok('Hasil produksi berhasil dicatat, stok bertambah');
}
if (isset($_POST['update'])) {
    $b = baris("SELECT jumlah_masuk FROM stok_batch WHERE id=?", "i", (int)$_POST['id']);
    if (!$b) pesan_stok('Batch tidak ditemukan');
    if (!tanggal_valid($_POST['tgl_kadaluarsa'] ?? '')) pesan_stok('Tanggal kadaluarsa tidak valid', '');
    if ((int)$_POST['sisa'] < 0 || (int)$_POST['sisa'] > (int)$b['jumlah_masuk']) pesan_stok('Sisa stok harus antara 0 dan ' . (int)$b['jumlah_masuk'], '');
    try {
        db("UPDATE stok_batch SET tgl_kadaluarsa=?, sisa=?, harga_beli=? WHERE id=?", "siii",
           $_POST['tgl_kadaluarsa'], (int)$_POST['sisa'], (int)$_POST['harga_beli'], (int)$_POST['id']);
    } catch (Throwable $ex) {
        pesan_stok('Gagal memperbarui stok, periksa kembali isian', '');
    }
    pesan_stok('Batch stok diperbarui');
}
if (isset($_GET['hapus'])) {
    db("DELETE FROM stok_batch WHERE id=?", "i", (int)$_GET['hapus']);
    selesai('Batch stok dihapus', 'stok.php'); exit;
}
$e = isset($_GET['edit']) ? baris("SELECT * FROM stok_batch WHERE id=?", "i", (int)$_GET['edit']) : null;
?>

<!-- Ringkasan stok per produk + estimasi habis -->
<div class="panel">
    <h2>Ringkasan Stok &amp; Perkiraan Habis</h2>
    <p class="kecil">Perkiraan habis dihitung dari rata-rata penjualan 30 hari terakhir. Stok yang sudah kadaluarsa tidak dihitung sebagai stok tersedia.</p>
    <div class="gulir">
    <table class="tabel">
        <tr><th>Produk</th><th class="kanan">Stok tersedia</th><th class="kanan">Terjual 30 hari</th><th>Perkiraan habis</th><th>Kadaluarsa terdekat</th><th class="kanan">Stok kadaluarsa</th></tr>
        <?php
        $q = mysqli_query($conn, "SELECT id, nama FROM produk WHERE aktif=1 ORDER BY nama");
        while ($p = mysqli_fetch_assoc($q)) {
            $stok = stok_produk($p['id']);
            $jual = baris("SELECT COALESCE(SUM(i.jumlah),0) n FROM penjualan_item i JOIN penjualan pj ON pj.id=i.penjualan_id
                           WHERE i.produk_id=? AND pj.status_kirim<>'batal' AND pj.tanggal >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)", "i", $p['id'])['n'];
            $dekat = baris("SELECT tgl_kadaluarsa FROM stok_batch WHERE produk_id=? AND sisa>0 AND tgl_kadaluarsa >= CURDATE() ORDER BY tgl_kadaluarsa LIMIT 1", "i", $p['id']);
            $exp = baris("SELECT COALESCE(SUM(sisa),0) n FROM stok_batch WHERE produk_id=? AND tgl_kadaluarsa < CURDATE()", "i", $p['id'])['n'];
        ?>
        <tr>
            <td><?= h($p['nama']) ?></td>
            <td class="kanan"><b><?= $stok ?></b></td>
            <td class="kanan"><?= $jual ?></td>
            <td>
                <?php if ($stok == 0) { echo "<span class='badge b-kadaluarsa'>Sudah habis</span>"; }
                elseif ($jual == 0) { echo "<span class='kecil'>Belum ada penjualan</span>"; }
                else {
                    $hari = $stok / ($jual / 30);
                    echo "&plusmn; <b>" . number_format($hari / 30, 1, ',', '.') . " bulan</b><br><span class='kecil'>sekitar " . tgl(date("Y-m-d", strtotime("+" . round($hari) . " days"))) . "</span>";
                } ?>
            </td>
            <td>
                <?php if ($dekat) {
                    $sisaHari = (int)((strtotime($dekat['tgl_kadaluarsa']) - strtotime(date("Y-m-d"))) / 86400);
                    echo tgl($dekat['tgl_kadaluarsa']) . "<br>" . ($sisaHari <= 30 ? "<span class='badge b-mendekati'>$sisaHari hari lagi</span>" : "<span class='badge b-aman'>$sisaHari hari lagi</span>");
                } else echo "-"; ?>
            </td>
            <td class="kanan"><?= $exp > 0 ? "<span class='badge b-kadaluarsa'>$exp</span>" : "0" ?></td>
        </tr>
        <?php } ?>
    </table>
    </div>
</div>

<!-- Form hasil produksi -->
<div class="panel">
    <h2><?= $e ? "Ubah Batch Stok" : "Catat Hasil Produksi Kerupuk" ?></h2>
    <form method="POST">
        <div class="form-grid">
        <?php if ($e) { ?>
            <input type="hidden" name="id" value="<?= $e['id'] ?>">
            <div><label>Tanggal kadaluarsa</label><input type="date" name="tgl_kadaluarsa" value="<?= $e['tgl_kadaluarsa'] ?>" required></div>
            <div><label>Sisa stok</label><input type="number" name="sisa" min="0" value="<?= $e['sisa'] ?>" required></div>
            <div><label>Biaya produksi / pack</label><input type="number" name="harga_beli" min="0" value="<?= $e['harga_beli'] ?>"></div>
        <?php } else { ?>
            <div><label>Produk</label><select name="produk_id" required><option value="">-- pilih --</option>
                <?php $q = mysqli_query($conn, "SELECT id, nama FROM produk ORDER BY nama");
                while ($p = mysqli_fetch_assoc($q)) echo "<option value='{$p['id']}'>" . h($p['nama']) . "</option>"; ?></select></div>
            <div><label>Tanggal produksi</label><input type="date" name="tgl_masuk" value="<?= date("Y-m-d") ?>" required></div>
            <div><label>Tanggal kadaluarsa</label><input type="date" name="tgl_kadaluarsa" value="<?= date("Y-m-d", strtotime("+6 months")) ?>" min="<?= date("Y-m-d") ?>" required></div>
            <div><label>Jumlah (pack)</label><input type="number" name="jumlah" min="1" required></div>
            <div><label>Biaya produksi / pack</label><input type="number" name="harga_beli" min="0" value="0"></div>
        <?php } ?>
        </div>
        <button type="submit" name="<?= $e ? 'update' : 'simpan' ?>" style="margin-top:14px"><?= $e ? "Ubah Batch" : "Simpan Hasil Produksi" ?></button>
        <?php if ($e) echo "<a class='btn btn-abu' href='stok.php'>Batal</a>"; ?>
    </form>
</div>

<!-- Daftar batch -->
<div class="panel">
    <h2>Daftar Batch Stok</h2>
    <div class="gulir">
    <table class="tabel">
        <tr><th>Produk</th><th>Tgl produksi</th><th>Kadaluarsa</th><th class="kanan">Jumlah produksi</th><th class="kanan">Sisa</th><th>Status</th><th>Aksi</th></tr>
        <?php
        $q = mysqli_query($conn, "SELECT b.*, p.nama produk, DATEDIFF(b.tgl_kadaluarsa, CURDATE()) hari
                                  FROM stok_batch b JOIN produk p ON p.id=b.produk_id
                                  ORDER BY (b.sisa=0), b.tgl_kadaluarsa ASC LIMIT 50");
        while ($b = mysqli_fetch_assoc($q)) {
            if ($b['sisa'] == 0) $st = "<span class='badge'>Habis terjual</span>";
            elseif ($b['hari'] < 0) $st = "<span class='badge b-kadaluarsa'>Kadaluarsa</span>";
            elseif ($b['hari'] <= 30) $st = "<span class='badge b-mendekati'>Mendekati ({$b['hari']} hari)</span>";
            else $st = "<span class='badge b-aman'>Aman</span>";
        ?>
        <tr>
            <td><?= h($b['produk']) ?></td>
            <td><?= tgl($b['tgl_masuk']) ?></td><td><?= tgl($b['tgl_kadaluarsa']) ?></td>
            <td class="kanan"><?= $b['jumlah_masuk'] ?></td><td class="kanan"><b><?= $b['sisa'] ?></b></td><td><?= $st ?></td>
            <td class="aksi"><a class="btn btn-kecil btn-abu" href="?edit=<?= $b['id'] ?>">Edit</a>
                <a class="btn btn-kecil btn-merah" href="?hapus=<?= $b['id'] ?>" onclick="return confirm('Yakin Hapus Batch?')">Hapus</a></td>
        </tr>
        <?php } ?>
    </table>
    </div>
</div>
<?php include '_bawah.php'; ?>