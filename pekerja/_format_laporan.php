<?php
// Mengubah isi laporan (lihat _isi_laporan.php) menjadi:
//   laporan_html($L)               -> tabel HTML untuk halaman cetak
//   kirim_pdf($L, $pembuat)        -> file PDF (diunduh / dibuka langsung di browser)
//   kirim_xlsx($L, $pembuat)       -> file Excel .xlsx yang sudah rapi (lebar kolom, format rupiah, total, filter)
require_once __DIR__ . '/lib/fpdf/fpdf.php';
require_once __DIR__ . '/lib/xlsx_sederhana.php';

// Satu sel -> [nilai, jenis, tetap]. Teks di kolom angka (mis. "TOTAL") tetap dianggap teks.
function sel_laporan($v, $jenis_kolom) {
    if (is_array($v)) return [$v['v'], $v['j'], !empty($v['tetap'])];
    if ($v === null || $v === '') return ['', 't', false];
    if ($jenis_kolom == 'd') return [$v, 'd', false];
    if (in_array($jenis_kolom, ['n', 'rp']) && !is_int($v) && !is_float($v)) return [(string)$v, 't', false];
    return [$v, $jenis_kolom, false];
}
function teks_sel($v, $j) {
    if ($v === '' || $v === null) return '';
    if ($j == 'rp') return rupiah($v);
    if ($j == 'n')  return number_format((float)$v, 0, ',', '.');
    if ($j == 'd')  return tgl($v);
    return (string)$v;
}
// Berapa kolom yang dipakai label "TOTAL" (label + kolom kosong sesudahnya digabung jadi satu sel)
function rentang_total($b) {
    $n = 1;
    while ($n < count($b['kolom']) && isset($b['total'][$n]) && $b['total'][$n] === '') $n++;
    return $n;
}
function rata_sel($j, $label) { return in_array($j, ['n', 'rp']) ? ($label == 'No' ? 'C' : 'R') : ($j == 'd' ? 'C' : 'L'); }

// ===================== HTML (halaman cetak) =====================
function laporan_html($L) {
    $o = '';
    foreach ($L['bagian'] as $b) {
        if ($b['judul'] !== '') $o .= "<h3>" . h($b['judul']) . "</h3>";
        $o .= "<table class='t'><thead><tr>";
        foreach ($b['kolom'] as [$lbl, $j]) $o .= "<th class='" . strtolower(rata_sel($j, $lbl)) . "'>" . h($lbl) . "</th>";
        $o .= "</tr></thead><tbody>";
        $baris = function ($r, $gabung = 1) use ($b) {
            $s = $gabung > 1 ? "<td colspan='$gabung' class='c'>" . h($r[0]) . "</td>" : '';
            foreach ($b['kolom'] as $i => [$lbl, $jk]) {
                if ($i < $gabung && $gabung > 1) continue;
                [$v, $j] = sel_laporan($r[$i] ?? '', $jk);
                $s .= "<td class='" . strtolower(rata_sel($j, $lbl)) . "'>" . h(teks_sel($v, $j)) . "</td>";
            }
            return "<tr>$s</tr>";
        };
        foreach ($b['baris'] as $r) $o .= $baris($r);
        if (!$b['baris']) $o .= "<tr><td class='kosong' colspan='" . count($b['kolom']) . "'>Tidak ada data pada periode ini.</td></tr>";
        $o .= "</tbody>";
        if ($b['total'] && $b['baris']) $o .= "<tfoot>" . $baris($b['total'], rentang_total($b)) . "</tfoot>";
        $o .= "</table>";
    }
    return $o;
}

// ===================== PDF =====================
function teks_pdf($s) {   // FPDF memakai huruf Windows-1252
    $s = (string)$s;
    if (function_exists('mb_convert_encoding')) return mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
    if (function_exists('iconv')) return (string)@iconv('UTF-8', 'Windows-1252//TRANSLIT', $s);
    return $s;
}

class PdfLaporan extends FPDF {
    public $L; public $pembuat = '';
    const HIJAU = [23, 99, 68]; const MUDA = [230, 240, 232]; const BELANG = [245, 249, 246]; const GARIS = [169, 191, 176];

