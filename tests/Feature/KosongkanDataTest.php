<?php

namespace Tests\Feature;

use App\Models\AccountingPeriod;
use App\Models\CashTransaction;
use App\Models\Customer;
use App\Models\Item;
use App\Models\Journal;
use App\Models\Permission;
use App\Models\Supplier;
use App\Models\User;
use App\Models\UserGroup;
use App\Services\BackupService;
use Database\Seeders\AccountSeeder;
use Database\Seeders\MasterPendukungSeeder;
use Database\Seeders\MasterRelasiSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Pengaturan > Kosongkan Data Transaksi: backup wajib, master tetap, transaksi & saldo awal hilang. */
class KosongkanDataTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    /** @var array<int,string> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->seed([RbacSeeder::class, MasterPendukungSeeder::class, MasterRelasiSeeder::class, AccountSeeder::class]);
        $this->admin = User::query()->where('username', 'admin')->firstOrFail();
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $f) {
            File::delete(app(BackupService::class)->backupDir().DIRECTORY_SEPARATOR.$f);
        }
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function fileName(): string
    {
        $name = 'test-kosongkan-'.uniqid().'.sql';
        $this->files[] = $name;

        return $name;
    }

    private function kasMasuk(): void
    {
        $this->actingAs($this->admin)->post('/akuntansi/kas-masuk', [
            'tanggal' => '2026-12-10', 'account_kode' => '1-1101', 'keterangan' => 'Jasa',
            'lines' => [['account_kode' => '4-2000', 'jumlah' => 500000]],
        ])->assertSessionHasNoErrors();
    }

    private function userWith(string $username, array $flags): User
    {
        $group = UserGroup::query()->create(['code' => strtoupper($username), 'name' => $username, 'is_super_admin' => false]);
        $group->permissions()->attach(Permission::query()->where('key', 'pengaturan.kosongkan')->firstOrFail()->id, $flags + [
            'can_view' => false, 'can_create' => false, 'can_edit' => false, 'can_delete' => false, 'can_print' => false,
        ]);

        return User::query()->create(['username' => $username, 'name' => $username, 'location_code' => 'UTM', 'user_group_id' => $group->id, 'is_active' => true, 'password' => 'secret1']);
    }

    public function test_halaman_tampil_dengan_info_database_dan_nama_file_bawaan(): void
    {
        $this->actingAs($this->admin)->get('/pengaturan/kosongkan-data')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Pengaturan/KosongkanData')
                ->has('info.server')->has('info.database')
                ->where('defaultFile', fn ($f) => str_starts_with($f, 'backup-sebelum-kosongkan-') && str_ends_with($f, '.sql')));
    }

    public function test_kosongkan_menghapus_transaksi_dan_saldo_tapi_master_tetap_serta_backup_dibuat(): void
    {
        $this->kasMasuk();
        AccountingPeriod::query()->create(['periode' => '2026-11', 'status' => 'LOCKED']);
        $item = Item::query()->create(['kode' => 'IT-UJI', 'nama' => 'Item Uji']);
        $item->update(['stok_awal' => 25]);
        $customer = Customer::query()->firstOrFail();
        $customer->update(['total_poin' => 40]);
        $counts = ['items' => Item::count(), 'customers' => Customer::count(), 'suppliers' => Supplier::count(), 'accounts' => DB::table('accounts')->count()];
        $this->assertGreaterThan(0, Journal::count());

        $name = $this->fileName();
        $this->actingAs($this->admin)->post('/pengaturan/kosongkan-data', ['nama_file' => $name, 'acknowledge' => true])
            ->assertSessionHasNoErrors()->assertRedirect(route('pengaturan.kosongkan.index'));

        // Transaksi, jurnal, kunci periode, counter nomor habis.
        $this->assertSame(0, CashTransaction::count());
        $this->assertSame(0, Journal::count());
        $this->assertSame(0, DB::table('journal_lines')->count());
        $this->assertSame(0, AccountingPeriod::count());
        $this->assertSame(0, DB::table('document_counters')->count());
        // Saldo di master dinolkan, master tetap utuh.
        $this->assertSame(0.0, (float) $item->fresh()->stok_awal);
        $this->assertSame(0.0, (float) $customer->fresh()->total_poin);
        $this->assertSame($counts, ['items' => Item::count(), 'customers' => Customer::count(), 'suppliers' => Supplier::count(), 'accounts' => DB::table('accounts')->count()]);
        $this->assertTrue(User::query()->where('username', 'admin')->exists());

        // Backup berisi data sebelum dikosongkan dan bisa diunduh dari sesi yang sama.
        $path = app(BackupService::class)->backupDir().DIRECTORY_SEPARATOR.$name;
        $this->assertFileExists($path);
        $dump = (string) file_get_contents($path);
        $this->assertStringStartsWith(BackupService::MARKER, $dump);
        $this->assertStringContainsString('INSERT INTO "cash_transactions"', $dump);
        $this->actingAs($this->admin)->get('/pengaturan/kosongkan-data/unduh?file='.urlencode($name))->assertOk()->assertDownload($name);

        // Penomoran mulai dari awal lagi.
        $this->kasMasuk();
        $this->assertStringStartsWith('0001/KM/UTM/', CashTransaction::firstOrFail()->no_transaksi);
    }

    public function test_backup_dapat_direstore_mengembalikan_transaksi(): void
    {
        $this->kasMasuk();
        $name = $this->fileName();
        $this->actingAs($this->admin)->post('/pengaturan/kosongkan-data', ['nama_file' => $name, 'acknowledge' => true])->assertSessionHasNoErrors();
        $this->assertSame(0, CashTransaction::count());

        app(BackupService::class)->restoreSql(app(BackupService::class)->backupDir().DIRECTORY_SEPARATOR.$name);
        $this->assertSame(1, CashTransaction::count());
        $this->assertGreaterThan(0, Journal::count());
    }

    public function test_ditolak_tanpa_konfirmasi_atau_nama_file_tidak_valid_dan_data_tetap(): void
    {
        $this->kasMasuk();

        $this->actingAs($this->admin)->post('/pengaturan/kosongkan-data', ['nama_file' => $this->fileName()])->assertSessionHasErrors('acknowledge');
        $this->actingAs($this->admin)->post('/pengaturan/kosongkan-data', ['nama_file' => '../rahasia', 'acknowledge' => true])->assertSessionHasErrors('nama_file');
        $this->actingAs($this->admin)->post('/pengaturan/kosongkan-data', ['nama_file' => '', 'acknowledge' => true])->assertSessionHasErrors('nama_file');

        $this->assertSame(1, CashTransaction::count());
    }

    public function test_nama_file_yang_sudah_ada_ditolak(): void
    {
        $name = $this->fileName();
        file_put_contents(app(BackupService::class)->backupDir().DIRECTORY_SEPARATOR.$name, 'lama');
        $this->kasMasuk();

        $this->actingAs($this->admin)->post('/pengaturan/kosongkan-data', ['nama_file' => $name, 'acknowledge' => true])->assertSessionHasErrors('nama_file');
        $this->assertSame(1, CashTransaction::count());
    }

    public function test_hak_akses_kosongkan_data(): void
    {
        $tanpa = User::query()->where('username', 'kasir')->firstOrFail();
        $this->actingAs($tanpa)->get('/pengaturan/kosongkan-data')->assertForbidden();
        $this->actingAs($tanpa)->post('/pengaturan/kosongkan-data', ['nama_file' => 'x', 'acknowledge' => true])->assertForbidden();

        $lihat = $this->userWith('lihat', ['can_view' => true]);
        $this->actingAs($lihat)->get('/pengaturan/kosongkan-data')->assertOk();
        $this->actingAs($lihat)->post('/pengaturan/kosongkan-data', ['nama_file' => 'x', 'acknowledge' => true])->assertForbidden();

        $hapus = $this->userWith('hapus', ['can_view' => true, 'can_delete' => true]);
        $this->actingAs($hapus)->post('/pengaturan/kosongkan-data', ['nama_file' => $this->fileName(), 'acknowledge' => true])->assertSessionHasNoErrors();
    }

    public function test_unduh_hanya_file_hasil_proses_di_sesi_ini(): void
    {
        $other = $this->fileName();
        file_put_contents(app(BackupService::class)->backupDir().DIRECTORY_SEPARATOR.$other, 'isi lain');

        $this->actingAs($this->admin)->get('/pengaturan/kosongkan-data/unduh?file='.urlencode($other))->assertNotFound();
        $this->actingAs($this->admin)->get('/pengaturan/kosongkan-data/unduh?file=..%2F..%2F.env')->assertNotFound();
    }
}
