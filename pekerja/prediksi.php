<?php include '_atas.php';
?><div class="panel"><h2>Prediksi Stok Habis</h2><p class="kecil">Dari rata-rata penjualan 30 hari terakhir.</p><div class="gulir"><table class="tabel"><tr><th>Produk</th><th>Stok</th><th>Terjual 30 hari</th><th>Perkiraan habis</th></tr>
<?php $q=mysqli_query($conn,"SELECT id,nama FROM produk WHERE aktif=1 ORDER BY nama"); while($p=mysqli_fetch_assoc($q)) { $s=stok_produk($p['id']);
$j=baris("SELECT COALESCE(SUM(i.jumlah),0) n FROM penjualan_item i JOIN penjualan j ON j.id=i.penjualan_id WHERE i.produk_id=? AND j.status_kirim<>'batal' AND j.tanggal>=DATE_SUB(CURDATE(),INTERVAL 30 DAY)","i",$p['id'])['n'];
$t=!$s?'Sudah habis':(!$j?'Belum ada penjualan':'± '.ceil($s*30/$j).' hari lagi');
echo '<tr><td>'.h($p['nama'])."</td><td>$s</td><td>$j</td><td>$t</td></tr>"; } ?></table></div></div><?php
include '_bawah.php';
