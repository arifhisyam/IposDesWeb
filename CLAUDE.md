# CLAUDE.md — IposWeb 4.0

Panduan kerja untuk Claude saat melanjutkan pengembangan **IposWeb 4.0**, versi web dari aplikasi POS & akuntansi iPos. File ini berlaku untuk Fase 6 sampai Fase 8B.

---

## 1. Konteks Proyek

- **Folder kerja:** semua perubahan dilakukan di dalam `IposWeb_4.0/`. Jangan mengubah file di luar folder ini.
- **Stack:** Laravel (PHP) + **Inertia.js** + React (JSX) + **Tailwind CSS**, di-build dengan Vite lewat `npm run build`. Database default memakai SQLite, dengan dukungan SQL lain lewat halaman Koneksi Database (Fase 1).
  - **Inertia:** halaman dirender dari controller dengan `Inertia::render('Folder/NamaHalaman', [...props])`. Jangan membuat REST API terpisah atau fetch manual untuk halaman biasa. Gunakan `useForm`, `router.get/post/put/delete`, dan `Link` dari `@inertiajs/react`.
  - **Filter daftar dan laporan:** kirim filter lewat query string (`router.get(url, filters, { preserveState: true, preserveScroll: true, replace: true })`) supaya halaman bisa di-bookmark dan di-refresh.
  - **Data bersama** (user login, permission, data perusahaan, tema, flash message) dibagikan lewat `HandleInertiaRequests::share()`. `RibbonLayout.jsx` dan `ActionToolbar.jsx` membaca permission dari `usePage().props`.
  - **Error validasi** memakai mekanisme bawaan Inertia (`form.errors`). Jangan membuat penanganan error sendiri.
  - **Download file** (PDF, Excel/CSV, backup database) tidak boleh lewat request Inertia. Gunakan link atau `window.location` biasa ke route yang mengembalikan response download.
  - **Tailwind:** styling hanya memakai utility class Tailwind dan komponen yang sudah ada. Jangan menambah file CSS baru atau library UI lain tanpa alasan kuat. Tema (Classic Blue, Silver, Dark/Pro, Fase 8B) diterapkan lewat class atau CSS variable di root layout, bukan dengan menduplikasi komponen.
  - **Cetak:** gunakan varian `print:` dari Tailwind untuk menyembunyikan ribbon dan toolbar saat print.
- **Komponen UI utama yang sudah ada:**
  - `RibbonLayout.jsx`: menu ribbon utama, mengatur tampil atau sembunyinya menu.
  - `ActionToolbar.jsx`: toolbar aksi (Tambah, Edit, Hapus, Cetak, Export, dst.).
- **Referensi visual:** setiap fitur wajib mengikuti screenshot iPos asli di folder referensi:
  - `Akutansi/` untuk transaksi akuntansi (Fase 6)
  - `Proses Data/` untuk proses bulanan dan tahunan (Fase 6)
  - `Laporan/` untuk seluruh laporan dan grafik (Fase 7A–7C)
  - `Pengaturan/` untuk administrasi, pengaturan, dan utilitas (Fase 8A–8B)

  Sebelum membuat halaman baru, **buka dan pelajari screenshot referensinya**. Ikuti susunan kolom, filter, label, dan urutan field. Label UI ditulis dalam Bahasa Indonesia, sama seperti referensi.

---

## 2. Aturan Kerja Umum

1. **Baca kode yang sudah ada dulu.** Ikuti pola model, controller, service, route, komponen daftar/form, dan test dari fase sebelumnya. Jangan membuat pola baru jika pola lama sudah tersedia.
2. **Pola layar:** setiap modul transaksi terdiri dari **Daftar** (tabel, filter, pencarian, ActionToolbar) dan **Form** (tambah/edit/lihat).
3. **Logika bisnis ditaruh di Service class**, bukan di controller. Semua operasi yang menulis lebih dari satu tabel wajib dibungkus `DB::transaction()`.
4. **Migration baru** harus bisa di-rollback dan kompatibel dengan SQLite.
5. **Jangan menghapus atau melemahkan test yang sudah ada** supaya test lulus. Perbaiki kodenya.
6. **Akhir setiap fase (Definition of Done):**
   - `npm run build` berhasil tanpa error.
   - `php artisan test` lulus 100%, termasuk test dari fase-fase sebelumnya.
   - Berikan ringkasan singkat: file yang dibuat/diubah, migration baru, dan hal yang belum selesai atau diasumsikan.