    function Header() {
        $w = $this->GetPageWidth() - $this->lMargin - $this->rMargin;
        if ($this->PageNo() == 1) {
            $logo = __DIR__ . '/../gambar/logo.png'; $x = $this->lMargin;
            if (is_file($logo)) { try { $this->Image($logo, $x, 9, 0, 17); $x += 28; } catch (Exception $e) { } }
            $this->SetXY($x, 9);
            $this->SetFont('Helvetica', 'B', 16); $this->SetTextColor(...self::HIJAU);
            $this->Cell(0, 7, teks_pdf(strtoupper(NAMA_TOKO)), 0, 2);
            $this->SetFont('Helvetica', 'B', 12); $this->SetTextColor(30, 30, 30);
            $this->Cell(0, 6, teks_pdf(strtoupper($this->L['judul'])), 0, 2);
            $this->SetFont('Helvetica', '', 9); $this->SetTextColor(90, 90, 90);
            $this->Cell(0, 5, teks_pdf($this->L['periode']), 0, 2);
            $this->SetDrawColor(...self::HIJAU); $this->SetLineWidth(0.6);
            $this->Line($this->lMargin, 29, $this->lMargin + $w, 29);
            $this->SetLineWidth(0.2); $this->Line($this->lMargin, 30, $this->lMargin + $w, 30);
            $this->SetY(34);
        } else {
            $this->SetFont('Helvetica', 'B', 9); $this->SetTextColor(...self::HIJAU);
            $this->Cell($w / 2, 5, teks_pdf(NAMA_TOKO . ' - ' . $this->L['judul']), 0, 0, 'L');
            $this->SetFont('Helvetica', '', 8); $this->SetTextColor(90, 90, 90);
            $this->Cell($w / 2, 5, teks_pdf($this->L['periode']), 0, 1, 'R');
            $this->SetDrawColor(...self::HIJAU); $this->SetLineWidth(0.3);
            $this->Line($this->lMargin, $this->GetY() + 1, $this->lMargin + $w, $this->GetY() + 1);
            $this->SetY($this->GetY() + 4);
        }
        $this->SetLineWidth(0.2);
    }
    function Footer() {
        $w = $this->GetPageWidth() - $this->lMargin - $this->rMargin;
        $this->SetY(-13);
        $this->SetDrawColor(...self::GARIS); $this->Line($this->lMargin, $this->GetY(), $this->lMargin + $w, $this->GetY());
        $this->SetFont('Helvetica', 'I', 7.5); $this->SetTextColor(120, 120, 120);
        $this->Cell($w / 2, 6, teks_pdf('Dicetak ' . date('d/m/Y H:i') . ($this->pembuat ? ' oleh ' . $this->pembuat : '')), 0, 0, 'L');
        $this->Cell($w / 2, 6, 'Halaman ' . $this->PageNo() . ' dari {nb}', 0, 0, 'R');
    }

    // Memecah teks menjadi beberapa baris agar muat di lebar $w (mm)
    function pecah($teks, $w) {
        $teks = teks_pdf($teks); $hasil = [];
        foreach (explode("\n", str_replace("\r", '', $teks)) as $par) {
            $baris = '';
            foreach (preg_split('/ +/', $par) as $kata) {
                $coba = $baris === '' ? $kata : "$baris $kata";
                if ($this->GetStringWidth($coba) <= $w) { $baris = $coba; continue; }
                if ($baris !== '') $hasil[] = $baris;
                // kata yang terlalu panjang dipotong per huruf
                while ($this->GetStringWidth($kata) > $w && strlen($kata) > 1) {
                    $i = strlen($kata);
                    while ($i > 1 && $this->GetStringWidth(substr($kata, 0, $i)) > $w) $i--;
                    $hasil[] = substr($kata, 0, $i); $kata = substr($kata, $i);
                }
                $baris = $kata;
            }
            $hasil[] = $baris;
        }
        return $hasil ?: [''];
    }

