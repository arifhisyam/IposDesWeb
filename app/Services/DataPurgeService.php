<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Kosongkan Data Transaksi (Pengaturan > Database > Kosongkan Data).
 *
 * Menghapus seluruh data transaksi dan saldo awal, master data tetap utuh
 * (item, supplier, pelanggan, sales, perkiraan, user, pengaturan).
 *
 * Urutan wajib:
 *  1. Backup .sql (format Backup aplikasi, bisa dipulihkan lewat Restore) ditulis lebih dulu.
 *     Gagal backup = tidak ada data yang dihapus.
 *  2. Penghapusan dibungkus satu DB::transaction(): gagal di tengah = rollback penuh.
 */
class DataPurgeService
{
    /**
     * Tabel transaksi, urut dari anak ke induk agar aman terhadap foreign key.
     * Termasuk saldo awal, kunci periode/tahun buku, dan counter nomor transaksi
     * supaya database kembali seperti baru dengan master data yang sama.
     */
    public const TABLES = [
        // Persediaan
        'inventory_line_serials', 'inventory_document_lines', 'inventory_documents',
        // Penjualan
        'sale_payments', 'sale_salespeople', 'receivable_payment_items', 'receivable_payments',
        'sale_return_items', 'sale_returns', 'customer_point_transactions', 'sale_items', 'sales',
        'sales_order_items', 'sales_orders', 'pos_holds',
        // Pembelian
        'debt_payment_items', 'debt_payments', 'purchase_return_items', 'purchase_returns',
        'purchase_items', 'purchases', 'purchase_order_items', 'purchase_orders',
        // Kas & jurnal
        'cash_transaction_lines', 'cash_transactions', 'journal_lines', 'journals',
        // Stok & serial
        'stock_movements', 'stock_period_balances', 'item_serials',
        // Tutup periode & saldo awal perkiraan
        'account_period_balances', 'accounting_periods', 'account_year_openings', 'fiscal_years',
        'closing_logs', 'account_opening_balances',
        // Penomoran transaksi mulai dari awal lagi
        'document_counters',
    ];

    public function __construct(private readonly BackupService $backup) {}

    /** Nama file backup bawaan yang ditampilkan di form. */
    public function defaultFileName(): string
    {
        $db = preg_replace('/[^A-Za-z0-9_-]/', '', pathinfo((string) DB::connection()->getDatabaseName(), PATHINFO_FILENAME)) ?: 'dbkasir';

        return "backup-sebelum-kosongkan-{$db}-".\App\Services\BackupService::stamp('d-m-Y-His').'.sql';
    }

    /** Normalisasi nama file: hanya huruf, angka, spasi, titik, - dan _, selalu berakhiran .sql. */
    public function normalizeFileName(string $name): string
    {
        $base = trim(preg_replace('/\.sql$/i', '', trim($name)));
        if ($base === '' || ! preg_match('/^[A-Za-z0-9 _.\-]+$/', $base) || str_contains($base, '..')) {
            throw ValidationException::withMessages(['nama_file' => 'Nama file hanya boleh berisi huruf, angka, spasi, titik, tanda - dan _.']);
        }

        return $base.'.sql';
    }

    /** Path lengkap file backup di folder backup server (null bila tidak ada). */
    public function backupPath(string $fileName): ?string
    {
        $file = basename($fileName);
        $path = $this->backup->backupDir().DIRECTORY_SEPARATOR.$file;

        return preg_match('/^[A-Za-z0-9 _.\-]+\.sql$/', $file) && is_file($path) ? $path : null;
    }

    /**
     * Backup lalu kosongkan data transaksi.
     *
     * @return array{file: string, rows: int}
     */
    public function run(string $fileName, ?User $user = null): array
    {
        $file = $this->normalizeFileName($fileName);
        $path = $this->backup->backupDir().DIRECTORY_SEPARATOR.$file;
        if (is_file($path)) {
            throw ValidationException::withMessages(['nama_file' => 'File dengan nama ini sudah ada. Gunakan nama lain.']);
        }

        // 1. Backup lebih dulu. Gagal = berhenti, data belum disentuh.
        $h = @fopen($path, 'w');
        if (! $h) {
            throw ValidationException::withMessages(['nama_file' => 'File backup tidak dapat dibuat di server.']);
        }
        try {
            $this->backup->writeSqlDump($h);
        } catch (\Throwable $e) {
            fclose($h);
            File::delete($path);
            throw ValidationException::withMessages(['nama_file' => 'Backup gagal, data tidak dikosongkan: '.$e->getMessage()]);
        }
        fclose($h);

        // 2. Kosongkan dalam satu transaksi.
        $rows = 0;
        $mysql = in_array($this->backup->driver(), ['mysql', 'mariadb'], true);
        $mysql && DB::statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            DB::transaction(function () use (&$rows) {
                $this->backup->driver() === 'sqlite' && DB::statement('PRAGMA defer_foreign_keys = ON');
                foreach (self::TABLES as $table) {
                    if (Schema::hasTable($table)) {
                        $rows += DB::table($table)->delete();
                    }
                }
                // Saldo yang disimpan langsung di master ikut dinolkan.
                $this->resetColumn('items', 'stok_awal');
                $this->resetColumn('customers', 'total_poin');
                $this->resetColumn('customers', 'saldo_piutang');
                $this->resetColumn('suppliers', 'saldo_hutang');
            });
        } finally {
            $mysql && DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }

        Log::warning('Kosongkan data transaksi dijalankan', ['user_id' => $user?->id, 'backup' => $file, 'baris' => $rows]);

        return ['file' => $file, 'rows' => $rows];
    }

    private function resetColumn(string $table, string $column): void
    {
        if (Schema::hasColumn($table, $column)) {
            DB::table($table)->where($column, '!=', 0)->update([$column => 0]);
        }
    }
}
