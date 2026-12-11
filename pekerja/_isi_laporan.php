<?php
// Isi laporan yang dipakai bersama oleh: cetak_laporan.php (cetak), export_laporan.php (PDF & Excel),
// export_pdf.php dan export_excel.php (laporan penjualan & distribusi).
// Isi disusun sebagai DATA (bukan HTML), lalu _format_laporan.php yang mengubahnya menjadi
// tabel HTML, file PDF, atau file Excel. Jadi angka di layar, cetak, PDF, dan Excel selalu sama.
//
// Bentuk hasil:  ['judul' => .., 'periode' => .., 'file' => nama dasar file,
//                 'bagian' => [ ['judul' => .., 'kolom' => [[label, jenis], ..], 'baris' => [[..], ..], 'total' => [..] / null ], .. ]]
// Jenis kolom: 't' teks, 'n' angka, 'rp' rupiah, 'd' tanggal (Y-m-d).
// Satu sel bisa memaksa jenisnya sendiri: uang(1500) / angka(3)  (dipakai di tabel Ringkasan).

require_once __DIR__ . '/_format_laporan.php';

// Tombol Cetak / Export PDF / Export XL. $qs = query string parameter laporan.
function tombol_laporan($qs) {
    return "<a class='btn btn-abu' href='cetak_laporan.php?$qs' target='_blank'>Cetak</a> "
         . "<a class='btn btn-abu' href='export_laporan.php?$qs&amp;format=pdf' target='_blank'>Export PDF</a> "
         . "<a class='btn btn-abu' href='export_laporan.php?$qs&amp;format=xlsx'>Export XL</a>";
}

// Validasi parameter + hak akses per peran
function parameter_laporan() {
    $role = $_SESSION['role']; $uid = (int)$_SESSION['user_login'];
    $izin = ['admin' => ['sales', 'produksi', 'bulanan', 'hari_sales'], 'sales' => ['sales', 'hari_sales'], 'gudang' => ['produksi', 'hari_produksi']];
    $jenis = $_GET['jenis'] ?? '';
    if (!in_array($jenis, $izin[$role] ?? [])) { http_response_code(403); die('Anda tidak punya akses ke laporan ini.'); }
    $tgl = fn($k, $d) => (isset($_GET[$k]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET[$k])) ? $_GET[$k] : $d;
    $p = ['jenis' => $jenis, 'dari' => $tgl('dari', date('Y-m-01')), 'sampai' => $tgl('sampai', date('Y-m-d')),
          'tanggal' => $tgl('tanggal', date('Y-m-d')),
          'bulan' => (isset($_GET['bulan']) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $_GET['bulan'])) ? $_GET['bulan'] : date('Y-m'),
          'sales_id' => (int)($_GET['sales'] ?? 0), 'uid' => $uid, 'nama' => $_SESSION['nama']];
    if ($role == 'sales') $p['sales_id'] = $uid;   // sales hanya boleh melihat laporannya sendiri
    if ($role == 'admin' && $jenis == 'hari_sales') {   // admin mencetak laporan harian SATU sales (sales=ID), terpisah dari sales lain
        $u = baris("SELECT id, nama FROM users WHERE id=? AND role='sales'", "i", $p['sales_id']);
        if (!$u) { http_response_code(404); die('Sales tidak ditemukan.'); }
        $p['uid'] = (int)$u['id']; $p['nama'] = $u['nama'];
    }
    return $p;
}

function bagian($judul, $kolom, $baris, $total = null) { return ['judul' => $judul, 'kolom' => $kolom, 'baris' => $baris, 'total' => $total]; }
function uang($n)  { return ['v' => (int)$n, 'j' => 'rp']; }
function angka($n) { return ['v' => (int)$n, 'j' => 'n']; }