    // Lebar tiap kolom: diukur dari isi, lalu disesuaikan dengan lebar halaman
    function lebar_kolom($b, $W) {
        $n = count($b['kolom']); $alami = []; $minim = [];
        foreach ($b['kolom'] as $i => [$lbl, $jk]) {
            $this->SetFont('Helvetica', 'B', 8.5);
            $kata = max(array_map(fn($k) => $this->GetStringWidth(teks_pdf($k)), explode(' ', $lbl)));
            $penuh = $this->GetStringWidth(teks_pdf($lbl));
            $a = min($penuh, max($kata, 22)); $m = $kata;
            $isi = $b['baris'];
            if ($b['total'] && !($i == 0 && rentang_total($b) > 1)) $isi[] = $b['total'];
            foreach ($isi as $r) {
                [$v, $j] = sel_laporan($r[$i] ?? '', $jk);
                $this->SetFont('Helvetica', '', 8.5);
                $t = teks_pdf(teks_sel($v, $j));
                $lw = $this->GetStringWidth($t) * 1.06;
                if ($j == 't') {
                    // kata tanpa spasi (kode faktur, nama kota) jangan sampai terpotong
                    $kt = max(array_map(fn($k) => $this->GetStringWidth($k), explode(' ', $t) ?: [''])) * 1.06;
                    $a = max($a, min($lw, 70)); $m = max($m, min(max($kt, min($lw, 22)), 45));
                }
                else { $a = max($a, $lw); $m = max($m, $lw); }
            }
            $bawah = $lbl == 'No' ? 6 : ($jk == 'rp' ? 24 : ($jk == 'n' ? 14 : 0));   // lebar minimum kolom angka
            $alami[$i] = max($a, $bawah) + 4; $minim[$i] = max($m, $bawah) + 4;
        }
        $teks = array_keys(array_filter($b['kolom'], fn($k) => $k[1] == 't'));
        $total = array_sum($alami);
        // tabel dengan sedikit kolom tidak perlu dipaksa selebar halaman
        $lebar_tabel = $n <= 2 ? min($W, max($total, $W * 0.55)) : ($n <= 5 ? min($W, max($total * 1.3, $W * 0.7)) : $W);
        if ($total < $lebar_tabel) {           // sisa ruang dibagi ke kolom teks (atau semua kolom)
            $ke = $teks ?: array_keys($alami); $sisa = $lebar_tabel - $total;
            $dasar = array_sum(array_map(fn($i) => $alami[$i], $ke));
            foreach ($ke as $i) $alami[$i] += $sisa * $alami[$i] / $dasar;
        } elseif ($total > $W) {               // terlalu lebar: kecilkan kolom teks dulu (teks akan turun baris)
            $lebih = $total - $W;
            $bisa = array_sum(array_map(fn($i) => max(0, $alami[$i] - $minim[$i]), $teks));
            if ($bisa > 0) foreach ($teks as $i) $alami[$i] -= min(1, $lebih / $bisa) * max(0, $alami[$i] - $minim[$i]);
            $total = array_sum($alami);
            if ($total > $W) foreach ($alami as $i => $x) $alami[$i] = $x * $W / $total;
        }
        return $alami;
    }

    function kepala_tabel($b, $lb) {
        $this->SetFont('Helvetica', 'B', 8.5);
        $isi = []; $nb = 1;
        foreach ($b['kolom'] as $i => [$lbl]) { $isi[$i] = $this->pecah($lbl, $lb[$i] - 3); $nb = max($nb, count($isi[$i])); }
        $h = $nb * 4.2 + 3;
        $this->SetFillColor(...self::HIJAU); $this->SetDrawColor(...self::GARIS); $this->SetTextColor(255, 255, 255);
        $x0 = $this->lMargin; $y = $this->GetY(); $x = $x0;
        foreach ($b['kolom'] as $i => $k) {
            $this->Rect($x, $y, $lb[$i], $h, 'DF');
            $yy = $y + ($h - count($isi[$i]) * 4.2) / 2;
            foreach ($isi[$i] as $baris) { $this->SetXY($x + 1.5, $yy); $this->Cell($lb[$i] - 3, 4.2, $baris, 0, 0, 'C'); $yy += 4.2; }
            $x += $lb[$i];
        }
        $this->SetXY($x0, $y + $h);
    }