---

## 3. Aturan Akuntansi (Invarian Wajib)

Aturan berikut tidak boleh dilanggar oleh fitur apa pun:

- **Double entry:** setiap jurnal wajib **Total Debit == Total Kredit**. Tolak penyimpanan jika tidak seimbang. Bandingkan nilai dengan presisi desimal yang konsisten, jangan memakai float mentah.
- **Posting otomatis:** Kas Masuk, Kas Keluar, Transfer Kas, dan transaksi dari modul lain (pembelian, penjualan, retur, pembayaran hutang/piutang, persediaan) wajib menghasilkan jurnal dengan referensi ke dokumen sumbernya (tipe sumber + id/nomor).
- **Jurnal otomatis** hanya boleh diubah lewat dokumen sumbernya. **Jurnal manual/penyesuaian** boleh diubah di Jurnal Umum.
- **Penguncian periode:** transaksi dengan tanggal di dalam periode yang sudah dikunci (Proses Bulanan) atau tahun yang sudah ditutup (Proses Tahunan) **tidak boleh dibuat, diubah, atau dihapus**. Cek ini di tingkat service atau validasi, bukan hanya di UI.
- **Persamaan neraca:** `Aktiva = Kewajiban + Modal + Laba Berjalan`.
- **Hak akses akun:** setelah Fase 8A, akun kas/bank/perkiraan yang bisa dipakai dan dilihat dibatasi oleh pengaturan *Akses Akun Buku Besar* milik kelompok user.

---

## 4. Fase 6 — Transaksi Akuntansi & Proses Tutup Periode

| # | Fitur | Referensi | Inti Logika |
|---|-------|-----------|-------------|
| 1 | Daftar & Form **Kas Masuk** | `Akutansi/10 - Daftar Kas Masuk.png` | Terima kas/bank dari akun pendapatan atau akun lain. Posting jurnal: Debit Kas/Bank, Kredit akun lawan. |
| 2 | Daftar & Form **Kas Keluar** | `Akutansi/11 - Daftar Kas Keluar.png` | Pengeluaran biaya atau operasional dari akun kas/bank. Posting jurnal: Debit akun biaya, Kredit Kas/Bank. |
| 3 | Daftar & Form **Transfer Kas** | `Akutansi/12 - Daftar Kas Transfer.png` | Pindah dana antar kas/bank. Posting jurnal: Debit akun tujuan, Kredit akun asal. Akun asal dan tujuan tidak boleh sama. |
| 4 | Daftar & Form **Jurnal Umum** | `Akutansi/13 - Daftar Jurnal.png` | Tampilkan semua jurnal (manual dan otomatis dari semua modul) dengan filter sumber. Tambah/edit jurnal penyesuaian dengan validasi Debit == Kredit. |
| 5 | **Proses Bulanan** | `Proses Data/01 - Proses Bulanan.png` | Hitung ulang dan konsolidasi saldo akhir stok dan saldo akhir akun per bulan. Kunci periode bulan tersebut. |
| 6 | **Proses Tahunan** | `Proses Data/02 - Proses Tahunan.png` | Tutup buku: closing entry Pendapatan, HPP, dan Biaya ke Laba Ditahan/Modal. Carry-forward saldo neraca dan stok ke tahun buku baru. |

**Catatan implementasi:**
- Proses Bulanan dan Tahunan harus **idempoten**: dijalankan ulang tidak boleh menggandakan saldo atau closing entry.
- Sediakan cara membuka kunci periode (dengan hak akses khusus) bila diperlukan, dan catat siapa serta kapan.
- Setelah Proses Tahunan, saldo akun nominal (pendapatan/biaya) di tahun baru = 0, dan saldo awal akun riil = saldo akhir tahun sebelumnya.

**Feature Test wajib:** Kas Masuk, Kas Keluar, Transfer Kas (jurnal terbentuk dan seimbang), Jurnal Umum (tolak jurnal tidak seimbang), Proses Bulanan (saldo benar, periode terkunci, transaksi di periode terkunci ditolak), Proses Tahunan (closing entry benar, carry-forward saldo dan stok benar).

---

## 5. Fase 7 — Layanan Laporan

### 5.1 Arsitektur Laporan (berlaku untuk 7A, 7B, 7C)

