<?php

namespace App\Services;

use App\Services\Import\TableReader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Backup & Restore database (Fase 8B, Pengaturan/29-31).
 *  - Backup: salinan file .sqlite (driver sqlite) atau dump .sql data-saja (semua driver).
 *  - Restore .sql hanya menerima format dump aplikasi ini (DELETE FROM + INSERT) dan tidak mengeksekusi SQL mentah.
 *  - Sebelum menimpa, kondisi saat ini selalu disimpan ke storage/app/private/backups/pre-restore-*.
 */
class BackupService
{
    public const MARKER = '-- IPOSWEB-BACKUP v1';

    /** Tabel sementara/infrastruktur yang tidak ikut dibackup. */
    private const SKIP = ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens'];

    public function driver(): string
    {
        return DB::connection()->getDriverName();
    }

    public function sqlitePath(): ?string
    {
        if ($this->driver() !== 'sqlite') {
            return null;
        }
        $db = (string) DB::connection()->getDatabaseName();

        return ($db === '' || $db === ':memory:') ? null : $db;
    }

    public function backupDir(): string
    {
        $dir = storage_path('app/private/backups');
        File::ensureDirectoryExists($dir);

        return $dir;
    }

    /** @return array<int,string> */
    public function tables(): array
    {
        return collect(Schema::getTableListing(null, false))
            ->reject(fn ($t) => str_starts_with($t, 'sqlite_') || in_array($t, self::SKIP, true))->sort()->values()->all();
    }

    // ---------------------------------------------------------------- backup

    /** Tulis dump SQL ke stream (data-saja; skema berasal dari migration). */
    public function writeSqlDump($out): void
    {
        $pdo = DB::connection()->getPdo();
        fwrite($out, self::MARKER."\n-- Dibuat: ".now()->toDateTimeString()."\n-- Driver: {$this->driver()}\n\n");
        foreach ($this->tables() as $table) {
            fwrite($out, "-- TABLE {$table}\nDELETE FROM \"{$table}\";\n");
            $cols = Schema::getColumnListing($table);
            $colSql = implode(', ', array_map(fn ($c) => '"'.$c.'"', $cols));
            foreach (DB::table($table)->cursor() as $row) {
                $vals = [];
                foreach ($cols as $c) {
                    $v = $row->{$c} ?? null;
                    $vals[] = $v === null ? 'NULL' : (is_int($v) || is_float($v) ? (string) $v : "'".str_replace("'", "''", (string) $v)."'");
                }
                fwrite($out, "INSERT INTO \"{$table}\" ({$colSql}) VALUES (".implode(', ', $vals).");\n");
            }
            fwrite($out, "\n");
        }
        unset($pdo);
    }

    /** Salin file SQLite aktif ke path tujuan (checkpoint WAL dulu). */
    public function copySqliteTo(string $target): void
    {
        $src = $this->sqlitePath() ?? throw ValidationException::withMessages(['format' => 'Backup file .sqlite hanya tersedia untuk database SQLite berbasis file. Gunakan format .sql.']);
        try {
            DB::statement('PRAGMA wal_checkpoint(TRUNCATE)');
        } catch (\Throwable) {
        }
        if (! File::copy($src, $target)) {
            throw ValidationException::withMessages(['format' => 'Gagal menyalin file database.']);
        }
    }

    // ---------------------------------------------------------------- restore

    public static function isSqliteFile(string $path): bool
    {
        $h = @fopen($path, 'rb');
        if (! $h) {
            return false;
        }
        $head = fread($h, 16);
        fclose($h);

        return $head === "SQLite format 3\0";
    }

