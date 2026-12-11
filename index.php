<?php
include 'fungsi.php';
include 'layout_toko.php';
pulihkan_login();

toko_atas("Etalase", "beranda");

// Foto unggulan untuk bagian atas: produk yang punya foto, yang paling laris lebih dulu
$unggulan = [];
$qu = mysqli_query($conn, "SELECT p.id, p.nama, p.foto, p.harga, p.satuan,
        COALESCE((SELECT SUM(i.jumlah) FROM penjualan_item i JOIN penjualan j ON j.id=i.penjualan_id
                  WHERE i.produk_id=p.id AND j.status_kirim<>'batal'),0) AS terjual
    FROM produk p WHERE p.aktif=1 AND p.foto IS NOT NULL AND p.foto<>''
    ORDER BY terjual DESC, p.nama ASC LIMIT 3");
while ($r = mysqli_fetch_assoc($qu)) { $unggulan[] = $r; }
?>

<section class="hero hero-utama">
    <div class="hero-teks">
        <span class="lencana">Usaha keluarga dari Pekanbaru</span>
        <h1>Kerupuk renyah, rasa yang bikin nalar kalah.</h1>
        <p>Pilih kerupuk favorit, pesan sekarang, kami kirim ke depan pintu &mdash; dalam kota maupun ke luar kota.</p>
        <div class="hero-aksi">
            <a class="btn-hero" href="#etalase">Lihat Menu</a>
            <a class="btn-hero-garis" href="#cara-pesan">Cara Pesan</a>
        </div>
    </div>
    <?php if ($unggulan) { ?>
    <div class="hero-foto n<?= count($unggulan) ?>">
        <?php foreach ($unggulan as $i => $u) { ?>
            <a class="hf hf<?= $i + 1 ?>" href="produk.php?id=<?= (int)$u['id'] ?>">
                <img src="uploads/<?= h($u['foto']) ?>" alt="<?= h($u['nama']) ?>"<?= $i > 0 ? ' loading="lazy"' : '' ?>>
                <span class="hf-label"><b><?= h($u['nama']) ?></b><small><?= rupiah($u['harga']) ?> / <?= h($u['satuan']) ?></small></span>
            </a>
        <?php } ?>
    </div>
    <?php } else { ?>
    <div class="hero-logo">
        <img src="gambar/logo.png" alt="Logo Kerupuk Nalar Rasa">
    </div>
    <?php } ?>
</section>

<ul class="jaminan" aria-label="Keunggulan toko">
    <li>
        <span class="ik"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 7h11v9H3zM14 10h4l3 3v3h-7z"/><circle cx="7" cy="18" r="1.8"/><circle cx="17" cy="18" r="1.8"/></svg></span>
        <div><b>Kirim dalam &amp; luar kota</b><span class="t">Diantar sampai depan pintu.</span></div>
    </li>
    <li>
        <span class="ik"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span>
        <div><b>Bayar maksimal 2 hari</b><span class="t">Status pesanan bisa dipantau kapan saja.</span></div>
    </li>
    <li>
        <span class="ik"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.8 7L4 20l1.1-4.6A8 8 0 1 1 21 12z"/></svg></span>
        <div><b>Pesanan partai besar</b><span class="t">Hubungi kami lewat WhatsApp.</span></div>
    </li>
</ul>

<section class="menu" id="etalase">
    <?php
    $cari = trim($_GET['q'] ?? '');
    $rasa_f = trim($_GET['rasa'] ?? '');
    $urut = $_GET['urut'] ?? 'nama';
    $ORDER = ['nama' => 'p.nama ASC', 'termurah' => 'p.harga ASC', 'termahal' => 'p.harga DESC', 'terlaris' => 'terjual DESC, p.nama ASC'];
    if (!isset($ORDER[$urut])) $urut = 'nama';

    // Daftar rasa beserta jumlah produknya
    $daftar_rasa = []; $total_semua = 0;
    $qr = mysqli_query($conn, "SELECT rasa, COUNT(*) AS n FROM produk WHERE aktif=1 GROUP BY rasa ORDER BY rasa");
    while ($x = mysqli_fetch_assoc($qr)) { $daftar_rasa[$x['rasa']] = (int)$x['n']; $total_semua += (int)$x['n']; }

    $link = function ($ubah) use ($cari, $rasa_f, $urut) {
        $p = array_merge(['q' => $cari, 'rasa' => $rasa_f, 'urut' => $urut], $ubah);
        return 'index.php?' . http_build_query(array_filter($p, fn($v) => $v !== '' && $v !== 'nama')) . '#etalase';
    };

    // Ambil produk sesuai pencarian & filter
    $sql = "SELECT p.*, COALESCE((SELECT SUM(i.jumlah) FROM penjualan_item i JOIN penjualan j ON j.id=i.penjualan_id
                                  WHERE i.produk_id=p.id AND j.status_kirim<>'batal'),0) AS terjual
            FROM produk p WHERE p.aktif=1";
    $tipe = ""; $par = [];
    if ($cari != '')   { $sql .= " AND (p.nama LIKE ? OR p.rasa LIKE ?)"; $tipe .= "ss"; $par[] = "%$cari%"; $par[] = "%$cari%"; }
    if ($rasa_f != '') { $sql .= " AND p.rasa = ?"; $tipe .= "s"; $par[] = $rasa_f; }
    $sql .= " ORDER BY " . $ORDER[$urut];
    $q = db($sql, $tipe, ...$par);
    $hasil = [];
    while ($p = mysqli_fetch_assoc($q)) { $hasil[] = $p; }
    $disaring = ($cari != '' || $rasa_f != '');
    ?>
    <div class="menu-kepala">
        <div>
            <h2 class="judul-seksi">Menu Kerupuk</h2>
            <p class="sub-seksi">Pilih kerupuk, lalu masukkan ke keranjang atau langsung pesan.</p>
        </div>
        <p class="jumlah-hasil" aria-live="polite">
            <?= count($hasil) ?> kerupuk<?= $cari != '' ? ' untuk &ldquo;' . h($cari) . '&rdquo;' : '' ?><?= $rasa_f != '' ? ' rasa ' . h($rasa_f) : '' ?>
            <?php if ($disaring) { ?><a href="index.php#etalase">Hapus filter</a><?php } ?>
        </p>
    </div>

    <div class="panel-cari">
        <form method="GET" class="cari-bar" action="index.php#etalase" role="search">
            <div class="cari-kolom">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                <input type="search" name="q" value="<?= h($cari) ?>" placeholder="Cari kerupuk..." aria-label="Cari kerupuk">
            </div>
            <?php if ($rasa_f != '') { ?><input type="hidden" name="rasa" value="<?= h($rasa_f) ?>"><?php } ?>
            <select name="urut" aria-label="Urutkan" onchange="this.form.submit()">
                <option value="nama" <?= $urut == 'nama' ? 'selected' : '' ?>>Urutkan: Nama</option>
                <option value="terlaris" <?= $urut == 'terlaris' ? 'selected' : '' ?>>Terlaris</option>
                <option value="termurah" <?= $urut == 'termurah' ? 'selected' : '' ?>>Harga terendah</option>
                <option value="termahal" <?= $urut == 'termahal' ? 'selected' : '' ?>>Harga tertinggi</option>
            </select>
            <button type="submit">Cari</button>
        </form>
        <div class="chip-rasa" role="group" aria-label="Filter rasa">
            <a class="<?= $rasa_f == '' ? 'aktif' : '' ?>" href="<?= h($link(['rasa' => ''])) ?>">Semua <i><?= $total_semua ?></i></a>
            <?php foreach ($daftar_rasa as $rs => $jml) { ?>
                <a class="<?= $rasa_f === $rs ? 'aktif' : '' ?>" href="<?= h($link(['rasa' => $rs])) ?>"><?= h($rs) ?> <i><?= $jml ?></i></a>
            <?php } ?>
        </div>
    </div>

    <div class="grid">
    <?php
    foreach ($hasil as $p) {
        $stok = stok_produk($p['id']);
        $slug = slug_rasa($p['rasa']);
    ?>
        <article class="kartu rasa-<?= h($slug) ?><?= $stok < 1 ? ' habis-kartu' : '' ?>">
            <a class="kartu-link" href="produk.php?id=<?= $p['id'] ?>" aria-label="Lihat <?= h($p['nama']) ?>">
                <div class="foto">
                    <?php gambar_produk($p); ?>
                    <?php if ($stok < 1) { ?><span class="pita-habis">Stok habis</span><?php } ?>
                </div>
                <div class="isi">
                    <span class="rasa"><?= h($p['rasa']) ?></span>
                    <h3><?= h($p['nama']) ?></h3>
                    <div class="baris-harga">
                        <strong><?= rupiah($p['harga']) ?></strong><small>/ <?= h($p['satuan']) ?></small>
                    </div>
                    <div class="baris-meta">
                        <?php if ((int)$p['terjual'] > 0) { ?><span>Terjual <?= (int)$p['terjual'] ?></span><?php } ?>
                        <?php if ($stok > 0 && $stok <= 20) { ?><span class="stok tipis">Sisa <?= $stok ?></span><?php } ?>
                    </div>
                </div>
            </a>
            <?php if ($stok > 0) { ?>
                <?php if (sudah_login() && !pekerja()) { ?>
                    <div class="tambah-cepat">
                        <button type="button" class="btn-buka btn-pilih-pesan"
                                data-pid="<?= $p['id'] ?>"
                                data-nama="<?= h($p['nama']) ?>"
                                data-harga="<?= (int)$p['harga'] ?>"
                                data-satuan="<?= h($p['satuan']) ?>"
                                data-stok="<?= $stok ?>"
                                data-rasa="<?= h($slug) ?>"
                                data-terjual="<?= (int)$p['terjual'] ?>"
                                data-deskripsi="<?= h($p['deskripsi'] ?: 'Kerupuk renyah buatan Kerupuk Nalar Rasa.') ?>">Pesan</button>
                    </div>
                <?php } elseif (!pekerja()) { ?>
                    <a class="btn-buka" href="login.php">Masuk untuk Memesan</a>
                <?php } ?>
            <?php } else { ?>
                <?php if (!pekerja()) { ?><button type="button" class="btn-buka btn-habis" disabled>Stok habis</button><?php } ?>
            <?php } ?>
        </article>
    <?php }
    if (!$hasil) { ?>
        <div class="kosong-cari">
            <b>Tidak ada kerupuk yang cocok.</b>
            <span>Coba kata kunci lain atau pilih rasa yang berbeda.</span>
            <a class="btn-garis kecil" href="index.php#etalase">Tampilkan semua</a>
        </div>
    <?php } ?>
    </div>
