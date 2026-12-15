<?php

namespace Tests\Feature;

use App\Models\DatabaseConnection;
use App\Services\BackupService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Restore file .sqlite ke database utama tidak boleh menghapus daftar profil Koneksi Database.
 * Sengaja tanpa RefreshDatabase: database utama diarahkan ke file sementara.
 */
class BackupRestoreProfilesTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'iposweb-restore-'.uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        DB::purge(DatabaseConnection::mainConnection());
        DB::purge();
        \Illuminate\Support\Facades\File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function makeDb(string $path, array $profiles): void
    {
        $pdo = new \PDO('sqlite:'.$path);
        $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, username TEXT)');
        $pdo->exec('CREATE TABLE migrations (id INTEGER PRIMARY KEY, migration TEXT, batch INTEGER)');
        $pdo->exec('CREATE TABLE database_connections (id INTEGER PRIMARY KEY, name TEXT, display_name TEXT, driver TEXT, database TEXT)');
        foreach ($profiles as $name) {
            $pdo->prepare('INSERT INTO database_connections (name, display_name, driver, database) VALUES (?, ?, ?, ?)')
                ->execute([$name, $name, 'sqlite', "database/profiles/{$name}.sqlite"]);
        }
        $pdo = null;
    }

    private function profilesIn(string $path): array
    {
        $pdo = new \PDO('sqlite:'.$path);
        $names = $pdo->query('SELECT name FROM database_connections ORDER BY name')->fetchAll(\PDO::FETCH_COLUMN);
        $pdo = null;

        return $names;
    }

    public function test_restore_sqlite_ke_database_utama_mempertahankan_profil(): void
    {
        $main = $this->dir.DIRECTORY_SEPARATOR.'main.sqlite';
        $upload = $this->dir.DIRECTORY_SEPARATOR.'backup.sqlite';
        $this->makeDb($main, ['dbkasir', 'tokocabang']);
        $this->makeDb($upload, ['dari_backup']);

        $conn = DatabaseConnection::mainConnection();
        config(["database.connections.{$conn}.database" => $main]);
        DB::purge($conn);

        app(BackupService::class)->restoreSqliteFile($upload, $main);

        $this->assertSame(['dbkasir', 'tokocabang'], $this->profilesIn($main));
        $this->assertNotEmpty(glob(config('ipos.backup_dir').'/pre-restore-*.sqlite'));
    }

    public function test_restore_sqlite_ke_database_lain_tidak_menyentuh_profil(): void
    {
        $main = $this->dir.DIRECTORY_SEPARATOR.'main.sqlite';
        $other = $this->dir.DIRECTORY_SEPARATOR.'cabang.sqlite';
        $upload = $this->dir.DIRECTORY_SEPARATOR.'backup.sqlite';
        $this->makeDb($main, ['dbkasir']);
        $this->makeDb($other, []);
        $this->makeDb($upload, ['dari_backup']);

        $conn = DatabaseConnection::mainConnection();
        config(["database.connections.{$conn}.database" => $main]);
        DB::purge($conn);

        app(BackupService::class)->restoreSqliteFile($upload, $other);

        $this->assertSame(['dbkasir'], $this->profilesIn($main));
        $this->assertSame(['dari_backup'], $this->profilesIn($other));
    }
}
