<?php

namespace Tests\Feature;

use App\Models\DatabaseConnection;
use App\Services\DatabaseConnectionService;
use Database\Seeders\AccountSeeder;
use Database\Seeders\MasterPendukungSeeder;
use Database\Seeders\MasterRelasiSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Koneksi Database: memilih database benar-benar memindahkan semua baca/tulis ke database itu,
 * database baru langsung siap pakai, dan pindah database mewajibkan login ulang.
 */
class DatabaseSwitchTest extends TestCase
{
    use RefreshDatabase;

    private string $name;

    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->seed([RbacSeeder::class, MasterPendukungSeeder::class, MasterRelasiSeeder::class, AccountSeeder::class]);
        $this->name = 'dbtest_'.substr(md5(uniqid('', true)), 0, 8);
        $this->path = database_path('profiles'.DIRECTORY_SEPARATOR.$this->name.'.sqlite');
    }

    protected function tearDown(): void
    {
        DB::purge(DatabaseConnectionService::ACTIVE_CONNECTION);
        DB::purge('ipos_setup');
        DB::setDefaultConnection(DatabaseConnection::mainConnection());
        File::delete($this->path);
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function main()
    {
        return DB::connection(DatabaseConnection::mainConnection());
    }

    private function tenant()
    {
        return DB::connection(DatabaseConnectionService::ACTIVE_CONNECTION);
    }

    private function mainProfile(): DatabaseConnection
    {
        return DatabaseConnection::query()->where('name', 'dbkasir')->firstOrFail();
    }

    /** Buat database baru sebagai tamu (sebelum login), lalu login ke database itu. */
    private function createAndLogin(): void
    {
        $this->post('/database-connection/create-db', ['name' => $this->name])->assertSessionHasNoErrors()->assertRedirect(route('login'));
        $this->post('/login', ['username' => 'admin', 'password' => 'admin'])->assertSessionHasNoErrors()->assertRedirect('/');
    }

    private function kasMasuk(): void
    {
        $this->post('/akuntansi/kas-masuk', [
            'tanggal' => '2026-12-10', 'account_kode' => '1-1101',
            'lines' => [['account_kode' => '4-2000', 'jumlah' => 250000]],
        ])->assertSessionHasNoErrors();
    }

    public function test_database_baru_dimigrasi_dan_diisi_data_awal(): void
    {
        $this->post('/database-connection/create-db', ['name' => $this->name])->assertSessionHasNoErrors();

        $this->assertFileExists($this->path);
        $this->assertGreaterThan(0, filesize($this->path));
        $this->assertTrue($this->tenant()->getSchemaBuilder()->hasTable('items'));
        $this->assertTrue($this->tenant()->table('users')->where('username', 'admin')->exists());
        $this->assertGreaterThan(0, $this->tenant()->table('accounts')->count());

        // Profil koneksi hanya tersimpan di database utama; profil dbkasir tidak tertimpa.
        $this->assertTrue($this->main()->table('database_connections')->where('name', $this->name)->exists());
        $this->assertSame(0, $this->tenant()->table('database_connections')->count());
        $this->assertTrue((bool) $this->mainProfile()->is_default);
        $this->assertNotSame(realpath($this->path), realpath((string) $this->mainProfile()->database));
    }

    public function test_data_ditulis_ke_database_yang_dipilih_bukan_database_utama(): void
    {
        $this->createAndLogin();
        $this->kasMasuk();

        $this->assertSame(1, $this->tenant()->table('cash_transactions')->count());
        $this->assertSame(0, $this->main()->table('cash_transactions')->count());

        // Header & halaman membaca database yang dipilih.
        $this->get('/akuntansi/kas-masuk')->assertOk()->assertInertia(fn ($p) => $p->where('activeConnection.name', $this->name));
    }

    public function test_pindah_database_wajib_login_ulang_dan_data_terpisah(): void
    {
        $this->createAndLogin();
        $this->kasMasuk();
        $this->assertAuthenticated();

        // Kembali ke dbkasir: sesi login database lain diputus.
        $this->post('/database-connection/select', ['connection_id' => $this->mainProfile()->id])->assertRedirect(route('login'));
        $this->assertGuest();
        $this->get('/')->assertRedirect(route('login'));

        $this->post('/login', ['username' => 'admin', 'password' => 'admin'])->assertRedirect('/');
        $this->get('/akuntansi/kas-masuk')->assertOk()
            ->assertInertia(fn ($p) => $p->where('activeConnection.name', 'dbkasir'));
        $this->assertSame(0, DB::table('cash_transactions')->count(), 'dbkasir tidak boleh berisi transaksi database lain');
    }

    public function test_sesi_login_lama_tidak_berlaku_di_database_lain(): void
    {
        // Login di dbkasir, lalu session diarahkan ke database lain tanpa login ulang.
        $this->post('/database-connection/select', ['connection_id' => $this->mainProfile()->id]);
        $this->post('/login', ['username' => 'admin', 'password' => 'admin'])->assertRedirect('/');

        $profile = app(DatabaseConnectionService::class)->createSqliteProfile($this->name);
        app(DatabaseConnectionService::class)->prepareDatabase($profile);
        $this->withSession([DatabaseConnectionService::SESSION_KEY => $profile->toSafeArray()]);

        $this->get('/')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_backup_membaca_database_yang_dipilih(): void
    {
        $this->createAndLogin();
        $this->kasMasuk();

        $dump = $this->get('/pengaturan/backup/unduh?format=sql')->assertOk()->streamedContent();
        $this->assertStringContainsString('INSERT INTO "cash_transactions"', $dump);
        $this->assertStringNotContainsString('INSERT INTO "database_connections"', $dump);
    }
}
