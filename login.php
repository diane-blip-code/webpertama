<?php
include 'fungsi.php';

if (sudah_login()) {
    header("Location: " . (pekerja() ? "pekerja/dashboard.php" : "index.php"));
    exit;
}

if (isset($_POST['login'])) {
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $remember = isset($_POST['remember']);

    $u = baris("SELECT id, username, nama, role, password, gagal_login, (kunci_sampai > NOW()) terkunci, TIMESTAMPDIFF(SECOND, NOW(), kunci_sampai) sisa_kunci FROM users WHERE username = ?", "s", $username);

    if ($u && $u['terkunci']) {
        // Akun dikunci sementara setelah terlalu sering salah password (mencegah tebak-tebakan password)
        $menit = max(1, (int)ceil($u['sisa_kunci'] / 60));
        $error = "Terlalu banyak percobaan gagal. Coba lagi dalam $menit menit.";
    } elseif ($u && password_verify($password, $u['password'])) {
        session_regenerate_id(true);  // anti session fixation
        set_sesi($u);
        db("UPDATE users SET gagal_login=0, kunci_sampai=NULL WHERE id=?", "i", $u['id']);
        if (password_needs_rehash($u['password'], PASSWORD_DEFAULT))
            db("UPDATE users SET password=? WHERE id=?", "si", password_hash($password, PASSWORD_DEFAULT), $u['id']);
        if ($remember) buat_remember($u['id']);   // Remember me -> token di cookie 7 hari
        header("Location: " . ($u['role'] == 'pelanggan' ? "index.php" : "pekerja/dashboard.php"));
        exit;
    } else {
        if ($u) {
            // 5x salah berturut-turut -> akun dikunci 5 menit
            $gagal = (int)$u['gagal_login'] + 1;
            if ($gagal >= 5) db("UPDATE users SET gagal_login=0, kunci_sampai=DATE_ADD(NOW(), INTERVAL 5 MINUTE) WHERE id=?", "i", $u['id']);
            else             db("UPDATE users SET gagal_login=?, kunci_sampai=NULL WHERE id=?", "ii", $gagal, $u['id']);
        } else {
            password_verify($password, '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG');  // samakan waktu respon
        }
        $error = "Username atau password salah!";   // pesan sama, supaya username tidak bisa ditebak
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk | Kerupuk Nalar Rasa</title>
    <link rel="stylesheet" href="style_login.css">
</head>
<body>
<div class="kotak">
    <img class="logo" src="gambar/logo.png" alt="Kerupuk Nalar Rasa">
    <h2>Masuk</h2>
    <p class="sub">Kerupuk Nalar Rasa &mdash; pelanggan dan pekerja masuk lewat sini</p>

    <?php
    if (isset($_SESSION['register_success'])) {
        echo "<p class='ok'>" . h($_SESSION['register_success']) . "</p>";
        unset($_SESSION['register_success']);
    }
    if (isset($error)) echo "<p class='gagal'>" . h($error) . "</p>";
    ?>

    <form method="POST">
        <label>Username</label>
        <input type="text" name="username" value="<?= h($_POST['username'] ?? '') ?>" autocomplete="username" required>
        <label>Password</label>
        <input type="password" name="password" autocomplete="current-password" required>
        <label class="cek"><input type="checkbox" name="remember"> Remember Me</label>
        <button type="submit" name="login">Masuk</button>
    </form>
    <p class="bawah">Belum punya akun? <a href="register.php">Daftar sebagai pelanggan</a></p>
    <p class="bawah"><a href="index.php">&larr; Lihat etalase</a></p>
</div>
</body>
</html>
