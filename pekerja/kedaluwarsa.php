<?php include '_atas.php';
?><div class="panel"><h2>Kedaluwarsa dalam 30 hari atau sudah lewat</h2><?php tabel("SELECT p.nama,s.sisa,s.tgl_kadaluarsa,IF(s.tgl_kadaluarsa<CURDATE(),'Kedaluwarsa',CONCAT(DATEDIFF(s.tgl_kadaluarsa,CURDATE()),' hari lagi')) FROM stok_batch s JOIN produk p ON p.id=s.produk_id WHERE s.sisa>0 AND s.tgl_kadaluarsa<=DATE_ADD(CURDATE(),INTERVAL 30 DAY) ORDER BY s.tgl_kadaluarsa", ['Produk','Sisa','Tanggal','Status']); ?></div><?php
include '_bawah.php';