Bangun satu **layanan laporan** yang dipakai ulang oleh semua laporan. Setiap laporan wajib mendukung:

1. **Filter dinamis:** periode tanggal, gudang, supplier/pelanggan, sales, wilayah, jenis/merek item, akun, dst., sesuai screenshot referensi.
2. **Preview tabel** di layar, dengan subtotal dan grand total bila ada di referensi.
3. **Cetak Print/PDF** dengan kop perusahaan (nama, alamat, logo dari Data Perusahaan, Fase 8A).
4. **Export Excel/CSV**.

Pisahkan **query/perhitungan** (class report per laporan) dari **renderer** (tabel, PDF, Excel), supaya satu query dipakai oleh semua format output. Hindari N+1 query dan gunakan agregasi di database.

### 5.2 Fase 7A — Laporan Operasional & Grafik (`Laporan/01`–`25`)

- **Master Data:** Data Item (`01`), Data Item Multi Harga (`02`), Data Supplier (`03`), Data Pelanggan (`04`), Data Sales (`05`).
- **Pembelian:** Pesanan Pembelian (`06`), Pembelian (`07`), Retur Beli (`08`), Pembelian per Item (`09`).
- **Penjualan, Komisi, Pembayaran & Point:** Pesanan Penjualan (`10`), Penjualan (`11`–`12`), Retur Penjualan (`13`), Penjualan per Item (`14`), Retur Penjualan per Item (`15`), Penjualan per Wilayah Pelanggan (`16`), Penjualan per Wilayah Format Jenis Merek (`17`), **Komisi Sales** (`18`), **Pembayaran Kartu Debit & Kredit** (`19`), Pembayaran E-Money (`20`), Point Pelanggan (`21`).
- **Grafik Analisa:** Penjualan per Item (`22`), Penjualan Harian (`23`), Penjualan Bulanan (`24`), Kedatangan Pelanggan (`25`).

**Feature Test:** akurasi query dan filter untuk setiap kelompok laporan di atas.

### 5.3 Fase 7B — Hutang, Piutang & Persediaan (`Laporan/27`–`58`)

- **Hutang:** Hutang Beredar (`27`–`28`), Umur Hutang/Aging (`29`), Buku Bantu Hutang (`30`), Mutasi Hutang (`31`), Buku Hutang per Transaksi (`32`/`41`), Pembayaran Hutang (`33`/`42`).
- **Piutang:** Piutang Beredar (`34`–`35`/`43`–`44`), Piutang per Sales (`36`/`45`), Piutang Wilayah (`37`/`46`), Umur Piutang/Aging (`38`), Buku Bantu Piutang (`39`/`47`), Mutasi Piutang (`40`/`48`), Buku Piutang per Transaksi (`49`), Pembayaran Piutang (`50`).
- **Persediaan:** Mutasi Item (`51`/`58`), Item Masuk (`52`), Item Keluar (`53`), Item Opname (`54`), Item Transfer (`55`), Item Serial (`56`), History Serial (`57`).

**Catatan:** Aging dihitung dari tanggal jatuh tempo terhadap tanggal acuan laporan, dengan bucket sesuai referensi (mis. belum jatuh tempo, 1–30, 31–60, 61–90, >90 hari). Mutasi memakai rumus: saldo awal + masuk − keluar = saldo akhir.

**Feature Test:** perhitungan aging hutang/piutang, mutasi stok, dan tracking serial.

### 5.4 Fase 7C — Laporan Akuntansi & Keuangan (`Laporan/59`–`77`)

- Daftar Perkiraan (`59`).
- **Kas:** Kas Masuk (`61`), Kas Keluar (`62`), Kas Transfer (`63`).
- **Analisa Laba Jual:** Laba per Item (`65`), Laba per Penjualan (`66`).
- **Jurnal:** Daftar Jurnal (`68`), Analisa Jurnal Tidak Seimbang (`69`).
- **Buku Besar & Neraca Kerja:** Buku Besar per akun (`71`), Neraca Saldo (`72`), Neraca Lajur/Worksheet (`73`).
- **Laporan Keuangan:** Neraca Perusahaan (`75`), Laba Rugi (`76`), Laba Rugi YTD (`77`).

**Feature Test:** keseimbangan Neraca (`Aktiva = Kewajiban + Modal + Laba Berjalan`), Laba Rugi periode dan YTD, dan Neraca Saldo (total debit = total kredit).

---

