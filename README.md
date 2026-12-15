# IposWeb 4.0

Versi web dari aplikasi POS & akuntansi **iPos**. Tampilan mengikuti iPos desktop (ribbon, tab kerja, form ala Windows), dengan fitur master data, pembelian, penjualan, persediaan, akuntansi, laporan, dan administrasi.

## Teknologi

- **Backend:** Laravel 13 (PHP ^8.3)
- **Frontend:** Inertia.js + React 19 (JSX) + Tailwind CSS 4, di-build dengan Vite
- **Database:** SQLite (default); SQL lain lewat halaman *Koneksi Database*

## Fitur Utama

| Modul | Isi |
|-------|-----|
| Master Data | Item, supplier, pelanggan, sales, grup pelanggan, point, wilayah, satuan, jenis, merek, gudang, bank, e-money |
| Pembelian | Pesanan, pembelian, retur, history harga, pembayaran hutang, status BG/Cek |
| Penjualan | Pesanan, penjualan, kasir, retur, pembayaran piutang, point, CSV faktur pajak |
| Persediaan | Item masuk/keluar, transfer, stok opname, saldo awal, stok minimum, mutasi |
| Akuntansi | Daftar perkiraan, jurnal, kas masuk/keluar/transfer, saldo awal, setting perkiraan |
| Proses Data | Proses bulanan (kunci periode) dan tahunan (tutup buku) |
| Laporan | Laporan operasional, hutang/piutang, persediaan, kas, jurnal, buku besar, neraca, laba rugi, dan grafik analisa. Preview, cetak, dan export |
| Pengaturan | Kelompok akses user (hak akses granular), user, data perusahaan, pengaturan umum, penomoran transaksi, printer, customer display, tema, import/export Excel, import dari iPos 3.x, backup/restore database |

## Instalasi

Prasyarat: PHP 8.3+, Composer, Node.js, dan npm.

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
npm run build
```

Jalankan aplikasi:

```bash
php artisan serve
```

Lalu buka `http://localhost:8000`. Untuk pengembangan frontend dengan hot reload, jalankan `npm run dev` di terminal lain.

### Akun awal

Seeder membuat akun contoh untuk pengembangan: `admin` / `admin` dan `kasir` / `kasir`. **Ganti password ini sebelum dipakai di lingkungan nyata.**

## Pengujian

```bash
php artisan test
```

Sebelum dianggap selesai, `npm run build` dan seluruh `php artisan test` harus lulus.

## Struktur Singkat

```
app/                  Controller, Service (logika bisnis), Model, Form Request
database/             Migration dan seeder
resources/js/
  Components/Desktop/ RibbonLayout, ActionToolbar, tabel, dialog
  Pages/              Halaman Inertia per modul
routes/web.php        Semua route aplikasi
tests/                Feature test per fase
```

## Aturan Pengembangan

Panduan kerja, aturan akuntansi (double entry, penguncian periode, dll.), dan definisi selesai tiap fase ada di [CLAUDE.md](CLAUDE.md).

## Catatan

- Hak akses dijaga oleh middleware Laravel; menyembunyikan menu di ribbon hanya untuk kenyamanan tampilan.
- Operasi berbahaya (restore, hapus database, buka kunci periode, proses tahunan) dibatasi permission dan meminta konfirmasi.
- Backup rutin sebelum Restore atau Proses Tahunan sangat disarankan.
