<?php

namespace App\Services;

use App\Models\DatabaseConnection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Throwable;

class DatabaseConnectionService
{
    public const SESSION_KEY = 'ipos_active_db_connection';

    /**
     * Ensure at least the default dbkasir profile exists in database_connections.
     */
    public function ensureDefaultProfile(): DatabaseConnection
    {
        $existing = DatabaseConnection::query()->where('is_default', true)->first()
            ?? DatabaseConnection::query()->where('name', 'dbkasir')->first();

        if ($existing) {
            return $existing;
        }

        $defaultDriver = config('database.default', 'sqlite');
        $defaultDatabase = config("database.connections.{$defaultDriver}.database", database_path('database.sqlite'));

        return DatabaseConnection::query()->create([
            'name' => 'dbkasir',
            'display_name' => 'dbkasir (Database Utama)',
            'driver' => $defaultDriver,
            'host' => (string) (config("database.connections.{$defaultDriver}.host") ?: '127.0.0.1'),
            'port' => config("database.connections.{$defaultDriver}.port") ? (string) config("database.connections.{$defaultDriver}.port") : null,
            'database' => (string) $defaultDatabase,
            'username' => config("database.connections.{$defaultDriver}.username"),
            'is_default' => true,
            'is_active' => true,
            'last_tested_at' => now(),
        ]);
    }

    /**
     * List all saved profiles as safe arrays.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listProfiles(): array
    {
        $this->ensureDefaultProfile();

        return DatabaseConnection::query()
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get()
            ->map(fn (DatabaseConnection $conn) => $conn->toSafeArray())
            ->all();
    }

    /**
     * Scan local SQLite database files under database/ and database/profiles/.
     *
     * @return array<int, array<string, mixed>>
     */
    public function scanLocalSqliteFiles(): array
    {
        $paths = [];
        foreach ([database_path(), database_path('profiles')] as $dir) {
            if (File::isDirectory($dir)) {
                foreach (File::files($dir) as $file) {
                    if (strtolower($file->getExtension()) === 'sqlite') {
                        $paths[] = $file->getRealPath();
                    }
                }
            }
        }

        foreach ($paths as $realPath) {
            $name = pathinfo($realPath, PATHINFO_FILENAME);
            if ($name === 'database') {
                $name = 'dbkasir';
            }

            if (! DatabaseConnection::query()->where('database', $realPath)->exists()) {
                $uniqueName = DatabaseConnection::query()->where('name', $name)->exists()
                    ? $name.'_'.substr(md5($realPath), 0, 4)
                    : $name;

                DatabaseConnection::query()->create([
                    'name' => $uniqueName,
                    'display_name' => "{$uniqueName} (SQLite Lokal)",
                    'driver' => 'sqlite',
                    'host' => '127.0.0.1',
                    'database' => $realPath,
                    'is_default' => false,
                    'is_active' => true,
                ]);
            }
        }

        return $this->listProfiles();
    }

    /**
     * Test connectivity for the provided connection configuration.
     *
     * @param  array<string, mixed>  $params
     * @return array{ok: bool, message: string, server_version?: string|null}
     */
    public function testConnection(array $params): array
    {
        $driver = $params['driver'] ?? 'sqlite';
        $database = (string) ($params['database'] ?? '');

        if ($driver === 'sqlite') {
            $resolved = $this->resolveSqlitePath($database);
            if ($resolved !== ':memory:' && ! File::exists($resolved)) {
                return [
                    'ok' => false,
                    'message' => "File database SQLite tidak ditemukan: {$resolved}",
                ];
            }
            $connectionConfig = [
                'driver' => 'sqlite',
                'database' => $resolved,
                'prefix' => '',
                'foreign_key_constraints' => true,
            ];
        } else {
            $connectionConfig = [
                'driver' => $driver,
                'host' => $params['host'] ?? '127.0.0.1',
                'port' => $params['port'] ?? ($driver === 'pgsql' ? '5432' : '3306'),
                'database' => $database,
                'username' => $params['username'] ?? 'root',
                'password' => $params['password'] ?? '',
                'charset' => $driver === 'pgsql' ? 'utf8' : 'utf8mb4',
                'prefix' => '',
            ];
            if ($driver === 'mysql') {
                $connectionConfig['collation'] = 'utf8mb4_unicode_ci';
            }
        }

        try {
            DB::purge('ipos_test');
            Config::set('database.connections.ipos_test', $connectionConfig);
            $pdo = DB::connection('ipos_test')->getPdo();
            $version = null;
            try {
                $version = (string) $pdo->getAttribute(\PDO::ATTR_SERVER_VERSION);
            } catch (Throwable) {
                $version = null;
            }
            DB::purge('ipos_test');

            return [
                'ok' => true,
                'message' => 'Koneksi database berhasil tersambung.',
                'server_version' => $version,
            ];
        } catch (Throwable $e) {
            DB::purge('ipos_test');

            return [
                'ok' => false,
                'message' => 'Gagal terhubung ke database: '.$e->getMessage(),
            ];
        }
    }

