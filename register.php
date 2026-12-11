<?php
include 'fungsi.php';

if (isset($_POST['register'])) {
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $nama     = trim((string)($_POST['nama'] ?? ''));

    if ($username == "" || $password == "" || $nama == "") {
        $error = "Nama, Username dan Password Wajib Diisi!";
    } elseif (!preg_match('/^[A-Za-z0-9_.]{3,30}$/', $username)) {
        $error = "Username 3-30 karakter, hanya huruf, angka, titik, atau garis bawah.";
    } elseif (strlen($password) < 6) {
        $error = "Password minimal 6 karakter.";
    } elseif (mb_strlen($nama) > 100) {
        $error = "Nama terlalu panjang.";
    } else {
        // Cek apakah username sudah ada
        $cek = baris("SELECT id FROM users WHERE username = ?", "s", $username);
        if ($cek) {
            $error = "Username sudah digunakan";
        } else {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            // Pendaftaran publik selalu menjadi pelanggan
            db("INSERT INTO users (username, password, nama, role) VALUES (?, ?, ?, 'pelanggan')", "sss", $username, $hashed, $nama);
            $_SESSION['register_success'] = "Akun berhasil dibuat, silakan login.";
            header("Location: login.php");
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar | Kerupuk Nalar Rasa</title>
    <link rel="stylesheet" href="style_login.css">
</head>
<body>
<div class="kotak">
    <img class="logo" src="gambar/logo.png" alt="Kerupuk Nalar Rasa">
    <h2>Daftar Pelanggan</h2>
    <p class="sub">Buat akun untuk memesan kerupuk dan memantau pesanan.</p>
    <?php if (isset($error)) echo "<p class='gagal'>" . h($error) . "</p>"; ?>
    <form method="POST">
        <label>Nama Lengkap</label>
        <input type="text" name="nama" value="<?= h($_POST['nama'] ?? '') ?>" maxlength="100" required>
        <label>Username</label>
        <input type="text" name="username" value="<?= h($_POST['username'] ?? '') ?>" pattern="[A-Za-z0-9_.]{3,30}" title="3-30 karakter: huruf, angka, titik, garis bawah" autocomplete="username" required>
        <label>Password</label>
        <input type="password" name="password" required minlength="6">
        <button type="submit" name="register">Daftar</button>
    </form>
    <p class="bawah">Sudah punya akun? <a href="login.php">Masuk</a></p>
</div>
</body>
</html>
