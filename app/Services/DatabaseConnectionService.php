<?php

namespace App\Services;

use App\Models\DatabaseConnection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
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

        $defaultDriver = DatabaseConnection::mainConnection();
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
        }
        $connectionConfig = $this->buildConfig($params);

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
     * Pindah ke database profil: siapkan (migrate + data awal), simpan pilihan di session,
     * dan paksa login ulang bila database berbeda dari tempat user login.
     *
     * @return bool true bila user masih login (database tidak berubah)
     */
    public function switchTo(Request $request, DatabaseConnection $profile): bool
    {
        $this->prepareDatabase($profile);

        $current = $request->session()->get(self::SESSION_KEY)['name'] ?? null;
        $this->selectProfile($request, $profile);

        $loggedIn = \Illuminate\Support\Facades\Auth::guard('web')->check();
        if ($loggedIn && $current !== $profile->name) {
            \Illuminate\Support\Facades\Auth::guard('web')->logout();
            $request->session()->forget(\App\Http\Middleware\UseSelectedDatabase::AUTH_DB_KEY);
            $request->session()->regenerate();
            $loggedIn = false;
        }
        $this->activate($profile);

        return $loggedIn;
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

    // ---------------------------------------------------------------- konfigurasi & perpindahan koneksi

    /** Nama koneksi Laravel untuk database data yang dipilih user (bukan database utama). */
    public const ACTIVE_CONNECTION = 'ipos_active';

    /**
     * Susun konfigurasi koneksi Laravel dari parameter profil.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function buildConfig(array $params): array
    {
        $driver = $params['driver'] ?? 'sqlite';
        $database = (string) ($params['database'] ?? '');

        if ($driver === 'sqlite') {
            return [
                'driver' => 'sqlite',
                'database' => $this->resolveSqlitePath($database),
                'prefix' => '',
                'foreign_key_constraints' => true,
            ];
        }

        $config = [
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
            $config['collation'] = 'utf8mb4_unicode_ci';
        }

        return $config;
    }

    /** @return array<string, mixed> */
    public function profileConfig(DatabaseConnection $profile): array
    {
        return $this->buildConfig([
            'driver' => $profile->driver,
            'host' => $profile->host,
            'port' => $profile->port,
            'database' => $profile->database,
            'username' => $profile->username,
            'password' => $profile->password,
        ]);
    }

    /** Apakah profil ini menunjuk ke database utama (koneksi bawaan aplikasi)? */
    public function isMain(DatabaseConnection $profile): bool
    {
        if ($profile->is_default) {
            return true;
        }
        $main = config('database.connections.'.DatabaseConnection::mainConnection(), []);
        if ($profile->driver !== ($main['driver'] ?? null)) {
            return false;
        }
        if ($profile->driver === 'sqlite') {
            $a = realpath($this->resolveSqlitePath((string) $profile->database));
            $b = realpath((string) ($main['database'] ?? ''));

            return $a !== false && $a === $b;
        }

        return ($profile->host ?? '') === ($main['host'] ?? '') && (string) $profile->port === (string) ($main['port'] ?? '')
            && $profile->database === ($main['database'] ?? null);
    }

    /** Profil yang dipilih di session, dibaca ulang dari database utama (null = belum memilih). */
    public function selectedProfile(Request $request): ?DatabaseConnection
    {
        $id = $request->session()->get(self::SESSION_KEY)['id'] ?? null;

        return $id ? DatabaseConnection::query()->find($id) : null;
    }

    /**
     * Jadikan database profil ini koneksi default untuk sisa request (semua model, query, backup, restore).
     * Database utama tetap dipakai lewat koneksi utama untuk profil koneksi, session, cache, dan queue.
     */
    public function activate(?DatabaseConnection $profile): void
    {
        $main = DatabaseConnection::mainConnection();
        if (! $profile || $this->isMain($profile)) {
            DB::setDefaultConnection($main);

            return;
        }

        $config = $this->profileConfig($profile);
        if (config('database.connections.'.self::ACTIVE_CONNECTION) !== $config) {
            DB::purge(self::ACTIVE_CONNECTION);
            Config::set('database.connections.'.self::ACTIVE_CONNECTION, $config);
        }
        DB::setDefaultConnection(self::ACTIVE_CONNECTION);
    }

    /**
     * Siapkan database profil: jalankan migration yang belum ada, lalu isi data awal
     * (kelompok akses + user admin, master pendukung, perkiraan) bila belum ada user sama sekali.
     * Idempoten: aman dijalankan setiap kali database dipilih.
     */
    public function prepareDatabase(DatabaseConnection $profile): void
    {
        if ($this->isMain($profile)) {
            return;
        }

        $name = 'ipos_setup';
        $previous = DB::getDefaultConnection();
        DB::purge($name);
        Config::set("database.connections.{$name}", $this->profileConfig($profile));
        try {
            DB::connection($name)->getPdo();
            if (Artisan::call('migrate', ['--database' => $name, '--force' => true]) !== 0) {
                throw new \RuntimeException(trim(Artisan::output()));
            }
            if (DB::connection($name)->table('users')->count() === 0
                && Artisan::call('db:seed', ['--database' => $name, '--class' => \Database\Seeders\DatabaseSeeder::class, '--force' => true]) !== 0) {
                throw new \RuntimeException(trim(Artisan::output()));
            }
        } catch (Throwable $e) {
            throw \Illuminate\Validation\ValidationException::withMessages(['connection_id' => 'Gagal menyiapkan database: '.$e->getMessage()]);
        } finally {
            DB::setDefaultConnection($previous);
            DB::purge($name);
        }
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
