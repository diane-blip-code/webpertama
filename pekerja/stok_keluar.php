<?php include '_atas.php';
if (isset($_POST['simpan'])) {
    $id = (int)$_POST['produk']; $n = (int)$_POST['jumlah']; $alasan = mb_substr(trim((string)($_POST['alasan'] ?? '')), 0, 100);
    if ($n <= 0 || $alasan === '') selesai('Gagal: jumlah dan alasan wajib diisi', 'stok_keluar.php');
    // Di dalam transaksi + kunci baris stok, supaya tidak bentrok dengan pesanan yang masuk bersamaan
    $conn->begin_transaction();
    try {
        if ($n > stok_produk($id, true)) { $conn->rollback(); selesai('Gagal: stok tidak cukup', 'stok_keluar.php'); }
        kurangi_stok($id, $n);
        db("INSERT INTO stok_keluar (tanggal,produk_id,jumlah,alasan) VALUES (CURDATE(),?,?,?)", "iis", $id, $n, $alasan);
        $conn->commit();
    } catch (Throwable $e) { $conn->rollback(); selesai('Gagal menyimpan stok keluar, coba lagi', 'stok_keluar.php'); }
    selesai('Stok keluar tersimpan', 'stok_keluar.php');
} ?>
<div class="panel"><h2>Catat Stok Keluar (di luar penjualan)</h2><form method="POST"><div class="form-grid"><div><label>Produk</label><select name="produk" required><option value="">-- pilih --</option><?php $q=mysqli_query($conn,'SELECT id,nama FROM produk ORDER BY nama'); while($o=mysqli_fetch_assoc($q)) echo "<option value='{$o['id']}'>".h($o['nama']).'</option>'; ?></select></div><div><label>Jumlah</label><input type="number" name="jumlah" required min=1></div><div><label>Alasan</label><input type="text" name="alasan" required ></div></div><p><button name="simpan">Simpan</button></p></form></div><div class="panel"><h2>Riwayat Stok Keluar Manual</h2><?php tabel("SELECT k.tanggal,p.nama,k.jumlah,k.alasan FROM stok_keluar k JOIN produk p ON p.id=k.produk_id ORDER BY k.id DESC LIMIT 50", ['Tanggal','Produk','Jumlah','Alasan']); ?></div><?php
include '_bawah.php';
