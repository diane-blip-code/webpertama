<?php include '_atas.php';
pastikan_kolom_bukti();

// Setelah barang siap, gudang mengubah status menjadi Dikirim dan mengisi resi bila tersedia.
if (isset($_POST['kirim'])) {
    $id = (int)($_POST['id'] ?? 0);
    $resi = trim($_POST['resi'] ?? '');
    $p = baris("SELECT id, jenis, total, terbayar FROM penjualan WHERE id=? AND status_kirim='diproses'", "i", $id);
    if (!$p) selesai('Pesanan tidak ditemukan atau bukan dalam tahap persiapan.', 'persiapan.php');
    if ($p['jenis'] === 'etalase' && (int)$p['terbayar'] < (int)$p['total'])
        selesai('Pesanan online harus lunas sebelum dikirim.', 'persiapan.php');
    $hasil = ubah_status_pesanan($id, 'dikirim', $resi, $p['jenis']);
    selesai($hasil === true ? 'Pesanan berhasil ditandai Dikirim.' : $hasil, 'persiapan.php');
}

$q = db("SELECT j.id,j.kode,j.tujuan_nama,j.tujuan_hp,j.tujuan_alamat,j.tujuan_kota,j.ekspedisi,j.luar_kota,j.resi,j.jenis,j.total,j.terbayar,
        GROUP_CONCAT(CONCAT(p.nama,' x',i.jumlah) SEPARATOR ', ') isi
        FROM penjualan j JOIN penjualan_item i ON i.penjualan_id=j.id
        JOIN produk p ON p.id=i.produk_id
        WHERE j.status_kirim='diproses'
        GROUP BY j.id ORDER BY j.id");
?>
<div class="panel">
    <h2>Persiapan Pesanan</h2>
    <p class="kecil">Gudang menyiapkan barang yang sudah lunas (untuk pesanan online). Setelah siap, isi nomor resi jika ada lalu tandai Dikirim.</p>
    <div class="gulir"><table class="tabel">
        <tr><th>Kode</th><th>Penerima &amp; Alamat</th><th>Barang</th><th>Pengiriman</th><th>Aksi</th></tr>
        <?php $ada = false; while ($r = mysqli_fetch_assoc($q)) { $ada = true; ?>
        <tr>
            <td><?= h($r['kode']) ?><br><span class="kecil"><?= $r['jenis'] === 'etalase' ? 'Online' : 'Distribusi' ?></span></td>
            <td><b><?= h($r['tujuan_nama']) ?></b><br><span class="kecil"><?= h($r['tujuan_hp']) ?><br><?= h($r['tujuan_alamat']) ?>, <?= h($r['tujuan_kota']) ?></span></td>
            <td><?= h($r['isi']) ?></td>
            <td><?= h($r['ekspedisi'] ?: 'Kurir toko') ?><?= $r['luar_kota'] ? '<br><span class="kecil">Luar kota</span>' : '' ?></td>
            <td>
                <form method="POST" class="aksi">
                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                    <input type="text" name="resi" value="<?= h($r['resi']) ?>" placeholder="No. resi (jika ada)" size="15">
                    <button type="submit" name="kirim" class="btn-kecil" onclick="return confirm('Pesanan sudah siap dan akan dikirim?')">Tandai Dikirim</button>
                </form>
            </td>
        </tr>
        <?php } if (!$ada) echo '<tr><td colspan="5">Belum ada pesanan yang perlu disiapkan.</td></tr>'; ?>
    </table></div>
</div>
<?php include '_bawah.php'; ?>
