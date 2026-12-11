<?php
// ============================================================
// KONEKSI DATABASE  (satu-satunya file yang perlu dicek kalau error)
// Database "kerupuk_nalar" dibuat OTOMATIS dari file kerupuk_nalar.sql
// saat web dibuka pertama kali, jadi tidak perlu import lewat phpMyAdmin.
// ============================================================
$host = "localhost";    // Nama Host
$user = "root";         // Nama User (bawaan XAMPP)
$pass = "";             // Password (bawaan XAMPP kosong)
$db   = "kerupuk_nalar"; // Nama Database

// Zona waktu toko (Pekanbaru = WIB). PHP dan MySQL disamakan supaya tanggal transaksi,
// jatuh tempo, dan kedaluwarsa tidak bergeser (dulu PHP & MySQL bisa beda zona waktu).
date_default_timezone_set("Asia/Jakarta");

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    // 1) Sambung ke MySQL, buat database kalau belum ada
    $conn = mysqli_connect($host, $user, $pass);
    mysqli_query($conn, "CREATE DATABASE IF NOT EXISTS `$db` CHARACTER SET utf8mb4");
    mysqli_select_db($conn, $db);
    mysqli_set_charset($conn, "utf8mb4");
    mysqli_query($conn, "SET time_zone = '+07:00'");

    // 2) Kalau tabel belum ada (pertama kali dijalankan), isi dari file SQL
    $cek = mysqli_query($conn, "SHOW TABLES LIKE 'users'");
    if (mysqli_num_rows($cek) == 0) {
        $sql = file_get_contents(__DIR__ . "/kerupuk_nalar.sql");
        if ($sql === false) throw new Exception("File kerupuk_nalar.sql tidak ditemukan di folder aplikasi.");
        mysqli_multi_query($conn, $sql);
        // habiskan semua hasil query supaya koneksi bersih (error di tengah file akan dilempar sebagai exception)
        do { if ($r = mysqli_store_result($conn)) mysqli_free_result($r); } while (mysqli_more_results($conn) && mysqli_next_result($conn));
        mysqli_query($conn, "SET time_zone = '+07:00'");   // file SQL mengubah time_zone, kembalikan
    }
} catch (Throwable $e) {
    die("<h3>Koneksi database gagal</h3>
         <p>Pastikan <b>MySQL</b> di XAMPP sudah di-Start (tombol hijau).</p>
         <p><small>" . htmlspecialchars($e->getMessage()) . "</small></p>");
}
?>