</section>

<section class="langkah" id="cara-pesan">
    <h2 class="judul-seksi">Cara Pesan</h2>
    <ol>
        <li><b>Pilih &amp; masukkan keranjang</b><span>Buka kerupuk yang kamu mau, atur jumlah, lalu masukkan ke keranjang.</span></li>
        <li><b>Checkout</b><span>Centang produk di keranjang, isi alamat, dan pilih jasa pengiriman.</span></li>
        <li><b>Bayar sebelum jatuh tempo</b><span>Pembayaran maksimal 2 hari, statusnya bisa dipantau di Pesanan Saya.</span></li>
    </ol>
</section>

<?php if (sudah_login() && !pekerja()) { ?>
<!-- Popup pilihan: masukkan keranjang atau langsung pesan -->
<dialog id="dlg-pesan" class="dlg-pesan" aria-labelledby="dlg-judul">
    <form method="POST" action="keranjang.php" class="dlg-isi" tabindex="-1">
        <input type="hidden" name="pid" id="dlg-pid">
        <input type="hidden" name="kembali" value="index.php<?= $_SERVER['QUERY_STRING'] !== '' ? '?' . h($_SERVER['QUERY_STRING']) : '' ?>#etalase">

        <!-- Foto besar + tombol bulat -->
        <div class="dlg-galeri">
            <div class="foto dlg-foto" id="dlg-foto"></div>
            <button type="button" class="dlg-bulat dlg-tutup" aria-label="Kembali">
                <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg>
            </button>
            <?php $nk = jumlah_keranjang(); ?>
            <a class="dlg-bulat dlg-ke-keranjang" href="keranjang.php" aria-label="Keranjang, <?= $nk ?> produk">
                <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M2 3h3l2.6 12.2a1 1 0 0 0 1 .8h8.9a1 1 0 0 0 1-.8L20 7H6"/></svg>
                <?php if ($nk > 0) { ?><span class="dlg-lencana"><?= $nk ?></span><?php } ?>
            </a>
            <span class="dlg-pil-rasa" id="dlg-rasa"></span>
        </div>

        <div class="dlg-badan">
            <h3 id="dlg-judul"></h3>
            <p class="dlg-desk" id="dlg-desk"></p>
            <div class="dlg-meta">
                <span><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M12 2l8 3v6c0 5-3.4 9.4-8 11-4.6-1.6-8-6-8-11V5l8-3z" fill="#2fa86b"/><path d="M8 12l3 3 5-6" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg> Terjual <b id="dlg-terjual"></b></span>
                <span class="dlg-garis"></span>
                <span id="dlg-stok"></span>
            </div>
            <div class="dlg-harga"><b id="dlg-harga"></b> <small id="dlg-satuan"></small></div>

            <div class="dlg-jumlah">
                <span>Jumlah</span>
                <div class="dlg-stepper">
                    <button type="button" class="qty-btn" data-d="-1" aria-label="Kurangi jumlah">&minus;</button>
                    <input type="number" name="qty" id="dlg-qty" min="1" value="1" aria-label="Jumlah">
                    <button type="button" class="qty-btn" data-d="1" aria-label="Tambah jumlah">+</button>
                </div>
            </div>
            <div class="dlg-subtotal">Subtotal <b id="dlg-subtotal"></b></div>

            <div class="dlg-aksi">
                <button type="submit" name="tambah" value="1" class="dlg-btn dlg-btn-keranjang"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M2 3h3l2.6 12.2a1 1 0 0 0 1 .8h8.9a1 1 0 0 0 1-.8L20 7H6"/></svg><span>Tambah ke Keranjang</span></button>
                <button type="submit" name="langsung" value="1" class="dlg-btn dlg-btn-beli">
                    <svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M13 2L4 14h7l-1 8 9-12h-7l1-8z" fill="currentColor"/></svg>
                    <span>Langsung Pesan</span>
                </button>
            </div>
        </div>
    </form>
</dialog>

<script>
(function () {
    var dlg = document.getElementById("dlg-pesan");
    var box = dlg.querySelector(".dlg-isi");
    var qty = document.getElementById("dlg-qty");
    var harga = 0;
    function rupiah(n) { return "Rp" + n.toLocaleString("id-ID"); }
    function isi(id, t) { document.getElementById(id).textContent = t; }
    function hitung() {
        var v = Math.max(1, Math.min(parseInt(qty.max) || 1, parseInt(qty.value) || 1));
        isi("dlg-subtotal", rupiah(v * harga));
    }

    document.querySelectorAll(".btn-pilih-pesan").forEach(function (b) {
        b.addEventListener("click", function () {
            var d = b.dataset, kartu = b.closest(".kartu");
            harga = parseInt(d.harga) || 0;
            document.getElementById("dlg-pid").value = d.pid;
            isi("dlg-judul", d.nama);
            isi("dlg-desk", d.deskripsi);
            isi("dlg-rasa", kartu.querySelector(".rasa").textContent);
            isi("dlg-terjual", d.terjual);
            isi("dlg-stok", "Stok " + d.stok);
            isi("dlg-harga", rupiah(harga));
            isi("dlg-satuan", "/ " + d.satuan);
            // Pakai foto/ilustrasi yang sama dengan kartu
            var foto = kartu.querySelector(".foto").cloneNode(true);
            foto.querySelectorAll(".pita-habis").forEach(function (x) { x.remove(); });
            document.getElementById("dlg-foto").innerHTML = foto.innerHTML;
            qty.max = d.stok; qty.value = 1;
            box.className = "dlg-isi rasa-" + d.rasa;
            hitung();
            dlg.showModal();
            box.focus();
            box.scrollTop = 0;
        });
    });

    dlg.querySelectorAll(".qty-btn").forEach(function (b) {
        b.addEventListener("click", function () {
            var v = (parseInt(qty.value) || 1) + parseInt(b.dataset.d);
            qty.value = Math.max(1, Math.min(parseInt(qty.max) || 1, v));
            hitung();
        });
    });
    qty.addEventListener("input", hitung);

    dlg.querySelector(".dlg-tutup").addEventListener("click", function () { dlg.close(); });
    dlg.addEventListener("click", function (e) { if (e.target === dlg) dlg.close(); });
})();
</script>
<?php } ?>

<?php toko_bawah(); ?>