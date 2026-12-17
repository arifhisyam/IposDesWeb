# IposWeb 4.0

Versi web dari **Program Toko iPos 4.0**, aplikasi POS (kasir) dan akuntansi untuk toko, grosir, dan distributor. Tampilannya mengikuti iPos desktop: menu ribbon, tab kerja (MDI), toolbar aksi, dan form bergaya Windows. Semua label memakai Bahasa Indonesia.

Versi aplikasi: **4.0.9.0** (Edisi Profesional Web).

---

## Daftar Isi

1. [Fitur](#fitur)
2. [Teknologi](#teknologi)
3. [Kebutuhan Sistem](#kebutuhan-sistem)
4. [Instalasi](#instalasi)
5. [Menjalankan Aplikasi](#menjalankan-aplikasi)
6. [Login Pertama](#login-pertama)
7. [Konfigurasi `.env`](#konfigurasi-env)
8. [Database: Utama dan Database Data](#database-utama-dan-database-data)
9. [Hak Akses User](#hak-akses-user)
10. [Laporan](#laporan)
11. [Backup, Restore, dan Kosongkan Data](#backup-restore-dan-kosongkan-data)
12. [Aturan Akuntansi](#aturan-akuntansi)
13. [Pengujian](#pengujian)
14. [Struktur Proyek](#struktur-proyek)
15. [Panduan Pengembangan](#panduan-pengembangan)
16. [Pemecahan Masalah](#pemecahan-masalah)

---

## Fitur

### Master Data
- **Item:** daftar item, item baru, multi satuan dan konversi, multi harga (per qty, level, satuan), item rakitan, item serial, dan gambar item.
- **Alat item:** kartu stok, cetak barcode, datasheet harga jual, dan diskon periode.
- **Relasi:** supplier, pelanggan, sales, grup pelanggan, dan point pelanggan.
- **Data pendukung:** satuan, jenis, merek, gudang/dept, bank, e-money, wilayah, dan sandi harga.

### Pembelian
- Pesanan pembelian (PO), pembelian dengan DP dan harga pokok rata-rata, serta retur pembelian.
- Pembayaran hutang, status pelunasan BG/Cek, saldo awal hutang, dan history harga beli.
- Jatuh tempo faktur otomatis mengikuti setting supplier.

### Penjualan
- Pesanan penjualan dan penawaran harga, faktur penjualan back office, dan retur penjualan.
- **Kasir (POS):** terminal kasir, struk mini printer, cash drawer, dan customer display.
- Pembayaran piutang, status BG/Cek, point penjualan, komisi sales, dan ekspor CSV faktur pajak keluaran.

### Persediaan
- Item masuk, item keluar, transfer item antar gudang, stok opname, dan saldo awal item.
- Stok minimum dan mutasi item.

### Akuntansi
- Daftar perkiraan, setting perkiraan, dan saldo awal perkiraan, piutang, serta hutang.
- **Kas Masuk, Kas Keluar, Transfer Kas:** jurnal dibuat otomatis.
- **Jurnal Umum:** jurnal manual atau penyesuaian, wajib seimbang.
- Semua transaksi modul lain (beli, jual, retur, pembayaran, persediaan) otomatis memposting jurnal dengan referensi ke dokumen sumbernya.

### Proses Data
- **Proses Bulanan:** hitung ulang saldo stok dan saldo akun per bulan, lalu kunci periode.
- **Proses Tahunan:** tutup buku (closing entry ke Laba Ditahan) dan carry-forward saldo ke tahun berikutnya.
- Kunci periode bisa dibuka kembali oleh user berizin. Siapa dan kapan dibuka dicatat.

### Laporan
- **Master:** item, item multi harga, supplier, pelanggan, sales.
- **Pembelian dan Penjualan:** pesanan, transaksi, retur, per item, per wilayah, komisi sales, pembayaran kartu dan e-money, point pelanggan.
- **Grafik analisa:** penjualan item terbaik, harian, bulanan, dan kedatangan pelanggan.
- **Hutang dan Piutang:** beredar, umur (aging), buku bantu, mutasi, per transaksi, pembayaran, per sales, per wilayah.
- **Persediaan:** mutasi, item masuk/keluar/opname/transfer, item serial, history serial.
- **Akuntansi:** daftar perkiraan, kas, laba jual, daftar jurnal, jurnal tidak seimbang, buku besar, neraca saldo, neraca lajur, neraca, laba rugi, dan laba rugi YTD.

### Pengaturan
- Kelompok akses user (7 tab hak akses), daftar user, dan data perusahaan (kop, logo, NPWP).
- Pengaturan umum, periode akuntansi, nomor transaksi, nomor master, mini printer, customer display, tema (Classic Blue, Silver, Dark/Pro), dan informasi sistem.
- Import/Export Excel (item, supplier, pelanggan, saldo awal) dan import dari program lama (iPos 3.x).
- Koneksi database, buat dan hapus database, backup, restore, dan kosongkan data transaksi.

---

## Teknologi

| Bagian | Teknologi |
|--------|-----------|
| Backend | Laravel 13 (PHP 8.3+) |
| Frontend | Inertia.js 3 + React 19 (JSX) |
| Styling | Tailwind CSS 4 |
| Build | Vite |
| Database | SQLite (bawaan), MySQL/MariaDB, PostgreSQL |
| Test | PHPUnit (feature test) |

---

## Kebutuhan Sistem

- PHP **8.3** atau lebih baru, dengan ekstensi `pdo_sqlite`, `sqlite3`, `mbstring`, `openssl`, `fileinfo`, `zip`, dan `gd`.
- Untuk MySQL atau PostgreSQL, tambahkan `pdo_mysql` atau `pdo_pgsql`.
- Composer 2.
- Node.js 20+ dan npm.

---

## Instalasi

### Cara cepat

```bash
composer run setup
php artisan db:seed
```

`composer run setup` menjalankan `composer install`, menyalin `.env.example` ke `.env`, membuat `APP_KEY`, menjalankan migration, `npm install`, dan `npm run build`. `php artisan db:seed` mengisi data awal.

### Cara manual

```bash
composer install
npm install
cp .env.example .env          # Windows PowerShell: Copy-Item .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan storage:link      # agar logo, gambar item, dan background bisa tampil
npm run build
```

Bila file `database/database.sqlite` belum ada, `php artisan migrate` akan menawarkan untuk membuatnya.

### Data awal (seeder)

`php artisan db:seed` mengisi:
- Katalog hak akses, kelompok **Administrator**, **Kasir**, dan **Staf Gudang**.
- Akun contoh `admin` dan `kasir` (lihat [Login Pertama](#login-pertama)).
- Data pendukung (satuan, gudang, bank, dan lain-lain), contoh relasi, dan bagan perkiraan (akun).
- Profil koneksi `dbkasir (Database Utama)`.

---

## Menjalankan Aplikasi

**Mode pengembangan** (server PHP dan Vite dengan hot reload):

```bash
composer run dev
```

Atau jalankan terpisah di dua terminal:

```bash
php artisan serve
npm run dev
```

**Tanpa hot reload**, cukup `npm run build` sekali lalu `php artisan serve`.

Buka `http://localhost:8000`.

---

## Login Pertama

1. Halaman pertama adalah **Koneksi Database**. Pilih `dbkasir (Database Utama)` lalu klik **Pilih**.
2. Login dengan akun bawaan seeder:

   | User | Password | Kelompok |
   |------|----------|----------|
   | `admin` | `admin` | Administrator (akses penuh) |
   | `kasir` | `kasir` | Kasir |

3. **Segera ganti password** lewat **Pengaturan → Data User → Daftar User**.
4. Isi **Pengaturan → Data Perusahaan** (nama toko, alamat, telepon, NPWP, logo). Data ini dipakai di kop laporan, faktur, dan struk.

> Akun bawaan ini hanya untuk awal pemakaian. Jangan biarkan password default di lingkungan nyata.

---

## Konfigurasi `.env`

| Variabel | Bawaan | Keterangan |
|----------|--------|------------|
| `APP_NAME` | `"IPOS 4.0"` | Nama aplikasi. Wajib diberi tanda kutip bila mengandung spasi. |
| `APP_URL` | `http://localhost:8000` | URL aplikasi. |
| `APP_LOCALE` | `id` | Bahasa pesan validasi dan nama bulan. |
| `APP_FAKER_LOCALE` | `id_ID` | Locale data contoh. |
| `DB_CONNECTION` | `sqlite` | Koneksi **database utama**. |
| `DB_DATABASE` | `database/database.sqlite` | File atau nama database utama. |
| `SESSION_DRIVER` | `database` | Session disimpan di database utama. |
| `CACHE_STORE` | `database` | Cache disimpan di database utama. |
| `IPOS_BACKUP_DIR` | `storage/app/private/backups` | Folder file backup otomatis (sebelum restore dan sebelum kosongkan data). |
| `IPOS_FILE_TIMEZONE` | `Asia/Jakarta` | Zona waktu cap waktu pada nama file backup. |

Info produk (nama, edisi, versi) ada di `config/ipos.php`.

---

## Database: Utama dan Database Data

IposWeb bisa mengelola beberapa database, misalnya satu per toko atau cabang, seperti iPos desktop.

| Peran | Isi |
|-------|-----|
| **Database utama** (`DB_CONNECTION`, profil `dbkasir`) | Profil koneksi, session login, cache, dan queue. Peran ini tidak pernah berpindah. |
| **Database data** (yang dipilih di Koneksi Database) | User dan hak akses, master, transaksi, jurnal, pengaturan, dan data perusahaan. |

Database utama juga bisa dipakai sebagai database data (pilih `dbkasir`).

**Cara kerja:**
- Middleware `UseSelectedDatabase` memasang database yang dipilih sebagai koneksi default di setiap request. Semua baca/tulis, termasuk login, laporan, import, backup, restore, dan kosongkan data, mengenai database itu.
- **Buat Database Baru** membuat file SQLite di `database/profiles/`, menjalankan semua migration, dan mengisi data awal (termasuk akun `admin`/`admin`).
- **Memilih database** juga menjalankan migration yang belum ada. Database lama otomatis ikut terbarui.
- **Pindah database wajib login ulang**, karena tiap database punya user sendiri.
- **Database MySQL/PostgreSQL:** buat database kosongnya dulu di server, lalu daftarkan lewat **Konfigurasi Server Database**. Password koneksi disimpan terenkripsi.
- **Hapus Database:** hanya untuk user berizin, dan nama database harus diketik untuk konfirmasi. Database utama dan database yang sedang aktif tidak bisa dihapus. File hanya ikut terhapus bila berada di `database/profiles/`.

---

## Hak Akses User

- Hak akses diatur per **kelompok user** di **Pengaturan → Kelompok Akses User**. Ada 7 tab: Master Data, Transaksi, Laporan, Tampilan Menu, Pengaturan & Lainnya (2 tab), dan Akses Akun Buku Besar.
- Tiap modul punya izin **Buka, Baru, Ubah, Hapus**, dan **Cetak**.
- **Middleware Laravel** (`permission:modul,aksi`) adalah penjaga utama. Akses tanpa izin ditolak dengan status 403. Menyembunyikan menu di ribbon dan tombol di toolbar hanya untuk kenyamanan tampilan.
- **Akses Akun Buku Besar** membatasi akun kas, bank, dan perkiraan yang boleh dilihat dan dipakai di form serta laporan.
- User nonaktif tidak bisa login. Kelompok Administrator (super admin) melewati semua pengecekan.

---

## Laporan

Semua laporan memakai satu layanan laporan (`app/Services/Reports`). Satu definisi laporan dipakai untuk semua format keluaran.

- **Filter** sesuai iPos: periode, gudang, supplier/pelanggan, sales, wilayah, jenis/merek, akun, dan lain-lain. Filter dikirim lewat query string, jadi halaman bisa di-bookmark dan di-refresh.
- **Preview** tabel di layar dengan subtotal dan grand total.
- **Cetak / PDF** dengan kop perusahaan, lewat dialog cetak browser.
- **Export CSV** yang bisa dibuka di Excel.

Menu laporan ada di tab **Laporan** pada ribbon. Tiap kelompok berupa tombol dengan dropdown (▾).

---

## Backup, Restore, dan Kosongkan Data

Menu ada di **Pengaturan → Database**. Semua operasi bekerja pada **database yang sedang dipilih**.

| Fitur | Keterangan |
|-------|------------|
| **Backup Database** | Unduh `.sql` (semua driver) atau `.sqlite` (khusus SQLite). |
| **Restore Database** | Memulihkan dari file backup aplikasi ini. Wajib mengetik `RESTORE` dan mencentang peringatan. Kondisi sebelum restore otomatis disimpan sebagai `pre-restore-*`. Setelah restore, user harus login ulang. |
| **Kosongkan Data** | Menghapus semua transaksi, jurnal, saldo awal, kunci periode, dan counter nomor transaksi. Master data tetap utuh. Backup `.sql` dibuat lebih dulu (gagal backup berarti tidak ada data yang dihapus), dan penghapusan berjalan dalam satu transaksi database. File backup bisa diunduh setelah proses selesai. |

File `.sql` hasil backup aplikasi hanya berisi perintah `DELETE` + `INSERT`. Restore menolak file `.sql` yang bukan buatan aplikasi ini.

> Selalu backup sebelum Restore, Kosongkan Data, atau Proses Tahunan.

---

## Aturan Akuntansi

Aturan berikut dijaga di tingkat service, bukan hanya di tampilan:

- **Double entry:** total debit wajib sama dengan total kredit. Perbandingan memakai presisi sen, bukan float mentah.
- **Jurnal otomatis** hanya bisa diubah lewat dokumen sumbernya. Jurnal manual atau penyesuaian bisa diubah di Jurnal Umum.
- **Penguncian periode:** transaksi di bulan yang sudah dikunci atau tahun yang sudah ditutup tidak bisa dibuat, diubah, atau dihapus.
- **Persamaan neraca:** `Aktiva = Kewajiban + Modal + Laba Berjalan`.
- Proses Bulanan dan Tahunan **idempoten**: dijalankan ulang tidak menggandakan saldo atau closing entry.

---

## Pengujian

```bash
php artisan test
```

- Feature test ada di `tests/Feature/`, satu file per fase atau fitur. Isinya meliputi auth, koneksi database, master, pembelian, penjualan, POS, persediaan, akuntansi, laporan, hak akses, utilitas, kosongkan data, dan perpindahan database.
- Test memakai SQLite `:memory:` (lihat `phpunit.xml`). Database kerja tidak tersentuh.
- Menjalankan satu file test: `php artisan test --filter=DatabaseSwitchTest`.

**Definition of Done** setiap perubahan:
1. `npm run build` berhasil tanpa error.
2. `php artisan test` lulus 100%.

---

## Struktur Proyek

```
app/
  Http/
    Controllers/        Controller per modul (Master, Pembelian, Penjualan, Persediaan,
                        Akuntansi, Laporan, Pengaturan, ...)
    Middleware/         CheckPermission, EnsureDatabaseSelected, UseSelectedDatabase,
                        EnsureUserActive, HandleInertiaRequests
    Requests/           Form Request (validasi input)
  Models/               Model Eloquent
  Services/             Logika bisnis (posting jurnal, stok, penutupan periode,
                        penomoran, backup, import, ...)
    Reports/            Layanan laporan: registry + definisi per laporan
config/ipos.php         Info produk, folder backup
database/
  migrations/           Skema (kompatibel SQLite, bisa di-rollback)
  seeders/              Data awal (hak akses, user, master pendukung, perkiraan)
  profiles/             File SQLite database tambahan (dibuat dari Koneksi Database)
lang/id/                Terjemahan pesan validasi Bahasa Indonesia
resources/js/
  Components/Desktop/   RibbonLayout, ActionToolbar, DataTable, dialog, Letterhead (kop)
  Pages/                Halaman Inertia per modul
routes/web.php          Semua route beserta middleware hak akses
tests/Feature/          Feature test
CLAUDE.md               Panduan kerja dan aturan pengembangan per fase
```

---

## Panduan Pengembangan

Ringkasan dari [CLAUDE.md](CLAUDE.md):

- **Inertia:** halaman dirender dengan `Inertia::render()`. Jangan membuat REST API terpisah untuk halaman biasa. Gunakan `useForm`, `router`, dan `Link`.
- **Download file** (PDF, CSV, backup) memakai link biasa, bukan request Inertia.
- **Logika bisnis** ditaruh di Service. Operasi yang menulis lebih dari satu tabel wajib dibungkus `DB::transaction()`.
- **Validasi** memakai Form Request. Upload dibatasi tipe dan ukuran file.
- **Styling** hanya memakai utility class Tailwind dan komponen yang sudah ada. Tema diterapkan lewat class/variable di root layout.
- **Migration** baru harus bisa di-rollback dan kompatibel dengan SQLite.
- **Tampilan** mengikuti screenshot iPos asli: susunan kolom, label, dan urutan field.
- Jangan menghapus atau melemahkan test supaya lulus. Perbaiki kodenya.

---

## Pemecahan Masalah

| Gejala | Penyebab dan solusi |
|--------|---------------------|
| `The environment file is invalid` | Nilai `.env` yang mengandung spasi harus diberi tanda kutip, misalnya `APP_NAME="IPOS 4.0"`. |
| Halaman putih atau aset tidak termuat | Jalankan `npm run build`, atau `npm run dev` saat pengembangan. |
| Logo atau gambar item tidak tampil | Jalankan `php artisan storage:link`. |
| Selalu kembali ke halaman Koneksi Database | Database belum dipilih di session ini. Pilih database lalu login. |
| Setelah memilih database diminta login lagi | Memang disengaja. Tiap database punya user sendiri. |
| Kop atau struk menampilkan nama "Laravel" | Isi nama toko di **Pengaturan → Data Perusahaan**. |
| Menu atau tombol tidak muncul, atau muncul 403 | Kelompok user belum diberi izin. Atur di **Kelompok Akses User**. |
| Pesan masih berbahasa Inggris | Pastikan `APP_LOCALE=id`, lalu jalankan `php artisan config:clear`. |
| Database baru gagal disiapkan | Periksa izin tulis folder `database/profiles/`. Untuk MySQL/PostgreSQL, pastikan database sudah dibuat dan user koneksinya boleh membuat tabel. |