function isi_laporan($p) {
    $jenis = $p['jenis']; $B = []; $pembuat = [];   // $pembuat = nama yang membuat laporan (untuk kolom tanda tangan "Dibuat oleh")

    if ($jenis == 'sales') {
        $judul = 'Laporan Harian Sales';
        // Satu sales dipilih -> laporan khusus sales itu saja; "Semua sales" -> baru digabung
        $nm_sales = $p['sales_id'] ? (baris("SELECT nama FROM users WHERE id=?", "i", $p['sales_id'])['nama'] ?? '-') : 'Semua Sales';
        $periode = 'Sales: ' . $nm_sales . '   |   Periode: ' . tgl($p['dari']) . ' s/d ' . tgl($p['sampai']);
        $sql = "SELECT l.*, u.nama FROM laporan_sales l LEFT JOIN users u ON u.id=l.sales_id WHERE l.tanggal BETWEEN ? AND ?";
        $q = $p['sales_id'] ? db($sql . " AND l.sales_id=? ORDER BY l.tanggal, u.nama", "ssi", $p['dari'], $p['sampai'], $p['sales_id'])
                            : db($sql . " ORDER BY l.tanggal, u.nama", "ss", $p['dari'], $p['sampai']);
        $rows = []; $t = [0, 0, 0, 0, 0, 0]; $no = 1;
        while ($r = mysqli_fetch_assoc($q)) {
            $v = [(int)$r['jml_transaksi'], (int)$r['jml_outlet'], (int)$r['unit_terjual'], (int)$r['omzet'], (int)$r['kas_diterima'], (int)$r['piutang']];
            $rows[] = array_merge([$no++, $r['tanggal'], $r['nama'] ?: '-'], $v, [$r['catatan'] ?? '']);
            if ($r['nama']) $pembuat[$r['nama']] = true;
            foreach ($v as $i => $x) $t[$i] += $x;
        }
        if (!$p['sales_id']) $pembuat = ['Sales' => true];   // rekap harian gabungan semua sales: dibuat oleh "Sales"
        $B[] = bagian('', [['No', 'n'], ['Tanggal', 'd'], ['Sales', 't'], ['Transaksi', 'n'], ['Outlet', 'n'], ['Terjual', 'n'],
                           ['Total Penjualan', 'rp'], ['Diterima', 'rp'], ['Belum Dibayar', 'rp'], ['Catatan', 't']],
                      $rows, array_merge(['TOTAL', '', ''], $t, ['']));

    } elseif ($jenis == 'produksi') {
        $judul = 'Laporan Produksi Gudang';
        $periode = 'Periode: ' . tgl($p['dari']) . ' s/d ' . tgl($p['sampai']);
        $q = db("SELECT l.*, u.nama FROM laporan_produksi l LEFT JOIN users u ON u.id=l.gudang_id WHERE l.tanggal BETWEEN ? AND ? ORDER BY l.tanggal", "ss", $p['dari'], $p['sampai']);
        $rows = []; $t = [0, 0, 0, 0]; $stok = 0; $no = 1;
        while ($r = mysqli_fetch_assoc($q)) {
            if ($r['nama']) $pembuat[$r['nama']] = true;
            $rows[] = [$no++, $r['tanggal'], $r['nama'] ?: '-', (int)$r['produksi'], (int)$r['nilai_produksi'], (int)$r['terjual'], (int)$r['stok_keluar'], (int)$r['stok_akhir'], $r['catatan'] ?? ''];
            $t[0] += $r['produksi']; $t[1] += $r['nilai_produksi']; $t[2] += $r['terjual']; $t[3] += $r['stok_keluar']; $stok = (int)$r['stok_akhir'];
        }
        // Stok layak di baris TOTAL = stok pada laporan terakhir (bukan dijumlah)
        $B[] = bagian('', [['No', 'n'], ['Tanggal', 'd'], ['Pelapor', 't'], ['Produksi Masuk', 'n'], ['Nilai Produksi', 'rp'], ['Terjual', 'n'],
                           ['Rusak/Dibuang', 'n'], ['Stok Layak', 'n'], ['Catatan', 't']],
                      $rows, ['TOTAL', '', '', $t[0], $t[1], $t[2], $t[3], ['v' => $stok, 'j' => 'n', 'tetap' => 1], '']);

    } elseif ($jenis == 'hari_sales') {
        $d = data_laporan_sales($p['uid'], $p['tanggal']);
        $judul = 'Laporan Harian Sales';
        $periode = 'Sales: ' . $p['nama'] . '   |   Tanggal: ' . tgl($p['tanggal']);
        $pembuat[$p['nama']] = true;
        $B[] = bagian('Ringkasan', [['Keterangan', 't'], ['Nilai', 'n']], [
            ['Jumlah transaksi', angka($d['jml_transaksi'])], ['Outlet dikunjungi', angka($d['jml_outlet'])], ['Produk terjual', angka($d['unit_terjual'])],
            ['Total penjualan', uang($d['omzet'])], ['Pembayaran diterima', uang($d['kas_diterima'])], ['Belum dibayar', uang($d['piutang'])]]);
        $no = 1; $rows = []; $tj = 0; $tn = 0;
        foreach ($d['produk'] as $x) { $rows[] = [$no++, $x['nama'], (int)$x['jumlah'], (int)$x['nilai']]; $tj += $x['jumlah']; $tn += $x['nilai']; }
        $B[] = bagian('Produk Terjual', [['No', 'n'], ['Produk', 't'], ['Jumlah', 'n'], ['Nilai', 'rp']], $rows, $rows ? ['TOTAL', '', $tj, $tn] : null);
        $no = 1; $rows = []; $tt = 0; $tb = 0;
        foreach ($d['kiriman'] as $x) { $rows[] = [$no++, $x['tujuan'], $x['kode'], (int)$x['total'], (int)$x['terbayar'], ucfirst($x['status'])]; $tt += $x['total']; $tb += $x['terbayar']; }
        $B[] = bagian('Kunjungan / Pengiriman', [['No', 'n'], ['Tujuan', 't'], ['Kode', 't'], ['Total', 'rp'], ['Dibayar', 'rp'], ['Status', 't']],
                      $rows, $rows ? ['TOTAL', '', '', $tt, $tb, ''] : null);

    } elseif ($jenis == 'hari_produksi') {
        $d = data_laporan_produksi($p['tanggal']);
        $judul = 'Laporan Produksi Gudang';
        $periode = 'Tanggal: ' . tgl($p['tanggal']);
        $pel = baris("SELECT u.nama FROM laporan_produksi l LEFT JOIN users u ON u.id=l.gudang_id WHERE l.tanggal=?", "s", $p['tanggal']);
        $pembuat[($pel['nama'] ?? '') ?: $p['nama']] = true;   // pelapor yang tercatat di laporan hari itu
        $B[] = bagian('Ringkasan', [['Keterangan', 't'], ['Nilai', 'n']], [
            ['Produksi masuk gudang', angka($d['produksi'])], ['Nilai produksi (harga beli)', uang($d['nilai_produksi'])], ['Keluar untuk penjualan', angka($d['terjual'])],
            ['Rusak / dibuang', angka($d['stok_keluar'])], ['Stok layak jual (saat ini)', angka($d['stok_akhir'])]]);
        $no = 1; $rows = []; $t = [0, 0, 0, 0, 0];
        foreach ($d['produk'] as $x) {
            $v = [(int)$x['masuk'], (int)$x['terjual'], (int)$x['keluar'], (int)$x['stok'], (int)$x['kedaluwarsa']];
            $rows[] = array_merge([$no++, $x['nama']], $v);
            foreach ($v as $i => $y) $t[$i] += $y;
        }
        $B[] = bagian('Rincian per Produk', [['No', 'n'], ['Produk', 't'], ['Produksi Masuk', 'n'], ['Terjual', 'n'], ['Rusak/Dibuang', 'n'], ['Stok Layak', 'n'], ['Stok Kedaluwarsa', 'n']],
                      $rows, $rows ? array_merge(['TOTAL', ''], $t) : null);
        if ($d['alasan']) {
            $no = 1;
            $B[] = bagian('Rincian Stok Keluar', [['No', 'n'], ['Produk', 't'], ['Jumlah', 'n'], ['Alasan', 't']],
                          array_map(function ($x) use (&$no) { return [$no++, $x['nama'], (int)$x['jumlah'], $x['alasan']]; }, $d['alasan']));
        }

    } else {   // bulanan
        $R = rekap_bulanan($p['bulan']); $ts = $R['tot_sales']; $tp = $R['tot_prod'];
        $judul = 'Rekap Bulanan';
        $periode = 'Bulan: ' . nama_bulan_id($p['bulan']);
        $B[] = bagian('Penjualan per Sales', [['Sales', 't'], ['Hari Lapor', 'n'], ['Transaksi', 'n'], ['Kunjungan Outlet', 'n'], ['Terjual', 'n'], ['Total Penjualan', 'rp'], ['Diterima', 'rp'], ['Belum Dibayar', 'rp']],
                      array_map(fn($x) => [$x['nama'], (int)$x['hari'], (int)$x['transaksi'], (int)$x['outlet'], (int)$x['unit'], (int)$x['omzet'], (int)$x['kas'], (int)$x['piutang']], $R['sales']),
                      $R['sales'] ? ['TOTAL', (int)$ts['hari'], (int)$ts['transaksi'], (int)$ts['outlet'], (int)$ts['unit'], (int)$ts['omzet'], (int)$ts['kas'], (int)$ts['piutang']] : null);
        $pj = []; $tj = 0; $tn = 0;
        foreach ($R['produk_jual'] as $nm => $x) { $pj[] = [$nm, (int)$x['jumlah'], (int)$x['nilai']]; $tj += $x['jumlah']; $tn += $x['nilai']; }
        $B[] = bagian('Produk Terjual', [['Produk', 't'], ['Jumlah', 'n'], ['Nilai', 'rp']], $pj, $pj ? ['TOTAL', $tj, $tn] : null);
        $hs = []; $t = [0, 0, 0, 0, 0];
        foreach ($R['hari_sales'] as $x) {
            $v = [(int)$x['laporan'], (int)$x['transaksi'], (int)$x['unit'], (int)$x['omzet'], (int)$x['kas']];
            $hs[] = array_merge([$x['tanggal']], $v);
            foreach ($v as $i => $y) $t[$i] += $y;
        }
        $B[] = bagian('Penjualan per Hari', [['Tanggal', 'd'], ['Laporan', 'n'], ['Transaksi', 'n'], ['Terjual', 'n'], ['Total Penjualan', 'rp'], ['Diterima', 'rp']],
                      $hs, $hs ? array_merge(['TOTAL'], $t) : null);
        $pp = []; foreach ($R['produk_prod'] as $nm => $x) $pp[] = [$nm, (int)$x['masuk'], (int)$x['nilai'], (int)$x['terjual'], (int)$x['keluar'], (int)$x['stok']];
        $B[] = bagian('Produksi Gudang per Produk', [['Produk', 't'], ['Produksi Masuk', 'n'], ['Nilai Produksi', 'rp'], ['Terjual', 'n'], ['Rusak/Dibuang', 'n'], ['Stok Layak (laporan terakhir)', 'n']],
                      $pp, $pp ? ['TOTAL', (int)$tp['produksi'], (int)$tp['nilai'], (int)$tp['terjual'], (int)$tp['keluar'], ['v' => (int)$tp['stok_akhir'], 'j' => 'n', 'tetap' => 1]] : null);
        $hp = []; $t = [0, 0, 0, 0]; $stok = 0;
        foreach ($R['hari_prod'] as $x) {
            $hp[] = [$x['tanggal'], (int)$x['produksi'], (int)$x['nilai_produksi'], (int)$x['terjual'], (int)$x['stok_keluar'], (int)$x['stok_akhir']];
            $t[0] += $x['produksi']; $t[1] += $x['nilai_produksi']; $t[2] += $x['terjual']; $t[3] += $x['stok_keluar']; $stok = (int)$x['stok_akhir'];
        }
        $B[] = bagian('Produksi per Hari', [['Tanggal', 'd'], ['Produksi Masuk', 'n'], ['Nilai Produksi', 'rp'], ['Terjual', 'n'], ['Rusak/Dibuang', 'n'], ['Stok Layak', 'n']],
                      $hp, $hp ? array_merge(['TOTAL'], $t, [['v' => $stok, 'j' => 'n', 'tetap' => 1]]) : null);
    }
    $nama_file = 'laporan_' . $jenis . '_' . ($jenis == 'bulanan' ? $p['bulan'] : (in_array($jenis, ['hari_sales', 'hari_produksi']) ? $p['tanggal'] : $p['dari'] . '_sd_' . $p['sampai']));
    return ['judul' => $judul, 'periode' => $periode, 'bagian' => $B, 'file' => $nama_file, 'bulanan' => $jenis == 'bulanan',
            'pembuat' => implode(', ', array_keys($pembuat))];
}

