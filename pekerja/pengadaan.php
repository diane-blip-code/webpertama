<?php include '_atas.php';
if (isset($_POST['simpan'])) {
    $barang = mb_substr(trim((string)($_POST['barang'] ?? '')), 0, 100); $jml = mb_substr(trim((string)($_POST['jumlah'] ?? '')), 0, 30);
    if ($barang === '' || $jml === '' || !baris("SELECT id FROM pemasok WHERE id=?", "i", (int)$_POST['pemasok'])) selesai('Pemasok, barang, dan jumlah wajib diisi', 'pengadaan.php');
    db("INSERT INTO pengadaan (tanggal,pemasok_id,barang,jumlah) VALUES (CURDATE(),?,?,?)","iss",(int)$_POST['pemasok'],$barang,$jml);
    selesai('Pengadaan tersimpan', 'pengadaan.php');   // redirect: refresh halaman tidak menyimpan dobel
}
if (isset($_POST['terima'])) {
    db("UPDATE pengadaan SET status='diterima' WHERE id=?","i",(int)$_POST['terima']);
    selesai('Pengadaan ditandai diterima', 'pengadaan.php');
} ?>
<div class="panel"><h2>Pesan Barang ke Pemasok</h2><form method="POST"><div class="form-grid"><div><label>Pemasok</label><select name="pemasok" required><option value="">-- pilih --</option><?php $q=mysqli_query($conn,'SELECT id,nama FROM pemasok ORDER BY nama'); while($o=mysqli_fetch_assoc($q)) echo "<option value='{$o['id']}'>".h($o['nama']).'</option>'; ?></select></div><div><label>Nama barang</label><input type="text" name="barang" required ></div><div><label>Jumlah (mis. 10 kg)</label><input type="text" name="jumlah" required ></div></div><p><button name="simpan">Simpan</button></p></form></div><div class="panel"><h2>Daftar Pengadaan</h2><div class="gulir"><table class="tabel"><tr><th>Tanggal</th><th>Pemasok</th><th>Barang</th><th>Jumlah</th><th>Status</th></tr>
<?php $q=mysqli_query($conn,"SELECT g.*,m.nama FROM pengadaan g LEFT JOIN pemasok m ON m.id=g.pemasok_id ORDER BY g.id DESC"); while($r=mysqli_fetch_assoc($q)) { ?>
<tr><td><?= tgl($r['tanggal']) ?></td><td><?= h($r['nama']) ?></td><td><?= h($r['barang']) ?></td><td><?= h($r['jumlah']) ?></td><td><?php if($r['status']=='dipesan'){ ?><form method="POST"><button name="terima" value="<?= $r['id'] ?>">Tandai diterima</button></form><?php } else echo 'Diterima'; ?></td></tr>
<?php } ?></table></div></div><?php
include '_bawah.php';
