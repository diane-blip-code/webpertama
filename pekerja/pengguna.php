<?php include '_atas.php';

$ROLE_OK = ['admin', 'sales', 'gudang'];

// ---------- TAMBAH ----------
if (isset($_POST['simpan'])) {
    $username = trim($_POST['username']);
    if (baris("SELECT id FROM users WHERE username=?", "s", $username)) {
        selesai('Username sudah digunakan'); exit;
    }
    if (!preg_match('/^[A-Za-z0-9_.]{3,30}$/', $username)) { selesai('Username 3-30 karakter: huruf, angka, titik, garis bawah'); exit; }
    if (strlen($_POST['password'] ?? '') < 6) { selesai('Password minimal 6 karakter'); exit; }
    if (trim($_POST['nama'] ?? '') === '') { selesai('Nama wajib diisi'); exit; }
    $role = in_array($_POST['role'], $ROLE_OK) ? $_POST['role'] : 'sales';
    db("INSERT INTO users (username, password, nama, role) VALUES (?,?,?,?)", "ssss",
       $username, password_hash($_POST['password'], PASSWORD_DEFAULT), trim($_POST['nama']), $role);
    selesai('Akun pekerja berhasil dibuat', 'pengguna.php'); exit;
}

// ---------- UBAH ----------
if (isset($_POST['ubah'])) {
    $id       = (int)$_POST['id'];
    $username = trim($_POST['username']);
    $nama     = trim($_POST['nama']);
    $password = $_POST['password'];

    $lama = baris("SELECT id, role FROM users WHERE id=? AND role<>'pelanggan'", "i", $id);
    if (!$lama) {
        selesai('Akun tidak ditemukan', 'pengguna.php'); exit;
    }
    if (baris("SELECT id FROM users WHERE username=? AND id<>?", "si", $username, $id)) {
        selesai('Username sudah digunakan'); exit;
    }
    if ($password !== '' && strlen($password) < 6) {
        selesai('Password minimal 6 karakter'); exit;
    }

    // Peran akun sendiri tidak boleh diubah, supaya admin tidak mengunci dirinya sendiri
    $role = ($id == $_SESSION['user_login'])
        ? $lama['role']
        : (in_array($_POST['role'], $ROLE_OK) ? $_POST['role'] : $lama['role']);

    // Jangan sampai admin terakhir diturunkan perannya
    if ($lama['role'] == 'admin' && $role != 'admin') {
        $jml = baris("SELECT COUNT(*) n FROM users WHERE role='admin'")['n'];
        if ($jml <= 1) {
            selesai('Tidak bisa mengubah admin terakhir'); exit;
        }
    }

    if ($password !== '') {   // password diganti -> semua "Remember me" akun ini ikut dicabut
        db("UPDATE users SET username=?, nama=?, role=?, password=?, remember_token=NULL WHERE id=?", "ssssi",
           $username, $nama, $role, password_hash($password, PASSWORD_DEFAULT), $id);
    } else {
        db("UPDATE users SET username=?, nama=?, role=? WHERE id=?", "sssi",
           $username, $nama, $role, $id);
    }
    selesai('Data pekerja berhasil diubah', 'pengguna.php'); exit;
}

// ---------- HAPUS ----------
if (isset($_GET['hapus']) && (int)$_GET['hapus'] != $_SESSION['user_login']) {
    $hps = baris("SELECT id, role FROM users WHERE id=? AND role<>'pelanggan'", "i", (int)$_GET['hapus']);
    if (!$hps) { selesai('Akun tidak ditemukan', 'pengguna.php'); exit; }
    if ($hps['role'] == 'admin' && baris("SELECT COUNT(*) n FROM users WHERE role='admin'")['n'] <= 1) { selesai('Admin terakhir tidak bisa dihapus', 'pengguna.php'); exit; }
    try {
        db("DELETE FROM users WHERE id=?", "i", $hps['id']);
        selesai('Akun Berhasil Dihapus', 'pengguna.php');
    } catch (mysqli_sql_exception $ex) { selesai('Akun tidak bisa dihapus', 'pengguna.php'); }
    exit;
}

// ---------- MODE EDIT ----------
$edit = null;
if (isset($_GET['edit'])) {
    $edit = baris("SELECT * FROM users WHERE id=? AND role<>'pelanggan'", "i", (int)$_GET['edit']);
}
?>
<div class="panel">
<?php if ($edit) { $diri = ($edit['id'] == $_SESSION['user_login']); ?>
    <h2>Ubah Akun Pekerja</h2>
    <form method="POST">
        <input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
        <div class="form-grid">
            <div><label>Nama</label><input type="text" name="nama" value="<?= h($edit['nama']) ?>" required></div>
            <div><label>Username</label><input type="text" name="username" value="<?= h($edit['username']) ?>" required></div>
            <div><label>Password Baru</label><input type="password" name="password" minlength="6" placeholder="Kosongkan jika tidak diganti"></div>
            <div><label>Peran</label>
                <select name="role" <?= $diri ? 'disabled' : '' ?>>
                    <?php foreach ($ROLE_OK as $r) { ?>
                    <option value="<?= $r ?>" <?= $edit['role'] == $r ? 'selected' : '' ?>><?= ucfirst($r) ?></option>
                    <?php } ?>
                </select>
                <?php if ($diri) echo "<span class='kecil'>Peran akun Anda sendiri tidak bisa diubah</span>"; ?>
            </div>
        </div>
        <button type="submit" name="ubah" style="margin-top:14px">Simpan Perubahan</button>
        <a class="btn btn-kecil" href="pengguna.php" style="margin-left:8px">Batal</a>
    </form>
<?php } else { ?>
    <h2>Tambah Akun Pekerja</h2>
    <form method="POST">
        <div class="form-grid">
            <div><label>Nama</label><input type="text" name="nama" required></div>
            <div><label>Username</label><input type="text" name="username" required></div>
            <div><label>Password</label><input type="password" name="password" minlength="6" required></div>
            <div><label>Peran</label><select name="role"><option value="sales">Sales</option><option value="gudang">Gudang</option><option value="admin">Admin</option></select></div>
        </div>
        <button type="submit" name="simpan" style="margin-top:14px">Simpan Akun</button>
    </form>
<?php } ?>
</div>
<div class="panel">
    <h2>Daftar Pekerja</h2>
    <table class="tabel">
        <tr><th>No</th><th>Nama</th><th>Username</th><th>Peran</th><th>Aksi</th></tr>
        <?php $no = 1; $q = mysqli_query($conn, "SELECT * FROM users WHERE role<>'pelanggan' ORDER BY role, nama");
        while ($r = mysqli_fetch_assoc($q)) { ?>
        <tr><td><?= $no++ ?></td><td><?= h($r['nama']) ?></td><td><?= h($r['username']) ?></td>
            <td><span class="badge"><?= ucfirst($r['role']) ?></span></td>
            <td>
                <a class="btn btn-kecil" href="?edit=<?= $r['id'] ?>">Edit</a>
                <?= $r['id'] == $_SESSION['user_login'] ? "<span class='kecil'>Akun Anda</span>" : "<a class='btn btn-kecil btn-merah' href='?hapus={$r['id']}' onclick=\"return confirm('Yakin Hapus Data?')\">Hapus</a>" ?>
            </td></tr>
        <?php } ?>
    </table>
    <p class="kecil">Pelanggan terdaftar: <?= baris("SELECT COUNT(*) n FROM users WHERE role='pelanggan'")['n'] ?></p>
</div>
<?php include '_bawah.php'; ?>