    /** Restore dari dump .sql aplikasi ini. Atomik: gagal = tidak ada perubahan. @return array<string,int> tabel => jumlah baris */
    public function restoreSql(string $path): array
    {
        $raw = (string) file_get_contents($path);
        if (! str_starts_with(ltrim($raw, "\xEF\xBB\xBF"), self::MARKER)) {
            $this->fail('File bukan hasil Backup aplikasi ini (format .sql tidak dikenali). Restore ditolak.');
        }
        if (! in_array($this->driver(), ['sqlite', 'mysql', 'mariadb'], true)) {
            $this->fail('Restore .sql belum didukung untuk driver '.$this->driver().'.');
        }

        preg_match_all('/^DELETE FROM "([A-Za-z0-9_]+)";$/m', $raw, $m);
        $clear = $m[1];
        $data = (new TableReader)->sql($raw, false);
        $allowed = $this->tables();
        foreach (array_unique(array_merge($clear, array_keys($data))) as $t) {
            if (! in_array($t, $allowed, true)) {
                $this->fail("Tabel '{$t}' pada file tidak ada di database ini (versi skema berbeda). Restore ditolak.");
            }
        }
        foreach ($data as $t => $d) {
            $missing = array_diff($d['headers'], Schema::getColumnListing($t));
            if ($missing) {
                $this->fail("Kolom {$t}.".implode(',', $missing).' tidak dikenal. Restore ditolak.');
            }
        }

        $this->preRestoreBackup();
        $counts = [];
        $mysql = $this->driver() !== 'sqlite';
        $mysql && DB::statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            DB::transaction(function () use ($clear, $data, &$counts) {
                $this->driver() === 'sqlite' && DB::statement('PRAGMA defer_foreign_keys = ON');
                foreach ($clear as $t) {
                    DB::table($t)->delete();
                }
                foreach ($data as $t => $d) {
                    foreach (array_chunk($d['rows'], 200) as $chunk) {
                        DB::table($t)->insert(array_map(fn ($r) => array_combine($d['headers'], $r), $chunk));
                    }
                    $counts[$t] = count($d['rows']);
                }
            });
        } finally {
            $mysql && DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }
        Log::warning('Restore database (.sql) dijalankan', ['tabel' => count($counts)]);

        return $counts;
    }

    /** Restore file .sqlite: validasi isi, simpan cadangan, lalu timpa file database aktif (atau $target). */
    public function restoreSqliteFile(string $uploaded, ?string $target = null): void
    {
        $target ??= $this->sqlitePath() ?? $this->fail('Restore file .sqlite hanya untuk database SQLite berbasis file.');
        if (! self::isSqliteFile($uploaded)) {
            $this->fail('File bukan database SQLite yang valid. Restore ditolak.');
        }
        try {
            $pdo = new \PDO('sqlite:'.$uploaded);
            $ok = $pdo->query('PRAGMA integrity_check')->fetchColumn() === 'ok';
            $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(\PDO::FETCH_COLUMN);
            $pdo = null;
        } catch (\Throwable) {
            $this->fail('File database tidak dapat dibaca. Restore ditolak.');
        }
        if (! $ok || ! in_array('users', $tables, true) || ! in_array('migrations', $tables, true)) {
            $this->fail('Isi database tidak lengkap/rusak (tabel users/migrations tidak ada). Restore ditolak.');
        }

        File::ensureDirectoryExists($this->backupDir());
        if (is_file($target)) {
            File::copy($target, $this->backupDir().'/pre-restore-'.now()->format('Ymd-His').'.sqlite');
        }
        DB::disconnect();
        if (! @copy($uploaded, $target)) {
            $this->fail('Gagal menimpa file database (sedang dipakai proses lain?). Database lama tidak berubah.');
        }
        DB::purge();
        Log::warning('Restore database (.sqlite) dijalankan');
    }

    private function preRestoreBackup(): void
    {
        $file = $this->backupDir().'/pre-restore-'.now()->format('Ymd-His').'.sql';
        $h = fopen($file, 'w');
        $this->writeSqlDump($h);
        fclose($h);
    }

    private function fail(string $msg): never
    {
        throw ValidationException::withMessages(['file' => $msg]);
    }
}