    function baris_tabel($b, $lb, $r, $gaya) {   // $gaya: 0 biasa, 1 belang, 2 total
        $b0 = $b; $lb0 = $lb;
        $this->SetFont('Helvetica', $gaya == 2 ? 'B' : '', 8.5);
        $isi = []; $nb = 1;
        $gabung = $gaya == 2 ? rentang_total($b) : 1;
        if ($gabung > 1) {   // label TOTAL menempati beberapa kolom pertama
            $lb = array_merge([array_sum(array_slice($lb, 0, $gabung))], array_slice($lb, $gabung));
            $b['kolom'] = array_merge([['', 't']], array_slice($b['kolom'], $gabung));
            $r = array_merge([$r[0]], array_slice($r, $gabung));
        }
        foreach ($b['kolom'] as $i => [$lbl, $jk]) {
            [$v, $j] = sel_laporan($r[$i] ?? '', $jk);
            $t = teks_sel($v, $j);
            $isi[$i] = [$j == 't' ? $this->pecah($t, $lb[$i] - 3) : [teks_pdf($t)], $gabung > 1 && $i == 0 ? 'C' : rata_sel($j, $lbl)];
            $nb = max($nb, count($isi[$i][0]));
        }
        $lh = 4.4; $h = $nb * $lh + 2.4;
        if ($this->GetY() + $h > $this->PageBreakTrigger) { $this->AddPage($this->CurOrientation); $this->kepala_tabel($b0, $lb0); $this->SetFont('Helvetica', $gaya == 2 ? 'B' : '', 8.5); }
        $isi_warna = [null, self::BELANG, self::MUDA][$gaya];
        if ($isi_warna) $this->SetFillColor(...$isi_warna);
        $this->SetDrawColor(...self::GARIS); $this->SetTextColor(30, 30, 30);
        $x0 = $this->lMargin; $y = $this->GetY(); $x = $x0;
        foreach ($b['kolom'] as $i => $k) {
            $this->Rect($x, $y, $lb[$i], $h, $isi_warna ? 'DF' : 'D');
            $yy = $y + 1.2;
            foreach ($isi[$i][0] as $baris) { $this->SetXY($x + 1.5, $yy); $this->Cell($lb[$i] - 3, $lh, $baris, 0, 0, $isi[$i][1]); $yy += $lh; }
            $x += $lb[$i];
        }
        if ($gaya == 2) { $this->SetDrawColor(...self::HIJAU); $this->SetLineWidth(0.5); $this->Line($x0, $y, $x, $y); $this->Line($x0, $y + $h, $x, $y + $h); $this->SetLineWidth(0.2); }
        $this->SetXY($x0, $y + $h);
    }

    function tabel($b) {
        $W = $this->GetPageWidth() - $this->lMargin - $this->rMargin;
        $lb = $this->lebar_kolom($b, $W);
        // Judul bagian + kepala tabel + minimal 2 baris harus satu halaman
        if ($this->GetY() + 32 > $this->PageBreakTrigger) $this->AddPage($this->CurOrientation);
        if ($b['judul'] !== '') {
            $this->SetFillColor(...self::HIJAU); $this->Rect($this->lMargin, $this->GetY() + 1, 1.2, 5, 'F');
            $this->SetX($this->lMargin + 3); $this->SetFont('Helvetica', 'B', 10.5); $this->SetTextColor(...self::HIJAU);
            $this->Cell(0, 7, teks_pdf($b['judul']), 0, 1);
            $this->Ln(1);
        }
        $this->kepala_tabel($b, $lb);
        $akhir = count($b['baris']) - 1;
        foreach ($b['baris'] as $k => $r) {
            // baris terakhir jangan dipisah dari baris TOTAL
            if ($k == $akhir && $b['total'] && $k > 0 && $this->GetY() + 18 > $this->PageBreakTrigger) { $this->AddPage($this->CurOrientation); $this->kepala_tabel($b, $lb); }
            $this->baris_tabel($b, $lb, $r, $k % 2);
        }
        if (!$b['baris']) {
            $this->SetFont('Helvetica', 'I', 8.5); $this->SetTextColor(120, 120, 120); $this->SetDrawColor(...self::GARIS);
            $this->Cell(array_sum($lb), 8, teks_pdf('Tidak ada data pada periode ini.'), 1, 1, 'C');
        }
        if ($b['total'] && $b['baris']) $this->baris_tabel($b, $lb, $b['total'], 2);
        $this->Ln(6);
    }

