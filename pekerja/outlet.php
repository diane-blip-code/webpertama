<?php include '_atas.php';

$e_out = isset($_GET['edit_outlet']) ? baris("SELECT * FROM outlet WHERE id=?", "i", (int)$_GET['edit_outlet']) : null;
$id_atau_null = fn($v) => $v != "" ? (int)$v : null;

if (isset($_POST['simpan_outlet'])) {
    db("INSERT INTO outlet (nama, alamat, kota, rute_id) VALUES (?,?,?,?)", "sssi",
       trim($_POST['nama']), trim($_POST['alamat']), trim($_POST['kota']), $id_atau_null($_POST['rute_id']));
    selesai('Outlet berhasil disimpan', 'outlet.php'); exit;
}
if (isset($_POST['update_outlet'])) {
    db("UPDATE outlet SET nama=?, alamat=?, kota=?, rute_id=? WHERE id=?", "sssii",
       trim($_POST['nama']), trim($_POST['alamat']), trim($_POST['kota']), $id_atau_null($_POST['rute_id']), (int)$_POST['id']);
    selesai('Outlet berhasil diupdate', 'outlet.php'); exit;
}
if (isset($_GET['hapus_outlet'])) {
    try {
        db("DELETE FROM outlet WHERE id=?", "i", (int)$_GET['hapus_outlet']);
        selesai('Outlet Berhasil Dihapus', 'outlet.php');
    } catch (mysqli_sql_exception $ex) { selesai('Outlet tidak bisa dihapus', 'outlet.php'); }
    exit;
}

$cari = trim($_GET['cari'] ?? "");
$l = "%$cari%";

$opt_rute = "<option value=''>-- tanpa rute --</option>";
$q = mysqli_query($conn, "SELECT id, nama_rute FROM rute ORDER BY nama_rute");
while ($r = mysqli_fetch_assoc($q)) $opt_rute .= "<option value='{$r['id']}' " . (($e_out['rute_id'] ?? 0) == $r['id'] ? 'selected' : '') . ">" . h($r['nama_rute']) . "</option>";
?>

<div class="panel">
    <h2><?= $e_out ? "Edit Outlet" : "Tambah Outlet / Agen" ?></h2>
    <form method="POST">
        <?php if ($e_out) echo "<input type='hidden' name='id' value='{$e_out['id']}'>"; ?>
        <div class="form-grid">
            <div><label>Nama outlet</label><input type="text" name="nama" value="<?= h($e_out['nama'] ?? '') ?>" required></div>
            <div><label>Alamat</label><input type="text" name="alamat" value="<?= h($e_out['alamat'] ?? '') ?>"></div>
            <div><label>Kota</label><input type="text" name="kota" value="<?= h($e_out['kota'] ?? '') ?>" required></div>
            <div><label>Rute</label><select name="rute_id"><?= $opt_rute ?></select></div>
        </div>
        <button type="submit" name="<?= $e_out ? 'update_outlet' : 'simpan_outlet' ?>" style="margin-top:14px"><?= $e_out ? "Ubah Outlet" : "Simpan Outlet" ?></button>
        <?php if ($e_out) echo "<a class='btn btn-abu' href='outlet.php'>Batal</a>"; ?>
    </form>
</div>

<div class="panel" style="margin-top:20px">
    <h2>Daftar Outlet</h2>
    <form method="GET" class="filter tidak-cetak">
        <div style="flex:1"><span class="lbl">Cari</span><input type="text" name="cari" value="<?= h($cari) ?>" placeholder="nama / alamat / kota / rute" style="width:100%"></div>
        <button type="submit">Cari</button>
        <?php if ($cari != "") { ?><a class="btn btn-abu" href="outlet.php">Reset</a><?php } ?>
    </form>
    <div class="gulir">
    <table class="tabel">
        <tr><th>Outlet</th><th>Alamat</th><th>Kota</th><th>Rute</th><th>Aksi</th></tr>
        <?php $q = db("SELECT o.*, r.nama_rute FROM outlet o LEFT JOIN rute r ON r.id=o.rute_id
                       WHERE o.nama LIKE ? OR o.alamat LIKE ? OR o.kota LIKE ? OR r.nama_rute LIKE ?
                       ORDER BY o.nama", "ssss", $l, $l, $l, $l);
        if (mysqli_num_rows($q) == 0) echo "<tr><td colspan='5'>" . ($cari != "" ? "Outlet tidak ditemukan" : "Belum ada outlet") . "</td></tr>";
        while ($o = mysqli_fetch_assoc($q)) { ?>
        <tr><td><b><?= h($o['nama']) ?></b></td>
            <td><?= h($o['alamat']) ?></td>
            <td><?= h($o['kota']) ?></td>
            <td><?= $o['nama_rute'] ? h($o['nama_rute']) : "<span class='kecil'>- belum ada rute -</span>" ?></td>
            <td class="aksi"><a class="btn btn-kecil btn-abu" href="?edit_outlet=<?= $o['id'] ?>">Edit</a>
                <a class="btn btn-kecil btn-merah" href="?hapus_outlet=<?= $o['id'] ?>" onclick="return confirm('Yakin Hapus Data?')">Hapus</a></td></tr>
        <?php } ?>
    </table>
    </div>
</div>
<?php include '_bawah.php'; ?>