<?php include '_atas.php';

if (isset($_POST['simpan'])) {
    db("INSERT INTO pemasok (nama, pasokan, kontak, alamat) VALUES (?,?,?,?)", "ssss", trim($_POST['nama']), trim($_POST['pasokan']), trim($_POST['kontak']), trim($_POST['alamat']));
    selesai('Pemasok berhasil disimpan', 'pemasok.php'); exit;
}
if (isset($_POST['update'])) {
    db("UPDATE pemasok SET nama=?, pasokan=?, kontak=?, alamat=? WHERE id=?", "ssssi", trim($_POST['nama']), trim($_POST['pasokan']), trim($_POST['kontak']), trim($_POST['alamat']), (int)$_POST['id']);
    selesai('Pemasok berhasil diupdate', 'pemasok.php'); exit;
}
if (isset($_GET['hapus'])) {
    db("DELETE FROM pemasok WHERE id=?", "i", (int)$_GET['hapus']);
    selesai('Pemasok Berhasil Dihapus', 'pemasok.php'); exit;
}
$e = isset($_GET['edit']) ? baris("SELECT * FROM pemasok WHERE id=?", "i", (int)$_GET['edit']) : null;
?>
<div class="panel">
    <h2><?= $e ? "Edit Pemasok" : "Tambah Pemasok" ?></h2>
    <form method="POST">
        <?php if ($e) echo "<input type='hidden' name='id' value='{$e['id']}'>"; ?>
        <div class="form-grid">
            <div><label>Nama Pemasok</label><input type="text" name="nama" value="<?= h($e['nama'] ?? '') ?>" required></div>
            <div><label>Memasok Apa</label><input type="text" name="pasokan" value="<?= h($e['pasokan'] ?? '') ?>" placeholder="mis. tepung tapioka, minyak goreng, kemasan" required></div>
            <div><label>Kontak</label><input type="text" name="kontak" value="<?= h($e['kontak'] ?? '') ?>"></div>
            <div><label>Alamat</label><input type="text" name="alamat" value="<?= h($e['alamat'] ?? '') ?>"></div>
        </div>
        <button type="submit" name="<?= $e ? 'update' : 'simpan' ?>" style="margin-top:14px"><?= $e ? "Ubah Data" : "Simpan Data" ?></button>
        <?php if ($e) echo "<a class='btn btn-abu' href='pemasok.php'>Batal</a>"; ?>
    </form>
</div>
<div class="panel">
    <h2>Daftar Pemasok</h2>
    <table class="tabel">
        <tr><th>No</th><th>Nama</th><th>Memasok</th><th>Kontak</th><th>Alamat</th><th class="kanan">Jumlah batch</th><th>Pasokan terakhir</th><th>Aksi</th></tr>
        <?php $no = 1;
        $q = mysqli_query($conn, "SELECT m.*, COUNT(b.id) n, MAX(b.tgl_masuk) terakhir FROM pemasok m LEFT JOIN stok_batch b ON b.pemasok_id=m.id GROUP BY m.id ORDER BY m.nama");
        while ($r = mysqli_fetch_assoc($q)) { ?>
        <tr><td><?= $no++ ?></td><td><?= h($r['nama']) ?></td><td><?= h($r['pasokan'] ?: '-') ?></td><td><?= h($r['kontak']) ?></td><td><?= h($r['alamat']) ?></td>
            <td class="kanan"><?= $r['n'] ?></td><td><?= tgl($r['terakhir']) ?></td>
            <td class="aksi"><a class="btn btn-kecil btn-abu" href="?edit=<?= $r['id'] ?>">Edit</a>
                <a class="btn btn-kecil btn-merah" href="?hapus=<?= $r['id'] ?>" onclick="return confirm('Yakin Hapus Data?')">Hapus</a></td></tr>
        <?php } ?>
    </table>
</div>
<?php include '_bawah.php'; ?>