    function tanda_tangan() {
        if ($this->GetY() + 38 > $this->PageBreakTrigger) $this->AddPage($this->CurOrientation);
        $W = $this->GetPageWidth() - $this->lMargin - $this->rMargin; $kw = 60;
        $this->Ln(4); $y = $this->GetY();
        $this->SetFont('Helvetica', '', 9.5); $this->SetTextColor(30, 30, 30); $this->SetDrawColor(60, 60, 60);
        $ttd = [[$this->lMargin + $W - $kw - 10, 'Mengetahui,', 'Abdulrahman']];   // bulanan: cukup admin saja
        if (empty($this->L['bulanan'])) array_unshift($ttd, [$this->lMargin + 10, 'Dibuat oleh,', ($this->L['pembuat'] ?? '') ?: $this->pembuat]);   // pembuat laporan, bukan yang mencetak
        foreach ($ttd as [$x, $a, $nm]) {
            $this->SetXY($x, $y); $this->Cell($kw, 5, teks_pdf($a), 0, 0, 'C');
            $this->Line($x + 5, $y + 26, $x + $kw - 5, $y + 26);
            $this->SetXY($x, $y + 27); $this->SetFont('Helvetica', 'B', strlen($nm) > 26 ? 7.5 : 9.5); $this->Cell($kw, 5, teks_pdf($nm), 0, 0, 'C'); $this->SetFont('Helvetica', '', 9.5);
        }
    }
}

function kirim_pdf($L, $pembuat = '', $unduh = false) {
    $maks = max(array_map(fn($b) => count($b['kolom']), $L['bagian']));
    $pdf = new PdfLaporan($maks >= 7 ? 'L' : 'P', 'mm', 'A4');
    $pdf->L = $L; $pdf->pembuat = $pembuat;
    $pdf->SetMargins(12, 10, 12); $pdf->SetAutoPageBreak(true, 16);
    $pdf->AliasNbPages(); $pdf->SetTitle(NAMA_TOKO . ' - ' . $L['judul'], true); $pdf->SetAuthor($pembuat, true);
    $pdf->AddPage();
    foreach ($L['bagian'] as $b) $pdf->tabel($b);
    $pdf->tanda_tangan();
    $pdf->Output($unduh ? 'D' : 'I', $L['file'] . '.pdf');
}

// ===================== EXCEL (.xlsx) =====================
function serial_excel($tgl) {   // "2026-12-11" -> nomor tanggal Excel
    $d = DateTime::createFromFormat('!Y-m-d', substr((string)$tgl, 0, 10), new DateTimeZone('UTC'));
    return $d ? intdiv($d->getTimestamp(), 86400) + 25569 : (string)$tgl;
}

