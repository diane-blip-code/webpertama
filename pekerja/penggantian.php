<?php include '_atas.php';

$ALASAN = ["rusak" => "Rusak / remuk", "kadaluarsa" => "Kadaluarsa", "salah_kirim" => "Salah kirim"];

// ===== Ajukan penggantian =====
if (isset($_POST['simpan'])) {
    $pj = trim($_POST['kode']) != "" ? baris("SELECT id FROM penjualan WHERE kode=?", "s", trim($_POST['kode'])) : null;
    if (trim($_POST['kode']) != "" && !$pj) {
        selesai('Kode transaksi tidak ditemukan'); exit;
    }
    if (!isset($ALASAN[$_POST['alasan'] ?? ''])) { selesai('Alasan tidak valid'); exit; }
    if ((int)$_POST['jumlah'] <= 0) { selesai('Jumlah harus lebih dari 0'); exit; }
    if (!tanggal_valid($_POST['tanggal'] ?? '') || $_POST['tanggal'] > date('Y-m-d')) { selesai('Tanggal tidak valid'); exit; }
    if (!baris("SELECT id FROM produk WHERE id=?", "i", (int)$_POST['produk_id'])) { selesai('Pilih produk'); exit; }
    db("INSERT INTO penggantian (tanggal, penjualan_id, produk_id, jumlah, alasan, catatan) VALUES (?,?,?,?,?,?)", "siiiss",
       $_POST['tanggal'], $pj ? $pj['id'] : null, (int)$_POST['produk_id'], (int)$_POST['jumlah'], $_POST['alasan'], mb_substr(trim((string)($_POST['catatan'] ?? '')), 0, 200));
    selesai('Pengajuan penggantian disimpan', 'penggantian.php'); exit;
}

// ===== Ubah status. Saat "selesai", produk pengganti keluar dari stok (FIFO) =====
if (isset($_POST['ubah'])) {
    // Persetujuan & penyelesaian hanya oleh admin / gudang (sales cukup mengajukan)
    if (!in_array($_SESSION['role'], ['admin', 'gudang'])) { selesai('Hanya admin atau gudang yang bisa mengubah status', 'penggantian.php'); exit; }
    $id = (int)$_POST['id']; $baru = $_POST['status'] ?? '';
    if (!in_array($baru, ['diajukan', 'disetujui', 'selesai', 'ditolak'], true)) { selesai('Status tidak valid', 'penggantian.php'); exit; }
    $conn->begin_transaction();
    try {
        $g = baris("SELECT * FROM penggantian WHERE id=? FOR UPDATE", "i", $id);
        if ($g && $g['status'] != 'selesai') {
            if ($baru == 'selesai') {
                if (stok_produk($g['produk_id'], true) < $g['jumlah']) {
                    $conn->rollback(); selesai('Stok produk pengganti tidak cukup', 'penggantian.php'); exit;
                }
                kurangi_stok($g['produk_id'], $g['jumlah']);
            }
            db("UPDATE penggantian SET status=? WHERE id=?", "si", $baru, $id);
        }
        $conn->commit();
    } catch (Throwable $e) { $conn->rollback(); selesai('Gagal memperbarui status, coba lagi', 'penggantian.php'); exit; }
    selesai('Status penggantian diperbarui', 'penggantian.php'); exit;
}
if (isset($_GET['hapus'])) {
    db("DELETE FROM penggantian WHERE id=? AND status<>'selesai'", "i", (int)$_GET['hapus']);
    selesai('Data Berhasil Dihapus', 'penggantian.php'); exit;
}
?>
<div class="panel">
    <h2>Ajukan Penggantian Produk</h2>
    <form method="POST">
        <div class="form-grid">
            <div><label>Tanggal</label><input type="date" name="tanggal" value="<?= date("Y-m-d") ?>" required></div>
            <div><label>Kode transaksi asal (opsional)</label><input type="text" name="kode" placeholder="INV..."></div>
            <div><label>Produk</label><select name="produk_id" required><option value="">-- pilih --</option>
                <?php $q = mysqli_query($conn, "SELECT id, nama FROM produk ORDER BY nama");
                while ($p = mysqli_fetch_assoc($q)) echo "<option value='{$p['id']}'>" . h($p['nama']) . "</option>"; ?></select></div>
            <div><label>Jumlah diganti</label><input type="number" name="jumlah" min="1" required></div>
            <div><label>Alasan</label><select name="alasan"><?php foreach ($ALASAN as $k => $v) echo "<option value='$k'>$v</option>"; ?></select></div>
            <div><label>Catatan</label><input type="text" name="catatan"></div>
        </div>
        <button type="submit" name="simpan" style="margin-top:14px">Simpan Pengajuan</button>
    </form>
</div>
<div class="panel">
    <h2>Daftar Penggantian Produk</h2>
    <div class="gulir">
    <table class="tabel">
        <tr><th>Tanggal</th><th>Transaksi</th><th>Produk</th><th class="kanan">Jumlah</th><th>Alasan</th><th>Catatan</th><th>Status</th><th>Aksi</th></tr>
        <?php $q = mysqli_query($conn, "SELECT g.*, pr.nama produk, p.kode FROM penggantian g JOIN produk pr ON pr.id=g.produk_id
                                        LEFT JOIN penjualan p ON p.id=g.penjualan_id ORDER BY g.id DESC LIMIT 50");
        while ($r = mysqli_fetch_assoc($q)) { ?>
        <tr><td><?= tgl($r['tanggal']) ?></td><td><?= h($r['kode'] ?: '-') ?></td><td><?= h($r['produk']) ?></td>
            <td class="kanan"><?= $r['jumlah'] ?></td><td><?= $ALASAN[$r['alasan']] ?></td><td><?= h($r['catatan']) ?></td>
            <td><span class="badge b-<?= $r['status'] ?>"><?= ucfirst($r['status']) ?></span></td>
            <td>
                <?php if ($r['status'] != 'selesai') { ?>
                <form method="POST" class="aksi">
                    <input type="hidden" name="id" value="<?= $r['id'] ?>">
                    <select name="status">
                        <?php foreach (['diajukan', 'disetujui', 'selesai', 'ditolak'] as $s) echo "<option value='$s' " . ($r['status'] == $s ? 'selected' : '') . ">" . ucfirst($s) . "</option>"; ?>
                    </select>
                    <button type="submit" name="ubah" class="btn-kecil">Simpan</button>
                    <a class="btn btn-kecil btn-merah" href="?hapus=<?= $r['id'] ?>" onclick="return confirm('Yakin Hapus Data?')">Hapus</a>
                </form>
                <?php } else echo "<span class='kecil'>Stok sudah dipotong</span>"; ?>
            </td></tr>
        <?php } ?>
    </table>
    </div>
</div>
<?php include '_bawah.php'; ?>