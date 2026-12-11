<?php include '_atas.php';
pastikan_kolom_rute();
$admin_ = $_SESSION['role'] == 'admin';

$e_rute = isset($_GET['edit_rute']) ? baris("SELECT * FROM rute WHERE id=?", "i", (int)$_GET['edit_rute']) : null;

if (isset($_POST['simpan_rute'])) {
    if (!$admin_) { selesai('Hanya admin yang bisa mengubah rute', 'rute.php'); exit; }
    db("INSERT INTO rute (nama_rute, kota_tujuan, sales_id) VALUES (?,?,?)", "ssi", trim($_POST['nama_rute']), trim($_POST['kota']), $_POST['sales_id'] != "" ? (int)$_POST['sales_id'] : null);
    selesai('Rute berhasil disimpan', 'rute.php'); exit;
}
if (isset($_POST['update_rute'])) {
    if (!$admin_) { selesai('Hanya admin yang bisa mengubah rute', 'rute.php'); exit; }
    db("UPDATE rute SET nama_rute=?, kota_tujuan=?, sales_id=? WHERE id=?", "ssii", trim($_POST['nama_rute']), trim($_POST['kota']), $_POST['sales_id'] != "" ? (int)$_POST['sales_id'] : null, (int)$_POST['id']);
    selesai('Rute berhasil diupdate', 'rute.php'); exit;
}
if (isset($_GET['hapus_rute']) && $admin_) {
    // Outlet di rute ini otomatis jadi "tanpa rute" (FK ON DELETE SET NULL)
    db("DELETE FROM rute WHERE id=?", "i", (int)$_GET['hapus_rute']);
    selesai('Rute Berhasil Dihapus', 'rute.php'); exit;
}

// ===== Atur sales: per rute, atau khusus satu pengiriman =====
if ($admin_ && isset($_POST['set_sales_rute'])) {
    db("UPDATE rute SET sales_id=? WHERE id=?", "ii", $_POST['sales_id'] != "" ? (int)$_POST['sales_id'] : null, (int)$_POST['id']);
    selesai('Sales rute diperbarui', 'rute.php?detail=' . (int)$_POST['id']); exit;
}
if ($admin_ && isset($_POST['set_sales_kirim'])) {
    db("UPDATE penjualan SET sales_id=? WHERE id=? AND jenis='distribusi' AND status_kirim NOT IN ('diterima','batal')", "ii", $_POST['sales_id'] != "" ? (int)$_POST['sales_id'] : null, (int)$_POST['id']);
    selesai('Sales pengiriman diperbarui', 'rute.php?detail=' . (int)$_POST['rute']); exit;
}
$detail = $admin_ && isset($_GET['detail']) ? baris("SELECT r.*, u.nama nama_sales FROM rute r LEFT JOIN users u ON u.id=r.sales_id WHERE r.id=?", "i", (int)$_GET['detail']) : null;
function opsi_sales($pilih, $kosong) {
    global $conn;
    $o = "<option value=''>$kosong</option>";
    $q = mysqli_query($conn, "SELECT id, nama FROM users WHERE role='sales' ORDER BY nama");
    while ($s = mysqli_fetch_assoc($q)) $o .= "<option value='{$s['id']}' " . ($pilih == $s['id'] ? 'selected' : '') . ">" . h($s['nama']) . "</option>";
    return $o;
}
?>

