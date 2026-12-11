<?php
include 'fungsi.php';

// hapus token remember me di database
if (isset($_SESSION['user_login'])) {
    db("UPDATE users SET remember_token = NULL WHERE id = ?", "i", (int)$_SESSION['user_login']);
}
$_SESSION = [];
session_destroy();

// hapus cookie
setcookie("rememberUser", "", time() - 3600, "/");
setcookie(session_name(), "", time() - 3600, "/");
header("Location: login.php");
exit;
