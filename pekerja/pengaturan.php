<?php include '_atas.php';

// ===== Ganti password akun yang sedang login =====
if (isset($_POST['ganti_password'])) {
    $u = baris("SELECT password FROM users WHERE id=?", "i", $_SESSION['user_login']);
    $lama = $_POST['password_lama']; $baru = $_POST['password_baru']; $ulang = $_POST['password_ulang'];
    if (!$u || !password_verify($lama, $u['password'])) {
        selesai('Password lama salah'); exit;
    }
    if (strlen($baru) < 6) { selesai('Password baru minimal 6 karakter'); exit; }
    if ($baru !== $ulang)  { selesai('Konfirmasi password tidak sama'); exit; }
    db("UPDATE users SET password=?, remember_token=NULL WHERE id=?", "si", password_hash($baru, PASSWORD_DEFAULT), $_SESSION['user_login']);
    session_regenerate_id(true);
    selesai('Password berhasil diganti', 'pengaturan.php'); exit;
}

$akun = baris("SELECT username, nama, role FROM users WHERE id=?", "i", $_SESSION['user_login']);
$jml = [
    'Akun pekerja' => baris("SELECT COUNT(*) n FROM users WHERE role<>'pelanggan'")['n'],
    'Pelanggan'    => baris("SELECT COUNT(*) n FROM users WHERE role='pelanggan'")['n'],
    'Produk'       => baris("SELECT COUNT(*) n FROM produk")['n'],
    'Transaksi'    => baris("SELECT COUNT(*) n FROM penjualan")['n'],
];
?>
<div class="baris-2">
    <div class="panel">
        <h2>Akun Saya</h2>
        <table class="tabel">
            <tr><th>Nama</th><td><?= h($akun['nama']) ?></td></tr>
            <tr><th>Username</th><td><?= h($akun['username']) ?></td></tr>
            <tr><th>Peran</th><td><span class="badge"><?= h(ucfirst($akun['role'])) ?></span></td></tr>
        </table>
        <h2 style="margin-top:20px">Ganti Password</h2>
        <form method="POST">
            <div class="form-grid">
                <div><label>Password Lama</label><input type="password" name="password_lama" required></div>
                <div><label>Password Baru</label><input type="password" name="password_baru" minlength="6" required></div>
                <div><label>Ulangi Password Baru</label><input type="password" name="password_ulang" minlength="6" required></div>
            </div>
            <button type="submit" name="ganti_password" style="margin-top:14px">Simpan Password</button>
        </form>
    </div>

    <div class="panel">
        <h2>Informasi Toko</h2>
        <table class="tabel">
            <tr><th>Nama toko</th><td><?= h(NAMA_TOKO) ?></td></tr>
            <tr><th>Bank</th><td><?= h(BANK_NAMA) ?></td></tr>
            <tr><th>No. rekening</th><td><?= h(BANK_REK) ?></td></tr>
            <tr><th>Atas nama</th><td><?= h(BANK_ATAS) ?></td></tr>
            <tr><th>WhatsApp toko</th><td><?= WA_TOKO !== "" ? h(WA_TOKO) : "<span class='kecil'>Belum diisi</span>" ?></td></tr>
        </table>
        <p class="kecil">Untuk mengubah data toko di atas, edit bagian "Pengaturan toko" di awal file <code>fungsi.php</code>.</p>

        <h2 style="margin-top:20px">Informasi Sistem</h2>
        <table class="tabel">
            <tr><th>Versi PHP</th><td><?= h(PHP_VERSION) ?></td></tr>
            <tr><th>Versi database</th><td><?= h(mysqli_get_server_info($conn)) ?></td></tr>
            <?php foreach ($jml as $k => $v) echo "<tr><th>" . h($k) . "</th><td>" . (int)$v . "</td></tr>"; ?>
        </table>
    </div>
</div>
<?php include '_bawah.php'; ?>