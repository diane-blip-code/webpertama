<?php include '_atas.php';

// Upload foto produk: dicek benar-benar gambar (bukan hanya dari nama file), ukuran dibatasi, nama file unik
function upload_foto($lama = null) {
    $f = $_FILES['foto'] ?? null;
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) == UPLOAD_ERR_NO_FILE) return $lama;
    if ($f['error'] != UPLOAD_ERR_OK || $f['size'] > 3 * 1024 * 1024) { selesai('Foto gagal diunggah. Ukuran maksimal 3 MB'); exit; }
    $info = @getimagesize($f['tmp_name']);
    $ekstensi = [IMAGETYPE_JPEG => 'jpeg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($ekstensi[$info[2]])) { selesai('File harus berupa gambar JPG, PNG, GIF, atau WEBP'); exit; }
    $newName = "foto_" . date("dmY_His") . "_" . bin2hex(random_bytes(3)) . "." . $ekstensi[$info[2]];
    if (!move_uploaded_file($f['tmp_name'], __DIR__ . "/../uploads/" . $newName)) { selesai('Foto gagal disimpan, coba lagi'); exit; }
    if ($lama && is_file(__DIR__ . "/../uploads/" . basename($lama))) unlink(__DIR__ . "/../uploads/" . basename($lama));
    return $newName;
}
// Validasi isian produk (nama wajib, harga > 0)
function cek_isian_produk() {
    if (trim($_POST['nama'] ?? '') === '' || trim($_POST['rasa'] ?? '') === '') { selesai('Nama dan rasa produk wajib diisi'); exit; }
    if ((int)($_POST['harga'] ?? 0) <= 0) { selesai('Harga harus lebih dari 0'); exit; }
    if (trim($_POST['satuan'] ?? '') === '') $_POST['satuan'] = 'pack';
}

if (isset($_POST['simpan'])) {
    cek_isian_produk();
    db("INSERT INTO produk (nama, rasa, harga, satuan, deskripsi, foto, aktif) VALUES (?,?,?,?,?,?,?)", "ssisssi",
       trim($_POST['nama']), trim($_POST['rasa']), (int)$_POST['harga'], trim($_POST['satuan']), trim($_POST['deskripsi']), upload_foto(), isset($_POST['aktif']) ? 1 : 0);
    selesai('Produk berhasil disimpan', 'produk.php'); exit;
}
if (isset($_POST['update'])) {
    cek_isian_produk();
    $lama = baris("SELECT foto FROM produk WHERE id=?", "i", (int)$_POST['id']);
    if (!$lama) { selesai('Produk tidak ditemukan', 'produk.php'); exit; }
    db("UPDATE produk SET nama=?, rasa=?, harga=?, satuan=?, deskripsi=?, foto=?, aktif=? WHERE id=?", "ssisssii",
       trim($_POST['nama']), trim($_POST['rasa']), (int)$_POST['harga'], trim($_POST['satuan']), trim($_POST['deskripsi']), upload_foto($lama['foto']), isset($_POST['aktif']) ? 1 : 0, (int)$_POST['id']);
    selesai('Produk berhasil diupdate', 'produk.php'); exit;
}
if (isset($_GET['hapus'])) {
    $id = (int)$_GET['hapus'];
    try {
        $r = baris("SELECT foto FROM produk WHERE id=?", "i", $id);
        db("DELETE FROM produk WHERE id=?", "i", $id);
        if ($r && $r['foto'] && is_file(__DIR__ . "/../uploads/" . basename($r['foto']))) unlink(__DIR__ . "/../uploads/" . basename($r['foto']));
        selesai('Produk Berhasil Dihapus', 'produk.php');
    } catch (mysqli_sql_exception $ex) {
        selesai('Produk sudah dipakai di transaksi. Nonaktifkan saja lewat Edit.', 'produk.php');
    }
    exit;
}
$e = isset($_GET['edit']) ? baris("SELECT * FROM produk WHERE id=?", "i", (int)$_GET['edit']) : null;
?>
<div class="panel">
    <h2><?= $e ? "Edit Produk" : "Tambah Produk" ?></h2>
    <form method="POST" enctype="multipart/form-data">
        <?php if ($e) echo "<input type='hidden' name='id' value='{$e['id']}'>"; ?>
        <div class="form-grid">
            <div><label>Nama Produk</label><input type="text" name="nama" value="<?= h($e['nama'] ?? '') ?>" required></div>
            <div><label>Rasa</label><input type="text" name="rasa" value="<?= h($e['rasa'] ?? '') ?>" required></div>
            <div><label>Harga jual</label><input type="number" name="harga" min="0" value="<?= h($e['harga'] ?? '') ?>" required></div>
            <div><label>Satuan</label><input type="text" name="satuan" value="<?= h($e['satuan'] ?? 'pack') ?>" required></div>
            <div><label>Deskripsi</label><input type="text" name="deskripsi" value="<?= h($e['deskripsi'] ?? '') ?>"></div>
            <div><label>Foto <?= $e && $e['foto'] ? "(kosongkan jika tidak diganti)" : "" ?></label><input type="file" name="foto" accept="image/*"></div>
            <div><label><input type="checkbox" name="aktif" style="width:auto" <?= !$e || $e['aktif'] ? 'checked' : '' ?>> Tampil di etalase</label></div>
        </div>
        <button type="submit" name="<?= $e ? 'update' : 'simpan' ?>" style="margin-top:14px"><?= $e ? "Ubah Data" : "Simpan Data" ?></button>
        <?php if ($e) echo "<a class='btn btn-abu' href='produk.php'>Batal</a>"; ?>
    </form>
</div>
<div class="panel">
    <h2>Daftar Produk</h2>
    <table class="tabel">
        <tr><th>No</th><th>Foto</th><th>Nama</th><th>Rasa</th><th class="kanan">Harga</th><th class="kanan">Stok</th><th>Etalase</th><th>Aksi</th></tr>
        <?php $no = 1; $q = mysqli_query($conn, "SELECT * FROM produk ORDER BY nama");
        while ($r = mysqli_fetch_assoc($q)) { ?>
        <tr><td><?= $no++ ?></td>
            <td><?= $r['foto'] ? "<img src='../uploads/" . h($r['foto']) . "' width='50'>" : "-" ?></td>
            <td><?= h($r['nama']) ?></td><td><?= h($r['rasa']) ?></td><td class="kanan"><?= rupiah($r['harga']) ?></td>
            <td class="kanan"><?= stok_produk($r['id']) ?></td>
            <td><?= $r['aktif'] ? "<span class='badge b-aman'>Tampil</span>" : "<span class='badge b-batal'>Disembunyikan</span>" ?></td>
            <td class="aksi"><a class="btn btn-kecil btn-abu" href="?edit=<?= $r['id'] ?>">Edit</a>
                <a class="btn btn-kecil btn-merah" href="?hapus=<?= $r['id'] ?>" onclick="return confirm('Yakin Hapus Data?')">Hapus</a></td></tr>
        <?php } ?>
    </table>
</div>
<?php include '_bawah.php'; ?>