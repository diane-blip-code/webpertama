# Perbaikan Sistem Kerupuk Nalar Rasa

Cara pakai: timpa folder `kerupuk` lama dengan folder ini. Database lama **tidak perlu di-import ulang** —
kolom & index baru ditambahkan otomatis saat web dibuka (fungsi `pastikan_skema()` di `fungsi.php`).
Untuk instalasi baru, `kerupuk_nalar.sql` sudah diperbarui.

Catatan: setelah update, semua orang perlu login ulang sekali (token "Remember me" sekarang disimpan ter-hash).

## Keamanan
- **CSRF**: semua form POST dan tombol Hapus kini memakai token otomatis (disisipkan lewat output buffer di `fungsi.php`,
  jadi halaman tidak perlu diubah satu per satu). Dulu situs lain bisa menghapus data / mengubah status lewat link tersembunyi.
- **Login**: pesan error disamakan ("Username atau password salah") supaya username tidak bisa ditebak;
  akun dikunci 5 menit setelah 5x salah password; hash password diperbarui otomatis bila perlu.
- **Remember me**: token disimpan dalam bentuk hash SHA-256, diganti tiap dipakai, dan dicabut saat password diganti.
- **Sesi**: cookie `HttpOnly` + `SameSite=Lax`, strict mode, ID sesi diganti saat login; sesi bertahan 8 jam kerja.
- **Hak akses**: halaman pekerja yang tidak terdaftar di `$menu` kini ditolak (dulu terbuka untuk semua yang login, termasuk pelanggan).
  Sales hanya bisa mencatat pembayaran & mengubah status pengiriman **distribusi miliknya sendiri**, dan tidak bisa
  mencatat distribusi atas nama sales lain. Status penggantian produk hanya bisa diubah admin/gudang.
  Admin terakhir tidak bisa dihapus.
- **Upload foto produk**: dicek benar-benar gambar (bukan hanya nama file), maks 3 MB, nama file unik.
  Folder `uploads/` diberi `.htaccess` yang mematikan eksekusi PHP.
- Header keamanan (anti clickjacking, nosniff), `h()` kini juga meng-escape tanda kutip tunggal,
  query mentah di `logout.php` & `pesanan_masuk.php` diganti prepared statement.

## Integritas data & stok
- **Kode invoice dijamin unik** (INV + tanggal + nomor ID 5 digit) + UNIQUE index. Dulu memakai `rand(10,99)` dan bisa kembar.
- **Pesanan batal tidak bisa diaktifkan lagi.** Dulu: batal → stok dikembalikan → diubah ke "diproses" lagi → barang
  terkirim padahal stoknya sudah dijual ke orang lain.
- Batal, ubah status, pembayaran, stok keluar, dan penyelesaian penggantian kini berjalan di dalam **transaksi database
  dengan penguncian baris** — tidak ada lagi stok kembali dobel atau pembayaran melebihi tagihan saat diklik bersamaan.
- **Uang muka distribusi**: dulu jumlah di tabel `pembayaran` bisa lebih besar dari kolom `terbayar` (laporan kas tidak cocok).
  Sekarang dibatasi sisa tagihan lewat fungsi yang sama dengan halaman Pembayaran.
- **Pesanan online yang tidak dibayar** dan tidak mengirim bukti sampai lewat batas bayar (2 hari) kini **dibatalkan otomatis**
  dan stoknya dikembalikan — dulu stok tertahan selamanya.
- Gudang hanya bisa "Siapkan" pesanan online yang sudah lunas atau sudah ada bukti transfernya.
- Validasi isian: tanggal (tidak boleh di masa depan / format salah), metode bayar, status, jumlah, sisa batch stok
  (0 s/d jumlah masuk), harga produk > 0, username & password saat daftar.
- Zona waktu PHP & MySQL disamakan ke WIB (Asia/Jakarta), supaya tanggal transaksi, jatuh tempo, dan kedaluwarsa tidak bergeser.

## Performa & kenyamanan
- Index baru di `penjualan` (tanggal, sales, pelanggan, outlet, status, kode), `stok_batch` (FIFO), `stok_keluar`, `pembayaran`
  — dashboard, laporan, dan sinkron laporan harian jadi jauh lebih ringan seiring data bertambah.
- Halaman Stok Masuk, Stok Keluar, Pengadaan, dan Pesanan Masuk kini redirect setelah simpan (refresh tidak menyimpan dobel)
  dan memakai notifikasi toast seperti halaman lain.
- Pesan error tidak lagi menampilkan detail error database ke pengguna.
