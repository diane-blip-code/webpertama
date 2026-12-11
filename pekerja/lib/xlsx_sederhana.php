<?php
// Penulis file Excel (.xlsx) sederhana tanpa library tambahan dan tanpa ekstensi ZipArchive.
// Mendukung: beberapa sheet, gaya sel (huruf tebal, warna isi, garis tepi, format angka/rupiah/tanggal),
// lebar kolom, gabung sel, rumus, freeze panes, filter, dan pengaturan cetak.

class XlsxSederhana {
    private $sheets = [];
    private $props;

    // Daftar gaya (indeks = nomor style di styles.xml)
    const S_BIASA = 0, S_JUDUL = 1, S_SUBJUDUL = 2, S_INFO = 3, S_KEPALA = 4, S_CATATAN = 5;
    // Gaya isi tabel: S_ISI + varian*4 + jenis   (varian: 0 biasa, 1 belang, 2 total | jenis: 0 teks, 1 angka, 2 rupiah, 3 tanggal)
    const S_ISI = 6;
    const JENIS = ['t' => 0, 'n' => 1, 'rp' => 2, 'd' => 3];

    public function __construct($judul = '', $pembuat = '') { $this->props = [$judul, $pembuat]; }

    public static function gaya_isi($jenis, $varian) { return self::S_ISI + $varian * 4 + (self::JENIS[$jenis] ?? 0); }

    // $sheet = ['nama'=>, 'sel'=>[[baris, kolom, nilai, style, rumus?]], 'lebar'=>[kolom=>lebar], 'gabung'=>['A1:F1'],
    //           'beku'=>baris, 'filter'=>'A5:F20', 'judul_cetak'=>baris, 'mendatar'=>bool]
    public function tambah_sheet($s) {
        $nama = preg_replace('/[\[\]\*\?\/\\\\:]/', ' ', $s['nama']);
        $nama = mb_substr(trim($nama) ?: 'Sheet', 0, 31);
        $asli = $nama; $i = 2;
        $ada = array_map(fn($x) => mb_strtolower($x['nama']), $this->sheets);
        while (in_array(mb_strtolower($nama), $ada)) { $nama = mb_substr($asli, 0, 26) . " ($i)"; $i++; }
        $s['nama'] = $nama;
        $this->sheets[] = $s;
    }

