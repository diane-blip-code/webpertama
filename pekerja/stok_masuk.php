<?php include '_atas.php';
if (isset($_POST['simpan'])) {
    $n = (int)$_POST['jumlah']; $pid = (int)$_POST['produk']; $exp = $_POST['exp'] ?? '';
    if ($n <= 0 || !baris("SELECT id FROM produk WHERE id=?", "i", $pid) || !tanggal_valid($exp) || $exp <= date('Y-m-d'))
        selesai('Gagal: produk, jumlah, atau tanggal kedaluwarsa tidak valid', 'stok_masuk.php');
    db("INSERT INTO stok_batch (produk_id,tgl_masuk,tgl_kadaluarsa,jumlah_masuk,sisa) VALUES (?,CURDATE(),?,?,?)", "isii", $pid, $exp, $n, $n);
    selesai('Stok masuk tersimpan', 'stok_masuk.php');
} ?>
<div class="panel"><h2>Catat Stok Masuk</h2><form method="POST"><div class="form-grid"><div><label>Produk</label><select name="produk" required><option value="">-- pilih --</option><?php $q=mysqli_query($conn,'SELECT id,nama FROM produk ORDER BY nama'); while($o=mysqli_fetch_assoc($q)) echo "<option value='{$o['id']}'>".h($o['nama']).'</option>'; ?></select></div><div><label>Jumlah</label><input type="number" name="jumlah" required min=1></div><div><label>Kedaluwarsa</label><input type="date" name="exp" required ></div></div><p><button name="simpan">Simpan</button></p></form></div><div class="panel"><h2>Stok Masuk Terakhir</h2><?php tabel("SELECT s.tgl_masuk,p.nama,s.jumlah_masuk,s.tgl_kadaluarsa FROM stok_batch s JOIN produk p ON p.id=s.produk_id ORDER BY s.id DESC LIMIT 50", ['Tanggal','Produk','Jumlah','Kedaluwarsa']); ?></div><?php
include '_bawah.php';