// Laporan Penjualan & Distribusi (halaman laporan.php)
function laporan_penjualan($dari, $sampai, $jenis = '') {
    $label = ['' => 'Semua', 'distribusi' => 'Distribusi', 'etalase' => 'Pesanan etalase'][$jenis] ?? 'Semua';
    $rows = []; $no = 1; $n = 0; $tot = 0; $byr = 0; $luar = 0;
    $q = ambil_laporan($dari, $sampai, $jenis);
    while ($r = mysqli_fetch_assoc($q)) {
        $rows[] = [$no++, $r['kode'], $r['tanggal'], $r['jenis'] == 'etalase' ? 'Etalase' : 'Distribusi', $r['tujuan'], $r['tujuan_kota'] ?: '-',
                   $r['sales'] ?: '-', $r['nama_rute'] ?: '-', (int)$r['total'], (int)$r['terbayar'], (int)$r['total'] - (int)$r['terbayar'], ucfirst($r['status_kirim'])];
        $n++; $tot += $r['total']; $byr += $r['terbayar']; $luar += $r['luar_kota'];
    }
    $B = [];
    $B[] = bagian('Ringkasan', [['Keterangan', 't'], ['Nilai', 'n']], [
        ['Jumlah transaksi', angka($n)], ['Total penjualan', uang($tot)], ['Sudah dibayar', uang($byr)],
        ['Piutang', uang($tot - $byr)], ['Kiriman luar kota', angka($luar)]]);
    $B[] = bagian('Rincian Penjualan & Distribusi',
        [['No', 'n'], ['Kode', 't'], ['Tanggal', 'd'], ['Jenis', 't'], ['Tujuan', 't'], ['Kota', 't'], ['Sales', 't'], ['Rute', 't'], ['Total', 'rp'], ['Dibayar', 'rp'], ['Piutang', 'rp'], ['Status', 't']],
        $rows, $rows ? ['TOTAL', '', '', '', '', '', '', '', $tot, $byr, $tot - $byr, ''] : null);

    $fj = $jenis != '' ? " AND p.jenis=?" : ""; $tp = "ss" . ($jenis != '' ? "s" : ""); $pr = [$dari, $sampai]; if ($jenis != '') $pr[] = $jenis;
    $q = db("SELECT pr.nama, SUM(i.jumlah) jml, SUM(i.jumlah*i.harga) nilai FROM penjualan_item i
             JOIN penjualan p ON p.id=i.penjualan_id JOIN produk pr ON pr.id=i.produk_id
             WHERE p.tanggal BETWEEN ? AND ? AND p.status_kirim<>'batal' $fj GROUP BY pr.id ORDER BY jml DESC", $tp, ...$pr);
    $rows = []; $no = 1; $tj = 0; $tn = 0;
    while ($x = mysqli_fetch_assoc($q)) { $rows[] = [$no++, $x['nama'], (int)$x['jml'], (int)$x['nilai']]; $tj += $x['jml']; $tn += $x['nilai']; }
    $B[] = bagian('Penjualan per Produk', [['No', 'n'], ['Produk', 't'], ['Terjual', 'n'], ['Nilai', 'rp']], $rows, $rows ? ['TOTAL', '', $tj, $tn] : null);

    $q = db("SELECT COALESCE(s.nama,'-') sales, COALESCE(r.nama_rute,'-') rute, COUNT(*) n, SUM(p.total) nilai FROM penjualan p
             LEFT JOIN users s ON s.id=p.sales_id LEFT JOIN rute r ON r.id=p.rute_id
             WHERE p.tanggal BETWEEN ? AND ? AND p.status_kirim<>'batal' $fj GROUP BY p.sales_id, p.rute_id ORDER BY nilai DESC", $tp, ...$pr);
    $rows = []; $no = 1; $tk = 0; $tn = 0;
    while ($x = mysqli_fetch_assoc($q)) { $rows[] = [$no++, $x['sales'], $x['rute'], (int)$x['n'], (int)$x['nilai']]; $tk += $x['n']; $tn += $x['nilai']; }
    $B[] = bagian('Penjualan per Sales & Rute', [['No', 'n'], ['Sales', 't'], ['Rute', 't'], ['Kiriman', 'n'], ['Nilai', 'rp']], $rows, $rows ? ['TOTAL', '', '', $tk, $tn] : null);

    return ['judul' => 'Laporan Penjualan & Distribusi', 'periode' => 'Periode: ' . tgl($dari) . ' s/d ' . tgl($sampai) . '   |   Jenis: ' . $label,
            'bagian' => $B, 'file' => 'laporan_penjualan_distribusi_' . $dari . '_sd_' . $sampai];
}