function kirim_xlsx($L, $pembuat = '') {
    $X = new XlsxSederhana(NAMA_TOKO . ' - ' . $L['judul'], $pembuat);
    $satu = count($L['bagian']) == 1;
    foreach ($L['bagian'] as $b) {
        $n = count($b['kolom']); $akhir = XlsxSederhana::kolom($n - 1);
        $sel = []; $gabung = [];
        $sel[] = [0, 0, strtoupper(NAMA_TOKO), XlsxSederhana::S_JUDUL];
        $sel[] = [1, 0, $L['judul'] . ($b['judul'] !== '' ? ' - ' . $b['judul'] : ''), XlsxSederhana::S_SUBJUDUL];
        for ($k = 0; $k < $n; $k++) $sel[] = [2, $k, $k ? '' : $L['periode'], XlsxSederhana::S_INFO];
        foreach ([1, 2, 3] as $r) $gabung[] = "A$r:{$akhir}$r";

        $KP = 4;   // baris kepala tabel (mulai 0)
        $lebar = [];
        foreach ($b['kolom'] as $k => [$lbl, $jk]) {
            $sel[] = [$KP, $k, $lbl, XlsxSederhana::S_KEPALA];
            $kata = max(array_map('mb_strlen', explode(' ', $lbl)));
            $lebar[$k] = max(mb_strlen($lbl) <= 16 ? mb_strlen($lbl) + 3 : $kata + 3, $lbl == 'No' ? 5 : 9);
        }
        $r = $KP + 1; $panjang = [];   // panjang teks per baris, untuk menghitung tinggi baris yang teksnya turun
        foreach ($b['baris'] as $i => $baris) {
            foreach ($b['kolom'] as $k => [$lbl, $jk]) {
                [$v, $j] = sel_laporan($baris[$k] ?? '', $jk);
                $sel[] = [$r, $k, $j == 'd' && $v !== '' ? serial_excel($v) : $v, XlsxSederhana::gaya_isi($j, $i % 2)];
                $len = mb_strlen(teks_sel($v, $j));
                $lebar[$k] = max($lebar[$k], min($len + (in_array($j, ['n', 'rp']) ? 4 : 3), 48));
                if ($j == 't') $panjang[$r][$k] = $len;
            }
            $r++;
        }
        $awal_data = $KP + 2; $akhir_data = $r;   // nomor baris Excel (mulai 1)
        if (!$b['baris']) {
            for ($k = 0; $k < $n; $k++) $sel[] = [$r, $k, $k ? '' : 'Tidak ada data pada periode ini.', XlsxSederhana::gaya_isi('t', 0)];
            $gabung[] = "A" . ($r + 1) . ":{$akhir}" . ($r + 1);
            $r++;
        } elseif ($b['total']) {
            if (($g = rentang_total($b)) > 1) $gabung[] = "A" . ($r + 1) . ":" . XlsxSederhana::kolom($g - 1) . ($r + 1);
            foreach ($b['kolom'] as $k => [$lbl, $jk]) {
                [$v, $j, $tetap] = sel_laporan($b['total'][$k] ?? '', $jk);
                $c = [$r, $k, $v, XlsxSederhana::gaya_isi($j, 2)];
                if (in_array($j, ['n', 'rp']) && !$tetap && $v !== '') {
                    $kol = XlsxSederhana::kolom($k);
                    $c[4] = "SUM({$kol}{$awal_data}:{$kol}{$akhir_data})";   // total tetap ikut berubah bila angka diedit
                }
                $sel[] = $c;
                if ($k >= rentang_total($b)) $lebar[$k] = max($lebar[$k], mb_strlen(teks_sel($v, $j)) + 3);
            }
            $r++;
        }
        $tinggi = [0 => 22, 1 => 18, 2 => 17, $KP => 30];
        foreach ($panjang as $rr => $kk) {
            $nb = 1;
            foreach ($kk as $k => $len) $nb = max($nb, (int)ceil($len / max(1, $lebar[$k] - 2)));
            if ($nb > 1) $tinggi[$rr] = 13 * $nb + 2;
        }
        $sel[] = [$r + 1, 0, 'Dicetak ' . date('d/m/Y H:i') . ($pembuat ? ' oleh ' . $pembuat : ''), XlsxSederhana::S_CATATAN];

        $X->tambah_sheet([
            'nama' => $satu ? $L['judul'] : ($b['judul'] ?: $L['judul']),
            'sel' => $sel, 'gabung' => $gabung, 'lebar' => $lebar,
            'tinggi' => $tinggi,
            'beku' => $KP + 1, 'judul_cetak' => $KP,
            'filter' => count($b['baris']) > 1 && $n > 2 ? "A" . ($KP + 1) . ":{$akhir}{$akhir_data}" : null,
            'mendatar' => $n >= 7, 'kaki' => NAMA_TOKO . ' - ' . $L['judul'],
        ]);
    }
    $X->kirim($L['file'] . '.xlsx');
}