    /**
     * Create a new isolated SQLite database file under database/profiles and register it.
     */
    public function createSqliteProfile(string $rawName, string $host = '127.0.0.1'): DatabaseConnection
    {
        $cleanName = preg_replace('/[^a-zA-Z0-9_-]/', '', $rawName) ?: 'dbbaru';
        $profileDir = database_path('profiles');
        if (! File::isDirectory($profileDir)) {
            File::makeDirectory($profileDir, 0755, true);
        }

        $sqlitePath = $profileDir.DIRECTORY_SEPARATOR.$cleanName.'.sqlite';
        if (! File::exists($sqlitePath)) {
            File::put($sqlitePath, '');
        }

        return DatabaseConnection::query()->updateOrCreate(
            ['name' => $cleanName],
            [
                'display_name' => "{$cleanName} (SQLite Baru)",
                'driver' => 'sqlite',
                'host' => $host ?: '127.0.0.1',
                'port' => null,
                'database' => $sqlitePath,
                'username' => null,
                'is_default' => false,
                'is_active' => true,
                'last_tested_at' => now(),
            ]
        );
    }

    /**
     * Hapus profil koneksi. Profil bawaan/aktif tidak boleh dihapus; file SQLite hanya ikut dihapus bila berada
     * di database/profiles (file di luar folder itu tidak pernah disentuh).
     *
     * @return bool true bila file database ikut dihapus
     */
    public function deleteProfile(DatabaseConnection $profile, ?string $activeName = null): bool
    {
        $fail = fn (string $m) => throw \Illuminate\Validation\ValidationException::withMessages(['profile' => $m]);
        if ($profile->is_default) {
            $fail('Database bawaan tidak dapat dihapus.');
        }
        if ($activeName !== null && $profile->name === $activeName) {
            $fail('Database yang sedang aktif tidak dapat dihapus. Pindah ke database lain terlebih dahulu.');
        }
        $current = config('database.connections.'.config('database.default').'.database');
        if ($profile->driver === 'sqlite' && $current && realpath((string) $current) !== false && realpath((string) $current) === realpath($profile->database)) {
            $fail('Database ini sedang dipakai aplikasi dan tidak dapat dihapus.');
        }

        $removedFile = false;
        $root = realpath(database_path('profiles'));
        $real = $profile->driver === 'sqlite' ? realpath($profile->database) : false;
        if ($root && $real && str_starts_with($real, $root.DIRECTORY_SEPARATOR) && File::isFile($real)) {
            $removedFile = File::delete($real);
        }
        $profile->delete();

        return $removedFile;
    }

    /**
     * Store the selected database connection profile in the current session.
     */
    public function selectProfile(Request $request, DatabaseConnection $profile): void
    {
        $request->session()->put(self::SESSION_KEY, $profile->toSafeArray());
    }

    /**
     * Retrieve the currently active connection metadata from session or default profile.
     *
     * @return array<string, mixed>
     */
    public function activeProfile(Request $request): array
    {
        $sessionProfile = $request->session()->get(self::SESSION_KEY);
        if (is_array($sessionProfile) && ! empty($sessionProfile['name'])) {
            return $sessionProfile;
        }

        return $this->ensureDefaultProfile()->toSafeArray();
    }

    private function resolveSqlitePath(string $database): string
    {
        if ($database === '' || $database === ':memory:') {
            return $database === '' ? database_path('database.sqlite') : ':memory:';
        }

        if (str_contains($database, DIRECTORY_SEPARATOR) || str_contains($database, '/')) {
            return $database;
        }

        return database_path($database);
    }
}
