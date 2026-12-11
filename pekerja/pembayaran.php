
<?php
include '_atas.php';

pastikan_kolom_bukti();

// =====================================================
// PERSIAPAN DATABASE
// =====================================================

// Penanda siapa yang menerima uang dari outlet.
$cek_kolom_penerima = mysqli_query(
    $conn,
    "SHOW COLUMNS FROM pembayaran LIKE 'diterima_oleh_sales_id'"
);

if ($cek_kolom_penerima && mysqli_num_rows($cek_kolom_penerima) === 0) {
    mysqli_query($conn, "
        ALTER TABLE pembayaran
        ADD COLUMN diterima_oleh_sales_id INT NULL AFTER catatan,
        ADD KEY idx_pembayaran_sales_penerima (diterima_oleh_sales_id)
    ");
}

// Tabel setoran sales.
mysqli_query($conn, "
    CREATE TABLE IF NOT EXISTS setoran_sales (
        id INT AUTO_INCREMENT PRIMARY KEY,
        sales_id INT NOT NULL,
        tanggal DATE NOT NULL,
        jumlah INT NOT NULL,
        metode ENUM('tunai','transfer','qris') NOT NULL DEFAULT 'tunai',
        catatan VARCHAR(200) NULL,
        admin_id INT NOT NULL,
        dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_setoran_sales_tanggal (sales_id, tanggal)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

mysqli_query($conn, "
    CREATE TABLE IF NOT EXISTS setoran_sales_config (
        id TINYINT PRIMARY KEY,
        mulai_tracking DATE NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

mysqli_query($conn, "
    INSERT IGNORE INTO setoran_sales_config (id, mulai_tracking)
    VALUES (1, CURDATE())
");

$cfg = baris("SELECT mulai_tracking FROM setoran_sales_config WHERE id=1");

$mulai_tracking = $cfg['mulai_tracking'] ?? date('Y-m-d');


// =====================================================
// BAGIAN ADMIN
// =====================================================

if ($_SESSION['role'] === 'admin') {

    // -------------------------------------------------
    // VERIFIKASI PEMBAYARAN ONLINE
    // -------------------------------------------------

    if (isset($_POST['verifikasi_online'])) {

        $id_online = (int)($_POST['penjualan_id'] ?? 0);
        $tanggal_online = $_POST['tanggal_bayar'] ?? date('Y-m-d');
        $jumlah_online = (int)($_POST['jumlah_bayar'] ?? 0);

        $pesanan_online = baris("
            SELECT id,total,terbayar,jenis,status_kirim,bukti_bayar
            FROM penjualan
            WHERE id=?
            FOR UPDATE
        ", "i", $id_online);

        if (!$pesanan_online || $pesanan_online['jenis'] !== 'etalase') {
            selesai('Pesanan online tidak ditemukan.', 'pembayaran.php');
        }

        if (empty($pesanan_online['bukti_bayar'])) {
            selesai('Pelanggan belum mengunggah bukti transfer.', 'pembayaran.php');
        }

        if ($pesanan_online['status_kirim'] === 'batal') {
            selesai('Pesanan sudah dibatalkan.', 'pembayaran.php');
        }

        if (!tanggal_valid($tanggal_online) || $tanggal_online > date('Y-m-d')) {
            selesai('Tanggal pembayaran tidak valid.', 'pembayaran.php');
        }

        $sisa_online = (int)$pesanan_online['total'] - (int)$pesanan_online['terbayar'];

        if ($jumlah_online <= 0 || $jumlah_online > $sisa_online) {
            selesai('Nominal pembayaran tidak valid atau melebihi sisa tagihan.', 'pembayaran.php');
        }

        $hasil_online = catat_pembayaran(
            $id_online,
            $tanggal_online,
            $jumlah_online,
            'transfer',
            'Verifikasi bukti transfer online oleh admin'
        );

        selesai(
            $hasil_online === true
                ? 'Pembayaran online berhasil diverifikasi.'
                : $hasil_online,
            'pembayaran.php'
        );
    }


    // -------------------------------------------------
    // PEMBAYARAN ONLINE MENUNGGU VERIFIKASI
    // -------------------------------------------------

    $online_belum_verifikasi = db("
        SELECT
            p.id,
            p.kode,
            p.tanggal,
            p.total,
            p.terbayar,
            p.bukti_bayar,
            p.bukti_waktu,
            p.tujuan_nama,
            COALESCE(u.nama,p.tujuan_nama,'-') pelanggan
        FROM penjualan p
        LEFT JOIN users u ON u.id=p.pelanggan_id
        WHERE p.jenis='etalase'
        AND p.status_kirim<>'batal'
        AND p.bukti_bayar IS NOT NULL
        AND p.total>p.terbayar
        ORDER BY p.bukti_waktu DESC,p.id DESC
        LIMIT 50
    ");


    // -------------------------------------------------
    // CATAT SETORAN DARI SALES
    // -------------------------------------------------

    if (isset($_POST['terima_setoran'])) {

        $sid = (int)($_POST['sales_id'] ?? 0);
        $tanggal = $_POST['tanggal'] ?? date('Y-m-d');
        $jumlah = (int)($_POST['jumlah'] ?? 0);
        $metode = $_POST['metode'] ?? 'tunai';

        $catatan = mb_substr(
            trim((string)($_POST['catatan'] ?? '')),
            0,
            200
        );

        $sales = baris("
            SELECT id
            FROM users
            WHERE id=? AND role='sales'
        ", "i", $sid);

        if (!$sales) {
            selesai('Pilih akun sales yang valid.', 'pembayaran.php');
        }

        if (!tanggal_valid($tanggal) || $tanggal > date('Y-m-d')) {
            selesai('Tanggal setoran tidak valid.', 'pembayaran.php');
        }

        if ($jumlah <= 0 || !in_array($metode, METODE_BAYAR, true)) {
            selesai('Nominal atau metode setoran tidak valid.', 'pembayaran.php');
        }

        $terkumpul = (int)(
            baris("
                SELECT COALESCE(SUM(b.jumlah),0) n
                FROM pembayaran b
                JOIN penjualan p ON p.id=b.penjualan_id
                WHERE p.jenis='distribusi'
                AND p.sales_id=?
                AND b.diterima_oleh_sales_id=?
                AND p.status_kirim<>'batal'
                AND b.tanggal>=?
            ", "iis", $sid, $sid, $mulai_tracking)['n'] ?? 0
        );

        $sudah_setor = (int)(
            baris("
                SELECT COALESCE(SUM(jumlah),0) n
                FROM setoran_sales
                WHERE sales_id=?
            ", "i", $sid)['n'] ?? 0
        );

        $sisa_setor = max(0, $terkumpul - $sudah_setor);

        if ($jumlah > $sisa_setor) {
            selesai(
                'Nominal melebihi uang yang tercatat diterima sales. Sisa yang dapat disetor: ' . rupiah($sisa_setor),
                'pembayaran.php'
            );
        }

        db("
            INSERT INTO setoran_sales
            (sales_id,tanggal,jumlah,metode,catatan,admin_id)
            VALUES (?,?,?,?,?,?)
        ", "isissi",
            $sid,
            $tanggal,
            $jumlah,
            $metode,
            $catatan,
            (int)$_SESSION['user_login']
        );

        selesai(
            'Setoran sales berhasil dicatat sebagai diterima admin.',
            'pembayaran.php'
        );
    }


    // -------------------------------------------------
    // DATA SALES
    // -------------------------------------------------

    $cari = trim($_GET['cari'] ?? '');
    $like = '%' . $cari . '%';

    $sales_rows = db("
        SELECT
            u.id,
            u.nama,

            COALESCE((
                SELECT SUM(b.jumlah)
                FROM pembayaran b
                JOIN penjualan p ON p.id=b.penjualan_id
                WHERE p.jenis='distribusi'
                AND p.sales_id=u.id
                AND b.diterima_oleh_sales_id=u.id
                AND p.status_kirim<>'batal'
                AND b.tanggal>=?
            ),0) terkumpul,

            COALESCE((
                SELECT SUM(s.jumlah)
                FROM setoran_sales s
                WHERE s.sales_id=u.id
            ),0) disetor

        FROM users u
        WHERE u.role='sales'
        ORDER BY u.nama
    ", "s", $mulai_tracking);


    // -------------------------------------------------
    // RIWAYAT PEMBAYARAN ADMIN
    // -------------------------------------------------

    $riwayat_setoran = db("
        SELECT
            s.*,
            u.nama sales_nama,
            a.nama admin_nama
        FROM setoran_sales s
        JOIN users u ON u.id=s.sales_id
        LEFT JOIN users a ON a.id=s.admin_id
        ORDER BY s.id DESC
        LIMIT 20
    ");

    $riwayat_pembayaran = db("
        SELECT
            b.*,
            p.kode,
            COALESCE(o.nama,p.tujuan_nama,'-') tujuan,
            us.nama sales_nama
        FROM pembayaran b
        JOIN penjualan p ON p.id=b.penjualan_id
        LEFT JOIN outlet o ON o.id=p.outlet_id
        LEFT JOIN users us ON us.id=b.diterima_oleh_sales_id
        WHERE p.jenis='distribusi'
        AND p.status_kirim<>'batal'
        ORDER BY b.tanggal DESC,b.id DESC
        LIMIT 20
    ");

    $riwayat_online = db("
        SELECT
            b.*,
            p.kode,
            p.tujuan_nama
        FROM pembayaran b
        JOIN penjualan p ON p.id=b.penjualan_id
        WHERE p.jenis='etalase'
        ORDER BY b.tanggal DESC,b.id DESC
        LIMIT 20
    ");


    // -------------------------------------------------
    // HITUNG SETORAN
    // -------------------------------------------------

    $total_menunggu_setor = 0;
    $sales_data = [];

    while ($x = mysqli_fetch_assoc($sales_rows)) {

        $x['sisa'] = max(
            0,
            (int)$x['terkumpul'] - (int)$x['disetor']
        );

        $total_menunggu_setor += $x['sisa'];

        $sales_data[] = $x;
    }

    ?>

    <!-- STATISTIK -->
    <div class="stat">
        <div>
            <span>Setoran sales belum dicatat admin</span>
            <b><?= rupiah($total_menunggu_setor) ?></b>
        </div>

        <div>
            <span>Mulai tracking setoran baru</span>
            <b><?= tgl($mulai_tracking) ?></b>
        </div>
    </div>


    <!-- PEMBAYARAN ONLINE -->
    <div class="panel">
        <h2>Pembayaran Online Menunggu Verifikasi</h2>

        <p class="kecil">
            Periksa bukti transfer yang diunggah pelanggan.
            Setelah nominal dan bukti sesuai, klik verifikasi.
            Pembayaran online dicatat langsung oleh admin dan tidak masuk hitungan setoran Sales.
        </p>

        <div class="gulir">
            <table class="tabel">
                <tr>
                    <th>Kode pesanan</th>
                    <th>Pelanggan</th>
                    <th>Total</th>
                    <th>Sudah dibayar</th>
                    <th>Bukti transfer</th>
                    <th>Verifikasi pembayaran</th>
                </tr>

                <?php
                $ada_online = false;

                while ($o = mysqli_fetch_assoc($online_belum_verifikasi)) {
                    $ada_online = true;

                    $sisa_online = (int)$o['total'] - (int)$o['terbayar'];
                ?>

                <tr>
                    <td>
                        <b><?= h($o['kode']) ?></b><br>
                        <span class="kecil"><?= tgl($o['tanggal']) ?></span>
                    </td>

                    <td><?= h($o['pelanggan']) ?></td>

                    <td class="kanan"><?= rupiah($o['total']) ?></td>

                    <td class="kanan"><?= rupiah($o['terbayar']) ?></td>

                    <td>
                        <a href="../uploads/bukti/<?= h($o['bukti_bayar']) ?>"
                           target="_blank" rel="noopener">

                            <img
                                src="../uploads/bukti/<?= h($o['bukti_bayar']) ?>"
                                alt="Bukti transfer"
                                width="90"
                                style="border-radius:7px;display:block"
                            >
                        </a>

                        <span class="kecil">
                            <?= $o['bukti_waktu']
                                ? date('d/m/Y H:i',strtotime($o['bukti_waktu']))
                                : '-' ?>
                        </span>
                    </td>

                    <td>
                        <form method="POST" class="aksi"
                            onsubmit="return confirm('Pastikan bukti transfer valid dan dana sudah masuk. Verifikasi pembayaran ini?')">

                            <input type="hidden"
                                name="penjualan_id"
                                value="<?= (int)$o['id'] ?>">

                            <input type="date"
                                name="tanggal_bayar"
                                value="<?= date('Y-m-d') ?>"
                                max="<?= date('Y-m-d') ?>"
                                required>

                            <input type="number"
                                name="jumlah_bayar"
                                min="1"
                                max="<?= $sisa_online ?>"
                                value="<?= $sisa_online ?>"
                                style="width:115px"
                                required>

                            <button type="submit"
                                name="verifikasi_online"
                                value="1"
                                class="btn-kecil">
                                Verifikasi
                            </button>

                        </form>
                    </td>
                </tr>

                <?php
                }

                if (!$ada_online) {
                    echo "<tr><td colspan='6' class='kecil'>Belum ada bukti transfer online yang menunggu verifikasi.</td></tr>";
                }
                ?>

            </table>
        </div>
    </div>


    <!-- SETORAN SALES -->
    <div class="panel">
        <h2>Setoran dari Sales</h2>

        <p class="kecil">
            Nominal terkumpul berasal dari pembayaran outlet yang dicatat sales.
            Catat setoran hanya saat uang benar-benar sudah diterima admin.
            Setoran tidak menambah pembayaran pelanggan untuk kedua kalinya.
        </p>

        <div class="gulir">
            <table class="tabel">
                <tr>
                    <th>Nama Sales</th>
                    <th class="kanan">Uang diterima dari outlet</th>
                    <th class="kanan">Sudah disetor</th>
                    <th class="kanan">Belum disetor</th>
                    <th>Aksi</th>
                </tr>

                <?php foreach ($sales_data as $x) { ?>

                <tr>
                    <td><b><?= h($x['nama']) ?></b></td>

                    <td class="kanan"><?= rupiah($x['terkumpul']) ?></td>

                    <td class="kanan"><?= rupiah($x['disetor']) ?></td>

                    <td class="kanan">
                        <b style="color:<?= $x['sisa']>0?'#C94A45':'#176448' ?>">
                            <?= rupiah($x['sisa']) ?>
                        </b>
                    </td>

                    <td>
                        <?php if ($x['sisa'] > 0) { ?>

                            <button type="button"
                                class="btn-kecil"
                                onclick="pilihSetoran(<?= (int)$x['id'] ?>,<?= (int)$x['sisa'] ?>)">
                                Catat Setoran
                            </button>

                        <?php } else { ?>

                            <span class="kecil">Tidak ada setoran tertunda</span>

                        <?php } ?>
                    </td>
                </tr>

                <?php } ?>

            </table>
        </div>


        <!-- FORM SETORAN -->
        <form method="POST"
            id="form-setoran"
            class="form-grid"
            style="margin-top:18px;padding:16px;background:#f7faf7;border-radius:12px">

            <input type="hidden" name="terima_setoran" value="1">

            <div>
                <label>Sales</label>

                <select name="sales_id" id="setoran-sales" required>
                    <option value="">Pilih sales</option>

                    <?php foreach ($sales_data as $x) {
                        echo "<option value='".(int)$x['id']."'>".h($x['nama'])."</option>";
                    } ?>
                </select>
            </div>

            <div>
                <label>Tanggal diterima</label>

                <input type="date"
                    name="tanggal"
                    value="<?= date('Y-m-d') ?>"
                    max="<?= date('Y-m-d') ?>"
                    required>
            </div>

            <div>
                <label>Jumlah setoran (Rp)</label>

                <input type="number"
                    name="jumlah"
                    id="setoran-jumlah"
                    min="1"
                    placeholder="Masukkan nominal"
                    required>
            </div>

            <div>
                <label>Metode setoran</label>

                <select name="metode">
                    <option value="tunai">Tunai</option>
                    <option value="transfer">Transfer</option>
                    <option value="qris">QRIS</option>
                </select>
            </div>

            <div style="grid-column:1/-1">
                <label>Catatan (opsional)</label>

                <input type="text"
                    name="catatan"
                    placeholder="Contoh: Setoran hasil distribusi hari ini">
            </div>

            <div style="grid-column:1/-1">
                <button type="submit"
                    onclick="return confirm('Pastikan uang sudah diterima. Simpan setoran ini?')">
                    Simpan Setoran Diterima
                </button>
            </div>

        </form>

        <script>
        function pilihSetoran(id, sisa) {
            document.getElementById('setoran-sales').value = id;
            document.getElementById('setoran-jumlah').value = sisa;

            document.getElementById('form-setoran').scrollIntoView({
                behavior: 'smooth',
                block: 'center'
            });
        }
        </script>
    </div>


    <!-- TOMBOL RIWAYAT PEMBAYARAN -->
    <div class="panel"
        style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">

        <div>
            <h2 style="margin:0 0 4px">Riwayat Pembayaran</h2>

            <p class="kecil" style="margin:0">
                Riwayat setoran sales, pembayaran online, dan pembayaran outlet tersimpan di sini.
            </p>
        </div>

        <button type="button"
            class="btn-kecil"
            id="btn-riwayat"
            aria-expanded="false"
            aria-controls="area-riwayat"
            onclick="toggleRiwayat()">
            Lihat Riwayat
        </button>

    </div>


    <!-- AREA RIWAYAT -->
    <div id="area-riwayat" hidden>


        <!-- RIWAYAT SETORAN -->
        <div class="panel">
            <h2>Riwayat Setoran Terakhir</h2>

            <div class="gulir">
                <table class="tabel">

                    <tr>
                        <th>Tanggal</th>
                        <th>Sales</th>
                        <th>Metode</th>
                        <th class="kanan">Jumlah diterima</th>
                        <th>Catatan</th>
                        <th>Admin penerima</th>
                    </tr>

                    <?php
                    $ada = false;

                    while ($r = mysqli_fetch_assoc($riwayat_setoran)) {
                        $ada = true;
                    ?>

                    <tr>
                        <td><?= tgl($r['tanggal']) ?></td>
                        <td><?= h($r['sales_nama']) ?></td>
                        <td><?= h(strtoupper($r['metode'])) ?></td>
                        <td class="kanan"><?= rupiah($r['jumlah']) ?></td>
                        <td><?= h($r['catatan'] ?: '-') ?></td>
                        <td><?= h($r['admin_nama'] ?: '-') ?></td>
                    </tr>

                    <?php
                    }

                    if (!$ada) {
                        echo "<tr><td colspan='6' class='kecil'>Belum ada setoran yang dicatat.</td></tr>";
                    }
                    ?>

                </table>
            </div>
        </div>


        <!-- RIWAYAT ONLINE -->
        <div class="panel">
            <h2>Riwayat Pembayaran Online Terakhir</h2>

            <div class="gulir">
                <table class="tabel">

                    <tr>
                        <th>Tanggal</th>
                        <th>Kode pesanan</th>
                        <th>Pelanggan</th>
                        <th>Metode</th>
                        <th class="kanan">Jumlah</th>
                        <th>Catatan</th>
                    </tr>

                    <?php
                    $ada = false;

                    while ($r = mysqli_fetch_assoc($riwayat_online)) {
                        $ada = true;
                    ?>

                    <tr>
                        <td><?= tgl($r['tanggal']) ?></td>
                        <td><?= h($r['kode']) ?></td>
                        <td><?= h($r['tujuan_nama']) ?></td>
                        <td><?= h(strtoupper($r['metode'])) ?></td>
                        <td class="kanan"><?= rupiah($r['jumlah']) ?></td>
                        <td><?= h($r['catatan'] ?: '-') ?></td>
                    </tr>

                    <?php
                    }

                    if (!$ada) {
                        echo "<tr><td colspan='6' class='kecil'>Belum ada pembayaran online terverifikasi.</td></tr>";
                    }
                    ?>

                </table>
            </div>
        </div>


        <!-- RIWAYAT OUTLET -->
        <div class="panel">
            <h2>Riwayat Pembayaran Outlet Terakhir</h2>

            <p class="kecil">
                Daftar pembayaran distribusi yang dicatat dari outlet,
                termasuk nama sales yang menerima uang.
                Ini berbeda dari riwayat setoran: pembayaran outlet belum tentu sudah diserahkan ke admin.
            </p>

            <div class="gulir">
                <table class="tabel">

                    <tr>
                        <th>Tanggal</th>
                        <th>Kode</th>
                        <th>Outlet</th>
                        <th>Dicatat diterima oleh</th>
                        <th>Metode</th>
                        <th class="kanan">Jumlah</th>
                        <th>Catatan</th>
                    </tr>

                    <?php
                    $ada = false;

                    while ($r = mysqli_fetch_assoc($riwayat_pembayaran)) {
                        $ada = true;
                    ?>

                    <tr>
                        <td><?= tgl($r['tanggal']) ?></td>
                        <td><?= h($r['kode']) ?></td>
                        <td><?= h($r['tujuan']) ?></td>
                        <td><?= h($r['sales_nama'] ?: 'Admin / belum ditandai') ?></td>
                        <td><?= h(strtoupper($r['metode'])) ?></td>
                        <td class="kanan"><?= rupiah($r['jumlah']) ?></td>
                        <td><?= h($r['catatan'] ?: '-') ?></td>
                    </tr>

                    <?php
                    }

                    if (!$ada) {
                        echo "<tr><td colspan='7' class='kecil'>Belum ada pembayaran distribusi.</td></tr>";
                    }
                    ?>

                </table>
            </div>
        </div>

    </div>


    <!-- JAVASCRIPT TOMBOL RIWAYAT -->
    <script>
    function toggleRiwayat() {

        const area = document.getElementById('area-riwayat');
        const tombol = document.getElementById('btn-riwayat');

        const terbuka = area.hidden;

        area.hidden = !terbuka;

        tombol.textContent = terbuka
            ? 'Sembunyikan Riwayat'
            : 'Lihat Riwayat';

        tombol.setAttribute(
            'aria-expanded',
            terbuka ? 'true' : 'false'
        );
    }
    </script>

    <?php

} else {

    // =================================================
    // BAGIAN SALES
    // =================================================

    // CATAT PEMBAYARAN OUTLET
    if (isset($_POST['bayar'])) {

        $hasil = catat_pembayaran(
            (int)$_POST['penjualan_id'],
            $_POST['tanggal'] ?? '',
            $_POST['jumlah'] ?? 0,
            $_POST['metode'] ?? '',
            $_POST['catatan'] ?? '',
            (int)$_SESSION['user_login']
        );

        selesai(
            $hasil === true
                ? 'Pembayaran outlet berhasil dicatat.'
                : $hasil,
            'pembayaran.php'
        );
    }


    // DATA TAGIHAN OUTLET
    $cari = trim($_GET['cari'] ?? '');
    $l = "%$cari%";

    $milik = "
        AND p.jenis='distribusi'
        AND (
            p.sales_id IS NULL
            OR p.sales_id=" . (int)$_SESSION['user_login'] . "
        )
    ";

    $q = db("
        SELECT
            p.*,
            COALESCE(o.nama,p.tujuan_nama,'-') tujuan,
            DATEDIFF(CURDATE(),p.jatuh_tempo) telat
        FROM penjualan p
        LEFT JOIN outlet o ON o.id=p.outlet_id
        WHERE p.status_kirim<>'batal'
        AND p.total>p.terbayar
        $milik
        AND (
            p.kode LIKE ?
            OR COALESCE(o.nama,p.tujuan_nama) LIKE ?
        )
        ORDER BY (p.jatuh_tempo IS NULL),p.jatuh_tempo ASC
    ", "ss", $l, $l);


    // RIWAYAT PEMBAYARAN SALES
    $riwayat_pembayaran_sales = db("
        SELECT
            b.*,
            p.kode,
            COALESCE(o.nama,p.tujuan_nama,'-') tujuan
        FROM pembayaran b
        JOIN penjualan p ON p.id=b.penjualan_id
        LEFT JOIN outlet o ON o.id=p.outlet_id
        WHERE p.jenis='distribusi'
        AND p.status_kirim<>'batal'
        AND b.diterima_oleh_sales_id=?
        ORDER BY b.tanggal DESC,b.id DESC
        LIMIT 20
    ", "i", (int)$_SESSION['user_login']);


    // PERBAIKAN: QUERY RIWAYAT ONLINE UNTUK SALES
    $riwayat_online = db("
        SELECT
            b.*,
            p.kode,
            p.tujuan_nama
        FROM pembayaran b
        JOIN penjualan p ON p.id=b.penjualan_id
        WHERE p.jenis='etalase'
        ORDER BY b.tanggal DESC,b.id DESC
        LIMIT 20
    ");

    ?>


    <!-- FORM PEMBAYARAN OUTLET -->
    <div class="panel">

        <h2>Catat Pembayaran Outlet</h2>

        <p class="kecil">
            Catat uang yang diterima dari outlet.
            Setelah itu, serahkan uang tersebut ke admin
            untuk dicatat pada bagian Setoran Sales.
        </p>

        <form method="GET" class="filter">

            <div>
                <span class="lbl">Cari</span>

                <input type="text"
                    name="cari"
                    value="<?= h($cari) ?>"
                    placeholder="kode / nama outlet">
            </div>

            <button type="submit">Cari</button>

        </form>


        <div class="gulir">
            <table class="tabel">

                <tr>
                    <th>Kode</th>
                    <th>Outlet</th>
                    <th class="kanan">Total</th>
                    <th class="kanan">Dibayar</th>
                    <th class="kanan">Sisa</th>
                    <th>Catat pembayaran diterima</th>
                </tr>

                <?php
                $ada = false;

                while ($r = mysqli_fetch_assoc($q)) {

                    $ada = true;

                    $sisa = (int)$r['total'] - (int)$r['terbayar'];
                ?>

                <tr>

                    <td>
                        <?= h($r['kode']) ?><br>
                        <span class="kecil"><?= tgl($r['tanggal']) ?></span>
                    </td>

                    <td><?= h($r['tujuan']) ?></td>

                    <td class="kanan"><?= rupiah($r['total']) ?></td>

                    <td class="kanan"><?= rupiah($r['terbayar']) ?></td>

                    <td class="kanan">
                        <b style="color:#C94A45">
                            <?= rupiah($sisa) ?>
                        </b>
                    </td>

                    <td>

                        <form method="POST" class="aksi">

                            <input type="hidden"
                                name="penjualan_id"
                                value="<?= (int)$r['id'] ?>">

                            <input type="date"
                                name="tanggal"
                                value="<?= date('Y-m-d') ?>"
                                max="<?= date('Y-m-d') ?>"
                                required>

                            <input type="number"
                                name="jumlah"
                                min="1"
                                max="<?= $sisa ?>"
                                value="<?= $sisa ?>"
                                style="width:110px"
                                required>

                            <select name="metode">
                                <option value="tunai">Tunai</option>
                                <option value="transfer">Transfer</option>
                                <option value="qris">QRIS</option>
                            </select>

                            <button type="submit"
                                name="bayar"
                                class="btn-kecil">
                                Simpan
                            </button>

                        </form>

                    </td>

                </tr>

                <?php
                }

                if (!$ada) {
                    echo "<tr><td colspan='6' class='kecil'>Tidak ada tagihan outlet yang belum lunas.</td></tr>";
                }
                ?>

            </table>
        </div>

    </div>


    <!-- RIWAYAT PEMBAYARAN ONLINE -->
    <div class="panel">

        <h2>Riwayat Pembayaran Online Terakhir</h2>

        <div class="gulir">
            <table class="tabel">

                <tr>
                    <th>Tanggal</th>
                    <th>Kode pesanan</th>
                    <th>Pelanggan</th>
                    <th>Metode</th>
                    <th class="kanan">Jumlah</th>
                    <th>Catatan</th>
                </tr>

                <?php
                $ada = false;

                while ($r = mysqli_fetch_assoc($riwayat_online)) {
                    $ada = true;
                ?>

                <tr>
                    <td><?= tgl($r['tanggal']) ?></td>
                    <td><?= h($r['kode']) ?></td>
                    <td><?= h($r['tujuan_nama']) ?></td>
                    <td><?= h(strtoupper($r['metode'])) ?></td>
                    <td class="kanan"><?= rupiah($r['jumlah']) ?></td>
                    <td><?= h($r['catatan'] ?: '-') ?></td>
                </tr>

                <?php
                }

                if (!$ada) {
                    echo "<tr><td colspan='6' class='kecil'>Belum ada pembayaran online terverifikasi.</td></tr>";
                }
                ?>

            </table>
        </div>

    </div>


    <!-- RIWAYAT PEMBAYARAN OUTLET -->
    <div class="panel">

        <h2>Riwayat Pembayaran Outlet Terakhir</h2>

        <p class="kecil">
            Menampilkan maksimal 20 pembayaran distribusi terakhir
            yang dicatat diterima oleh akun sales ini.
        </p>

        <div class="gulir">
            <table class="tabel">

                <tr>
                    <th>Tanggal</th>
                    <th>Kode</th>
                    <th>Outlet</th>
                    <th>Metode</th>
                    <th class="kanan">Jumlah diterima</th>
                    <th>Catatan</th>
                </tr>

                <?php
                $ada = false;

                while ($r = mysqli_fetch_assoc($riwayat_pembayaran_sales)) {
                    $ada = true;
                ?>

                <tr>
                    <td><?= tgl($r['tanggal']) ?></td>
                    <td><?= h($r['kode']) ?></td>
                    <td><?= h($r['tujuan']) ?></td>
                    <td><?= h(strtoupper($r['metode'])) ?></td>
                    <td class="kanan"><?= rupiah($r['jumlah']) ?></td>
                    <td><?= h($r['catatan'] ?: '-') ?></td>
                </tr>

                <?php
                }

                if (!$ada) {
                    echo "<tr><td colspan='6' class='kecil'>Belum ada pembayaran yang dicatat.</td></tr>";
                }
                ?>

            </table>
        </div>

    </div>

    <?php
}

include '_bawah.php';
?>