<?php if ($detail) {   // ===== Halaman detail: rute -> kunjungan -> sales =====
    $sales_rute = (int)$detail['sales_id'];
?>
<p class="tidak-cetak"><a class="btn btn-abu" href="rute.php">&larr; Kembali ke Daftar Rute</a></p>
<div class="panel">
    <h2><?= h($detail['nama_rute']) ?> <span class="kecil">&middot; <?= h($detail['kota_tujuan']) ?></span></h2>
    <form method="POST" class="filter">
        <input type="hidden" name="id" value="<?= $detail['id'] ?>">
        <div><span class="lbl">Sales penanggung jawab rute</span>
            <select name="sales_id" onchange="this.form.submit()"><?= opsi_sales($detail['sales_id'], '-- belum ada --') ?></select></div>
        <input type="hidden" name="set_sales_rute" value="1">
    </form>
    <p class="kecil" style="margin:8px 0 0">Semua kunjungan di rute ini otomatis jadi tugas sales di atas. Bila perlu, ganti sales untuk satu pengiriman saja di daftar bawah.</p>
</div>
<?php
    $qo = db("SELECT * FROM outlet WHERE rute_id=? ORDER BY nama", "i", $detail['id']);
    if (mysqli_num_rows($qo) == 0) echo "<div class='panel'><p class='kecil'>Belum ada outlet di rute ini. Tambahkan lewat menu Data Outlet.</p></div>";
    $no = 0;
    while ($o = mysqli_fetch_assoc($qo)) { $no++; ?>
<div class="panel">
    <div class="rute-judul"><span class="rute-no"><?= $no ?></span>
        <div><b><?= h($o['nama']) ?></b><br><span class="kecil"><?= h($o['alamat']) ?><?= $o['alamat'] && $o['kota'] ? ", " : "" ?><?= h($o['kota']) ?></span></div></div>
    <?php
    $qk = db("SELECT p.*, (SELECT GROUP_CONCAT(CONCAT(pr.nama,' x',i.jumlah) SEPARATOR ', ') FROM penjualan_item i JOIN produk pr ON pr.id=i.produk_id WHERE i.penjualan_id=p.id) isi
              FROM penjualan p WHERE p.outlet_id=? AND p.jenis='distribusi'
              AND (p.status_kirim IN ('baru','diproses','dikirim') OR (p.status_kirim='diterima' AND DATE(p.tgl_antar)=CURDATE()))
              ORDER BY (p.status_kirim='diterima'), p.id", "i", $o['id']);
    if (mysqli_num_rows($qk) == 0) echo "<p class='kecil rute-kosong'>Tidak ada kunjungan / pengiriman aktif.</p>";
    while ($k = mysqli_fetch_assoc($qk)) { $selesai_ = $k['status_kirim'] == 'diterima'; ?>
    <div class="kirim-baris<?= $selesai_ ? ' kirim-selesai' : '' ?>">
        <div class="kirim-info"><b><?= h($k['kode']) ?></b> <?= badge_kirim($k['status_kirim']) ?><br>
            <span><?= h($k['isi']) ?></span><br>
            <span class="kecil"><?= rupiah($k['total']) ?><?= $selesai_ && $k['tgl_antar'] ? " &middot; diantar " . h(date("H:i", strtotime($k['tgl_antar']))) : "" ?></span></div>
        <?php if ($selesai_) { echo "<span class='kecil'>Sales: " . h(baris("SELECT nama FROM users WHERE id=?", "i", $k['sales_id'] ?: $sales_rute)['nama'] ?? '-') . "</span>"; } else { ?>
        <form method="POST" class="kirim-aksi">
            <input type="hidden" name="id" value="<?= $k['id'] ?>"><input type="hidden" name="rute" value="<?= $detail['id'] ?>"><input type="hidden" name="set_sales_kirim" value="1">
            <select name="sales_id" onchange="this.form.submit()"><?= opsi_sales($k['sales_id'], '-- ikut sales rute --') ?></select>
        </form>
        <?php } ?>
    </div>
    <?php } ?>
</div>
<?php }
    include '_bawah.php'; exit;
} ?>

<p class="tidak-cetak"><a class="btn btn-abu" href="outlet.php">Kelola Data Outlet / Agen &rarr;</a></p>

<?php if ($admin_) { ?>
<div class="panel">
    <h2><?= $e_rute ? "Edit Rute" : "Tambah Rute" ?></h2>
    <form method="POST">
        <?php if ($e_rute) echo "<input type='hidden' name='id' value='{$e_rute['id']}'>"; ?>
        <div class="form-grid">
            <div><label>Nama rute</label><input type="text" name="nama_rute" value="<?= h($e_rute['nama_rute'] ?? '') ?>" required></div>
            <div><label>Kota tujuan</label><input type="text" name="kota" value="<?= h($e_rute['kota_tujuan'] ?? '') ?>" required></div>
            <div><label>Sales penanggung jawab</label><select name="sales_id"><option value="">-- belum ada --</option>
                <?php $qs_ = mysqli_query($conn, "SELECT id, nama FROM users WHERE role='sales' ORDER BY nama");
                while ($s_ = mysqli_fetch_assoc($qs_)) echo "<option value='{$s_['id']}' " . (($e_rute['sales_id'] ?? 0) == $s_['id'] ? 'selected' : '') . ">" . h($s_['nama']) . "</option>"; ?>
            </select></div>
        </div>
        <button type="submit" name="<?= $e_rute ? 'update_rute' : 'simpan_rute' ?>" style="margin-top:14px"><?= $e_rute ? "Ubah Rute" : "Simpan Rute" ?></button>
        <?php if ($e_rute) echo "<a class='btn btn-abu' href='rute.php'>Batal</a>"; ?>
    </form>
</div>
<?php } ?>

<div class="panel" style="margin-top:20px">
    <h2>Daftar Rute</h2>
    <div class="gulir">
    <table class="tabel">
        <tr><th>Rute</th><th>Kota tujuan</th><th>Sales</th><th class="kanan">Jumlah outlet</th><?php if ($admin_) echo "<th>Aksi</th>"; ?></tr>
        <?php $q = mysqli_query($conn, "SELECT r.*, (SELECT nama FROM users WHERE id=r.sales_id) AS nama_sales, (SELECT COUNT(*) FROM outlet o WHERE o.rute_id=r.id) AS n_outlet FROM rute r " . ($admin_ ? "" : "WHERE r.sales_id=" . (int)$_SESSION['user_login']) . " ORDER BY r.nama_rute");
        if (mysqli_num_rows($q) == 0) echo "<tr><td colspan='5'>" . ($admin_ ? "Belum ada rute" : "Belum ada rute untuk akunmu. Minta admin menugaskan rute.") . "</td></tr>";
        while ($r = mysqli_fetch_assoc($q)) { ?>
        <tr><td><b><?= h($r['nama_rute']) ?></b></td>
            <td><?= h($r['kota_tujuan']) ?></td>
            <td><?= $r['nama_sales'] ? h($r['nama_sales']) : "<span class='kecil'>- belum ada -</span>" ?></td>
            <td class="kanan"><?= (int)$r['n_outlet'] ?></td>
            <?php if ($admin_) { ?><td class="aksi"><a class="btn btn-kecil" href="?detail=<?= $r['id'] ?>">Kunjungan</a>
                <a class="btn btn-kecil btn-abu" href="?edit_rute=<?= $r['id'] ?>">Edit</a>
                <a class="btn btn-kecil btn-merah" href="?hapus_rute=<?= $r['id'] ?>" onclick="return confirm('Yakin Hapus Data?')">Hapus</a></td><?php } ?></tr>
        <?php } ?>
    </table>
    </div>
</div>
<?php include '_bawah.php'; ?>