## 6. Fase 8A — Administrasi Perusahaan, User & Hak Akses (`Pengaturan/01`–`18`)

1. **Kelompok Akses User** (`01`, `11`–`16`): matrix permission granular dengan 7 tab: Master Data (`01`), Transaksi (`11`), Laporan (`12`), Tampilan Menu (`13`), Pengaturan & Lainnya 1 (`14`), Pengaturan & Lainnya 2 (`15`), **Akses Akun Buku Besar** (`16`).
   - Terapkan pengecekan permission di **middleware Laravel** (wajib; ini lapisan keamanan utama).
   - Sembunyikan menu di `RibbonLayout.jsx` dan tombol di `ActionToolbar.jsx` sesuai permission (hanya UX, bukan pengganti middleware).
   - Akses Akun Buku Besar membatasi akun kas/bank/perkiraan yang boleh dilihat dan dipakai di form dan laporan.
2. **Daftar User** (`02`): CRUD user, assign kelompok akses, reset password, status aktif. User nonaktif tidak bisa login.
3. **Data Perusahaan** (`03`): nama toko/perusahaan, alamat, telepon, NPWP, logo (dipakai di kop faktur, struk, dan laporan), status aktivasi.
4. **Pengaturan Umum & Periode** (`04`–`10`): Umum 1 & 2, Penjualan, Opsi Login Database, Ganti Background (upload atau pilih gambar workspace), System, Periode Akuntansi.
5. **Pengaturan Nomor Transaksi** (`17`): format prefix, panjang digit, reset bulanan/tahunan untuk PO, Beli, Retur Beli, SO, Jual, Kasir, Retur Jual, Item Masuk/Keluar/Transfer, Kas, dan Jurnal.
   - Pembuatan nomor wajib aman dari race condition (lock baris counter di dalam transaksi) dan tidak boleh menghasilkan nomor ganda.

**Feature Test:** enforcement hak akses (akses ditolak 403 tanpa permission, diizinkan dengan permission, pembatasan akun buku besar) dan penomoran otomatis (format, padding, reset bulanan/tahunan, keunikan).

---

## 7. Fase 8B — Utilitas Terakhir & Penyelesaian (`Pengaturan/19`–`31`)

1. **Mini Printer & Kasir** (`19`–`20`): lebar kertas 58mm/80mm, header/footer struk, trigger auto-cut dan cash drawer, jumlah copy struk.
2. **Customer Display** (`21`): tambah/edit tipe display (Web Serial dengan baudrate/template, atau Dual-Screen Browser), pesan selamat datang dan terima kasih.
3. **Pilihan Tema** (`22`): Classic Blue, Silver, Dark/Pro untuk ribbon/workspace, tersimpan per user atau sistem.
4. **Informasi/Tentang Sistem** (`23`).
5. **Import & Export Excel** (`24`–`27`): Menu Import (`25`), Import Item (`24`: download template, preview dan validasi kolom sebelum commit), Menu Export (`26`), Export Item (`27`).
6. **Import dari Program Lama/iPos 3.x** (`28`): wizard upload file CSV/Excel/SQL untuk migrasi Master Item, Supplier, Pelanggan, dan Saldo Awal. Wajib ada langkah preview dan validasi, dan proses commit dibungkus transaksi (gagal = rollback penuh).
7. **Backup, Restore & Manajemen Database** (`29`–`31`):
   - Backup (`29`): download file `.sqlite` atau `.sql`.
   - Restore (`30`–`31`): wajib menampilkan konfirmasi peringatan sebelum menimpa data.
   - Buat Database Baru dan Hapus Database, terintegrasi dengan halaman Koneksi Database (Fase 1). Hapus database wajib dikonfirmasi dan dibatasi hak akses.
8. **Verifikasi akhir end-to-end:** `npm run build` dan seluruh suite `php artisan test` wajib lulus 100%.

---

## 8. Keamanan & Kualitas

- Semua input divalidasi dengan Form Request. Upload file (logo, background, Excel, file backup/restore) dibatasi tipe MIME dan ukurannya.
- Operasi berbahaya (restore, hapus database, buka kunci periode, proses tahunan) wajib dibatasi permission dan meminta konfirmasi eksplisit di UI.
- Jangan menyimpan password dalam bentuk teks biasa. Gunakan hashing bawaan Laravel.
- Jangan menulis kredensial atau path database rahasia langsung di kode. Gunakan `.env` atau config.