    public static function kolom($n) { $s = ''; $n++; while ($n > 0) { $m = ($n - 1) % 26; $s = chr(65 + $m) . $s; $n = intdiv($n - 1, 26); } return $s; }
    public static function ref($b, $k) { return self::kolom($k) . ($b + 1); }
    private static function x($s) { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_XML1, 'UTF-8'); }

    public function kirim($nama_file) {
        $data = $this->buat();
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $nama_file . '"');
        header('Content-Length: ' . strlen($data));
        header('Cache-Control: max-age=0');
        echo $data;
    }

    public function buat() {
        $f = [];
        $n = count($this->sheets);
        $ct = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>';
        for ($i = 1; $i <= $n; $i++) $ct .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        $f['[Content_Types].xml'] = $ct . '</Types>';

        $f['_rels/.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            . '</Relationships>';

        $f['docProps/core.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            . '<dc:title>' . self::x($this->props[0]) . '</dc:title><dc:creator>' . self::x($this->props[1]) . '</dc:creator>'
            . '<dcterms:created xsi:type="dcterms:W3CDTF">' . gmdate('Y-m-d\TH:i:s\Z') . '</dcterms:created></cp:coreProperties>';

        $wb = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
        $rel = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        $nama_def = '';
        foreach ($this->sheets as $i => $s) {
            $wb .= '<sheet name="' . self::x($s['nama']) . '" sheetId="' . ($i + 1) . '" r:id="rId' . ($i + 1) . '"/>';
            $rel .= '<Relationship Id="rId' . ($i + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . ($i + 1) . '.xml"/>';
            $q = "'" . str_replace("'", "''", $s['nama']) . "'";
            if (!empty($s['filter'])) {
                [$a, $b] = explode(':', $s['filter']);
                $abs = fn($r) => preg_replace('/^([A-Z]+)(\d+)$/', '\$$1\$$2', $r);
                $nama_def .= '<definedName name="_xlnm._FilterDatabase" localSheetId="' . $i . '" hidden="1">' . self::x($q . '!' . $abs($a) . ':' . $abs($b)) . '</definedName>';
            }
            if (isset($s['judul_cetak'])) $nama_def .= '<definedName name="_xlnm.Print_Titles" localSheetId="' . $i . '">' . self::x($q . '!$' . ($s['judul_cetak'] + 1) . ':$' . ($s['judul_cetak'] + 1)) . '</definedName>';
        }
        $wb .= '</sheets>' . ($nama_def ? '<definedNames>' . $nama_def . '</definedNames>' : '') . '</workbook>';
        $rel .= '<Relationship Id="rId' . ($n + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
        $f['xl/workbook.xml'] = $wb;
        $f['xl/_rels/workbook.xml.rels'] = $rel;
        $f['xl/styles.xml'] = $this->styles();
        foreach ($this->sheets as $i => $s) $f['xl/worksheets/sheet' . ($i + 1) . '.xml'] = $this->sheet_xml($s, $i == 0);
        return self::zip($f);
    }

    private function styles() {
        $hijau = 'FF176344'; $muda = 'FFE6F0E8'; $belang = 'FFF5F9F6'; $garis = 'FFA9BFB0';
        $x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
        $x .= '<numFmts count="2"><numFmt numFmtId="164" formatCode="&quot;Rp&quot;\ #,##0;[Red]\-&quot;Rp&quot;\ #,##0"/><numFmt numFmtId="165" formatCode="dd/mm/yyyy"/></numFmts>';
        // font: 0 biasa, 1 judul, 2 subjudul hijau, 3 info abu, 4 kepala putih tebal, 5 tebal, 6 catatan kecil miring
        $x .= '<fonts count="7">'
            . '<font><sz val="10"/><name val="Arial"/><family val="2"/></font>'
            . '<font><b/><sz val="14"/><color rgb="' . $hijau . '"/><name val="Arial"/><family val="2"/></font>'
            . '<font><b/><sz val="12"/><name val="Arial"/><family val="2"/></font>'
            . '<font><sz val="10"/><color rgb="FF555555"/><name val="Arial"/><family val="2"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Arial"/><family val="2"/></font>'
            . '<font><b/><sz val="10"/><name val="Arial"/><family val="2"/></font>'
            . '<font><i/><sz val="9"/><color rgb="FF777777"/><name val="Arial"/><family val="2"/></font></fonts>';
        $fill = fn($c) => '<fill><patternFill patternType="solid"><fgColor rgb="' . $c . '"/><bgColor indexed="64"/></patternFill></fill>';
        // fill: 0,1 wajib | 2 hijau tua | 3 hijau muda (total) | 4 belang
        $x .= '<fills count="5"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            . $fill($hijau) . $fill($muda) . $fill($belang) . '</fills>';
        $tipis = fn($c) => "<left style=\"thin\"><color rgb=\"$c\"/></left><right style=\"thin\"><color rgb=\"$c\"/></right><top style=\"thin\"><color rgb=\"$c\"/></top><bottom style=\"thin\"><color rgb=\"$c\"/></bottom>";
        // border: 0 tanpa | 1 tipis | 2 total (atas tebal) | 3 garis bawah judul
        $x .= '<borders count="4"><border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border>' . $tipis($garis) . '<diagonal/></border>'
            . "<border><left style=\"thin\"><color rgb=\"$garis\"/></left><right style=\"thin\"><color rgb=\"$garis\"/></right><top style=\"medium\"><color rgb=\"$hijau\"/></top><bottom style=\"medium\"><color rgb=\"$hijau\"/></bottom><diagonal/></border>"
            . "<border><left/><right/><top/><bottom style=\"medium\"><color rgb=\"$hijau\"/></bottom><diagonal/></border></borders>";
        $x .= '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>';
        $xf = [];
        $xf[] = '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>';
        $xf[] = '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"><alignment vertical="center"/></xf>';
        $xf[] = '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"><alignment vertical="center"/></xf>';
        $xf[] = '<xf numFmtId="0" fontId="3" fillId="0" borderId="3" xfId="0" applyFont="1" applyBorder="1"><alignment vertical="center"/></xf>';
        $xf[] = '<xf numFmtId="0" fontId="4" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>';
        $xf[] = '<xf numFmtId="0" fontId="6" fillId="0" borderId="0" xfId="0" applyFont="1"/>';
        $fmt = [0, 3, 164, 165]; $rata = ['left', 'right', 'right', 'center'];
        foreach ([[0, 0, 1], [0, 4, 1], [5, 3, 2]] as [$font, $fl, $bd]) {
            foreach ($fmt as $j => $nf) {
                $wrap = ($j == 0 ? ' wrapText="1"' : '') . ($j == 3 ? '' : ' indent="1"');   // jarak sedikit dari garis tepi
                $xf[] = "<xf numFmtId=\"$nf\" fontId=\"$font\" fillId=\"$fl\" borderId=\"$bd\" xfId=\"0\" applyNumberFormat=\"1\" applyFont=\"1\" applyFill=\"1\" applyBorder=\"1\" applyAlignment=\"1\"><alignment horizontal=\"{$rata[$j]}\" vertical=\"top\"$wrap/></xf>";
            }
        }
        $x .= '<cellXfs count="' . count($xf) . '">' . implode('', $xf) . '</cellXfs>';
        $x .= '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
        return $x;
    }

    private function sheet_xml($s, $aktif) {
        $baris = []; $maxb = 0; $maxk = 0;
        foreach ($s['sel'] as $c) { $baris[$c[0]][$c[1]] = $c; $maxb = max($maxb, $c[0]); $maxk = max($maxk, $c[1]); }
        ksort($baris);
        $x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';
        $x .= '<sheetPr' . (!empty($s['filter']) ? ' filterMode="0"' : '') . '><pageSetUpPr fitToPage="1"/></sheetPr>';
        $x .= '<dimension ref="A1:' . self::ref($maxb, $maxk) . '"/>';
        $x .= '<sheetViews><sheetView workbookViewId="0" showGridLines="0"' . ($aktif ? ' tabSelected="1"' : '') . '>';
        if (!empty($s['beku'])) {
            $r = self::ref($s['beku'], 0);
            $x .= '<pane ySplit="' . $s['beku'] . '" topLeftCell="' . $r . '" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft" activeCell="' . $r . '" sqref="' . $r . '"/>';
        }
        $x .= '</sheetView></sheetViews><sheetFormatPr defaultRowHeight="15"/>';
        if (!empty($s['lebar'])) {
            $x .= '<cols>';
            foreach ($s['lebar'] as $k => $w) $x .= '<col min="' . ($k + 1) . '" max="' . ($k + 1) . '" width="' . round($w, 2) . '" customWidth="1"/>';
            $x .= '</cols>';
        }
        $x .= '<sheetData>';
        foreach ($baris as $b => $sel) {
            ksort($sel);
            $tinggi = $s['tinggi'][$b] ?? null;
            $x .= '<row r="' . ($b + 1) . '"' . ($tinggi ? ' ht="' . $tinggi . '" customHeight="1"' : '') . '>';
            foreach ($sel as $k => $c) {
                [, , $v, $st] = $c; $rumus = $c[4] ?? null;
                $r = self::ref($b, $k);
                if ($rumus !== null) $x .= "<c r=\"$r\" s=\"$st\"><f>" . self::x($rumus) . '</f>' . ($v !== null && $v !== '' ? "<v>$v</v>" : '') . '</c>';
                elseif ($v === null || $v === '') $x .= "<c r=\"$r\" s=\"$st\"/>";
                elseif (is_int($v) || is_float($v)) $x .= "<c r=\"$r\" s=\"$st\"><v>$v</v></c>";
                else $x .= "<c r=\"$r\" s=\"$st\" t=\"inlineStr\"><is><t xml:space=\"preserve\">" . self::x($v) . '</t></is></c>';
            }
            $x .= '</row>';
        }
        $x .= '</sheetData>';
        if (!empty($s['filter'])) $x .= '<autoFilter ref="' . $s['filter'] . '"/>';
        if (!empty($s['gabung'])) {
            $x .= '<mergeCells count="' . count($s['gabung']) . '">';
            foreach ($s['gabung'] as $g) $x .= '<mergeCell ref="' . $g . '"/>';
            $x .= '</mergeCells>';
        }
        $x .= '<printOptions horizontalCentered="1"/><pageMargins left="0.4" right="0.4" top="0.5" bottom="0.6" header="0.3" footer="0.3"/>';
        $x .= '<pageSetup paperSize="9" orientation="' . (!empty($s['mendatar']) ? 'landscape' : 'portrait') . '" fitToWidth="1" fitToHeight="0"/>';
        $x .= '<headerFooter><oddFooter>&amp;L&amp;8' . self::x($s['kaki'] ?? '') . '&amp;R&amp;8Halaman &amp;P dari &amp;N</oddFooter></headerFooter>';
        return $x . '</worksheet>';
    }

    // Membuat arsip ZIP (format file .xlsx) tanpa ZipArchive
    private static function zip($files) {
        $isi = ''; $pusat = ''; $off = 0;
        $t = getdate();
        $waktu = ($t['hours'] << 11) | ($t['minutes'] << 5) | intdiv($t['seconds'], 2);
        $tgl = (($t['year'] - 1980) << 9) | ($t['mon'] << 5) | $t['mday'];
        foreach ($files as $nama => $data) {
            $crc = crc32($data); $len = strlen($data);
            $kompres = function_exists('gzdeflate') ? gzdeflate($data, 6) : false;
            $metode = $kompres !== false ? 8 : 0; $isi_file = $kompres !== false ? $kompres : $data;
            $clen = strlen($isi_file);
            $lokal = pack('VvvvvvVVVvv', 0x04034b50, 20, 0, $metode, $waktu, $tgl, $crc, $clen, $len, strlen($nama), 0) . $nama;
            $isi .= $lokal . $isi_file;
            $pusat .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, $metode, $waktu, $tgl, $crc, $clen, $len, strlen($nama), 0, 0, 0, 0, 0, $off) . $nama;
            $off += strlen($lokal) + $clen;
        }
        return $isi . $pusat . pack('VvvvvVVv', 0x06054b50, 0, 0, count($files), count($files), strlen($pusat), $off, 0);
    }
}
