<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerDisplay;
use App\Models\DatabaseConnection;
use App\Models\Item;
use App\Models\Permission;
use App\Models\Supplier;
use App\Models\User;
use App\Models\UserGroup;
use App\Services\AppSettingService;
use App\Services\BackupService;
use App\Services\Import\TableReader;
use Database\Seeders\AccountSeeder;
use Database\Seeders\MasterPendukungSeeder;
use Database\Seeders\MasterRelasiSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Fase 8B: printer, customer display, tema, tentang, import/export, backup/restore, hapus database. */
class PhaseEightBUtilitiesTest extends TestCase
{
    use RefreshDatabase;

    private const FULL = ['can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_delete' => true, 'can_print' => true];

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RbacSeeder::class, MasterPendukungSeeder::class, MasterRelasiSeeder::class, AccountSeeder::class]);
        $this->admin = User::query()->where('username', 'admin')->firstOrFail();
    }

    private function userWith(array $perms, string $username = 'tester'): User
    {
        $group = UserGroup::query()->create(['code' => strtoupper($username), 'name' => $username, 'is_super_admin' => false]);
        foreach ($perms as $key) {
            $group->permissions()->attach(Permission::query()->where('key', $key)->firstOrFail()->id, self::FULL);
        }

        return User::query()->create(['username' => $username, 'name' => $username, 'location_code' => 'UTM', 'user_group_id' => $group->id, 'is_active' => true, 'password' => 'secret1']);
    }

    private function csv(string $content, string $name = 'data.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    private const ITEM_HEADER = "Kode Item;Nama Item;Jenis;Satuan;Satuan Dasar;Konversi;Tipe;Menggunakan Serial;Harga Pokok;Harga Jual\n";

    // ---------------------------------------------------------------- hak akses

    public function test_halaman_8b_ditolak_tanpa_permission_dan_diizinkan_dengan_permission(): void
    {
        $none = $this->userWith([], 'kosong');
        foreach (['/pengaturan/mini-printer', '/pengaturan/customer-display', '/pengaturan/import/item', '/pengaturan/export/item', '/pengaturan/backup', '/pengaturan/restore'] as $url) {
            $this->actingAs($none)->get($url)->assertForbidden();
        }
        $ok = $this->userWith(['pengaturan.hardware', 'pengaturan.import', 'pengaturan.export', 'pengaturan.backup', 'pengaturan.restore'], 'penuh');
        foreach (['/pengaturan/mini-printer', '/pengaturan/customer-display', '/pengaturan/import/item', '/pengaturan/import-lama', '/pengaturan/export/item', '/pengaturan/backup', '/pengaturan/restore'] as $url) {
            $this->actingAs($ok)->get($url)->assertOk();
        }
    }

    // ---------------------------------------------------------------- mini printer

    public function test_pengaturan_printer_tersimpan_dan_logo_divalidasi(): void
    {
        Storage::fake('public');
        $payload = ['printer_lebar' => '58', 'printer_header' => 'Telp 0361', 'printer_footer' => 'Terima kasih', 'printer_auto_cut' => true, 'printer_cashdrawer' => true, 'printer_cashdrawer_pin' => 'pin2', 'printer_copies' => 2, 'printer_baris_kosong' => 3, 'printer_reset_kasir' => false, 'printer_kasir_default' => 1, 'printer_opsi_pelanggan' => 'tidak', 'printer_logo_ratio' => 100];
        $this->actingAs($this->admin)->post('/pengaturan/mini-printer', $payload)->assertSessionHasNoErrors();
        $s = app(AppSettingService::class);
        $this->assertSame('58', (string) $s->get('printer_lebar'));
        $this->assertSame('Terima kasih', $s->get('printer_footer'));
        $this->assertEquals(2, $s->get('printer_copies'));

        $this->actingAs($this->admin)->post('/pengaturan/mini-printer', $payload + ['logo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])->assertSessionHasErrors('logo');
        $this->actingAs($this->admin)->post('/pengaturan/mini-printer', ['printer_lebar' => '99'] + $payload)->assertSessionHasErrors('printer_lebar');
        $this->actingAs($this->admin)->post('/pengaturan/mini-printer', $payload + ['logo' => UploadedFile::fake()->image('logo.png', 100, 100)])->assertSessionHasNoErrors();
        $this->assertNotEmpty((new AppSettingService())->get('printer_logo_path'));
    }

    // ---------------------------------------------------------------- customer display

    public function test_customer_display_crud_dan_hanya_satu_aktif(): void
    {
        $a = ['nama' => 'LED Kasir', 'tipe' => 'web_serial', 'baudrate' => 9600, 'template' => 'generic', 'baris' => 2, 'kolom' => 20];
        $this->actingAs($this->admin)->post('/pengaturan/customer-display', $a)->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/pengaturan/customer-display', ['nama' => 'Layar 2', 'tipe' => 'dual_screen', 'baris' => 2, 'kolom' => 20])->assertSessionHasNoErrors();
        $this->assertSame(1, CustomerDisplay::query()->where('is_active', true)->count());

        $dua = CustomerDisplay::query()->where('nama', 'Layar 2')->firstOrFail();
        $this->actingAs($this->admin)->post("/pengaturan/customer-display/{$dua->id}/aktif");
        $this->assertSame(1, CustomerDisplay::query()->where('is_active', true)->count());
        $this->assertTrue($dua->fresh()->is_active);

        $this->actingAs($this->admin)->post('/pengaturan/customer-display', ['baudrate' => 1234] + $a)->assertSessionHasErrors('baudrate');
        $this->actingAs($this->admin)->post('/pengaturan/customer-display/pesan', ['display_welcome_1' => 'Selamat Datang', 'display_thanks_1' => 'Terima Kasih'])->assertSessionHasNoErrors();
        $this->assertSame('Selamat Datang', app(AppSettingService::class)->get('display_welcome_1'));

        $this->actingAs($this->admin)->delete("/pengaturan/customer-display/{$dua->id}");
        $this->assertSame(1, CustomerDisplay::query()->count());
    }

    // ---------------------------------------------------------------- tema & tentang

    public function test_tema_per_user_dan_sistem_dibagikan_ke_halaman(): void
    {
        $biasa = $this->userWith([], 'biasa');
        $this->actingAs($biasa)->post('/pengaturan/tema', ['theme' => 'dark'])->assertSessionHasNoErrors();
        $this->assertSame('dark', $biasa->fresh()->theme);
        $this->actingAs($biasa)->get('/pengaturan/tema')->assertOk()->assertInertia(fn ($p) => $p->where('theme', 'dark'));
        $this->actingAs($biasa)->post('/pengaturan/tema', ['theme' => 'neon'])->assertSessionHasErrors('theme');
        $this->actingAs($biasa)->post('/pengaturan/tema/sistem', ['theme' => 'silver'])->assertForbidden();

        $this->actingAs($this->admin)->post('/pengaturan/tema/sistem', ['theme' => 'silver'])->assertSessionHasNoErrors();
        $this->actingAs($biasa)->post('/pengaturan/tema', ['theme' => null]);
        $this->actingAs($biasa)->get('/pengaturan/tema')->assertInertia(fn ($p) => $p->where('theme', 'silver'));
    }

    public function test_halaman_tentang_menampilkan_versi(): void
    {
        $this->actingAs($this->admin)->get('/pengaturan/tentang')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Pengaturan/Tentang')->where('info.versi', config('ipos.versi')));
    }

    // ---------------------------------------------------------------- import

    public function test_contoh_file_import_dapat_diunduh(): void
    {
        $res = $this->actingAs($this->admin)->get('/pengaturan/import/item/contoh')->assertOk();
        $this->assertStringContainsString('Kode Item', $res->getContent());
    }

    public function test_preview_import_item_melaporkan_error_dan_tidak_menyimpan(): void
    {
        $csv = self::ITEM_HEADER."BRG-1;Kopi;Umum;PCS;PCS;1;Barang;Tidak;1000;1500\n"
            .";Tanpa Kode;Umum;PCS;PCS;1;Barang;Tidak;1;2\n"
            ."BRG-3;Salah Satuan;Umum;XYZ;PCS;1;Barang;Tidak;1;2\n"
            ."BRG-1;Kembar;Umum;PCS;PCS;1;Barang;Tidak;1;2\n";
        $this->actingAs($this->admin)->post('/pengaturan/import-preview', ['file' => $this->csv($csv), 'entities' => ['item']])->assertRedirect();
        $this->assertSame(0, Item::query()->count());

        $preview = $this->actingAs($this->admin)->get('/pengaturan/import/item')->viewData('page')['props']['preview'] ?? null;
        $this->assertNotNull($preview);
        $sec = $preview['sections'][0];
        $this->assertSame(4, $sec['total']);
        $this->assertGreaterThanOrEqual(3, $sec['error_count']);
        $this->assertFalse($preview['can_commit']);
    }

    public function test_commit_import_item_menyimpan_data_valid(): void
    {
        $csv = self::ITEM_HEADER."BRG-1;Kopi;Umum;PCS;PCS;1;Barang;Tidak;1000;1500\nBRG-2;Teh;Umum;DUS;PCS;12;Barang;Tidak;12000;15000\n";
        $this->actingAs($this->admin)->post('/pengaturan/import-preview', ['file' => $this->csv($csv), 'entities' => ['item']]);
        $preview = $this->actingAs($this->admin)->get('/pengaturan/import/item')->viewData('page')['props']['preview'];
        $this->assertTrue($preview['can_commit']);

        $this->actingAs($this->admin)->post('/pengaturan/import-commit', ['token' => $preview['token'], 'entities' => ['item']])->assertSessionHasNoErrors();
        $this->assertSame(2, Item::query()->whereIn('kode', ['BRG-1', 'BRG-2'])->count());
        $this->assertNotNull(Item::query()->where('kode', 'BRG-2')->first());
    }

    public function test_import_saldo_awal_item_membuat_dokumen_saldo_awal_dan_stok(): void
    {
        $wh = \App\Models\Warehouse::query()->firstOrFail();
        $csv = self::ITEM_HEADER."BRG-1;Kopi;Umum;PCS;PCS;1;Barang;Tidak;1000;1500\n";
        $this->actingAs($this->admin)->post('/pengaturan/import-preview', ['file' => $this->csv($csv), 'entities' => ['item']]);
        $prev = $this->actingAs($this->admin)->get('/pengaturan/import/item')->viewData('page')['props']['preview'];
        $this->actingAs($this->admin)->post('/pengaturan/import-commit', ['token' => $prev['token'], 'entities' => ['item']])->assertSessionHasNoErrors();

        $bad = "Kode Item;Kode Gudang;Jumlah;Harga Pokok;Keterangan\nXXX;{$wh->kode};5;1000;\n";
        $this->actingAs($this->admin)->post('/pengaturan/import-preview', ['file' => $this->csv($bad), 'entities' => ['saldo_item']]);
        $prev = $this->actingAs($this->admin)->get('/pengaturan/import/saldo_item')->viewData('page')['props']['preview'];
        $this->assertFalse($prev['can_commit']);

        $ok = "Kode Item;Kode Gudang;Jumlah;Harga Pokok;Keterangan\nBRG-1;{$wh->kode};5;1000;\n";
        $this->actingAs($this->admin)->post('/pengaturan/import-preview', ['file' => $this->csv($ok), 'entities' => ['saldo_item']]);
        $prev = $this->actingAs($this->admin)->get('/pengaturan/import/saldo_item')->viewData('page')['props']['preview'];
        $this->assertTrue($prev['can_commit']);
        $this->actingAs($this->admin)->post('/pengaturan/import-commit', ['token' => $prev['token'], 'entities' => ['saldo_item']])->assertSessionHasNoErrors();

        $item = Item::query()->where('kode', 'BRG-1')->firstOrFail();
        $this->assertSame(1, \App\Models\InventoryDocument::query()->where('tipe', 'SALDO_AWAL')->count());
        $this->assertEquals(5, app(\App\Services\StockMovementService::class)->onHand($item->id, $wh->id));

        // Impor kedua ditolak karena saldo awal sudah ada.
        $this->actingAs($this->admin)->post('/pengaturan/import-preview', ['file' => $this->csv($ok), 'entities' => ['saldo_item']]);
        $prev = $this->actingAs($this->admin)->get('/pengaturan/import/saldo_item')->viewData('page')['props']['preview'];
        $this->assertFalse($prev['can_commit']);
    }

    public function test_commit_ditolak_bila_file_masih_berisi_error_dan_tidak_menulis_apa_pun(): void
    {
        $csv = self::ITEM_HEADER."BRG-1;Kopi;Umum;PCS;PCS;1;Barang;Tidak;1000;1500\nBRG-2;Rusak;Umum;XYZ;PCS;1;Barang;Tidak;1;2\n";
        $this->actingAs($this->admin)->post('/pengaturan/import-preview', ['file' => $this->csv($csv), 'entities' => ['item']]);
        $preview = $this->actingAs($this->admin)->get('/pengaturan/import/item')->viewData('page')['props']['preview'];

        $this->actingAs($this->admin)->post('/pengaturan/import-commit', ['token' => $preview['token'], 'entities' => ['item']])->assertSessionHasErrors('file');
        $this->assertSame(0, Item::query()->count());
    }

    public function test_token_import_tidak_valid_ditolak(): void
    {
        $this->actingAs($this->admin)->post('/pengaturan/import-commit', ['token' => str_repeat('a', 40), 'entities' => ['item']])->assertSessionHasErrors();
        $this->actingAs($this->admin)->post('/pengaturan/import-commit', ['token' => '../../etc/passwd'.str_repeat('x', 25), 'entities' => ['item']])->assertSessionHasErrors();
    }

    public function test_import_supplier_dan_pelanggan_memberi_kode_otomatis(): void
    {
        foreach (['supplier' => Supplier::class, 'pelanggan' => Customer::class] as $entity => $model) {
            $before = $model::query()->count();
            $this->actingAs($this->admin)->post('/pengaturan/import-preview', ['file' => $this->csv("Nama;Kota\nPT Maju;Denpasar\nCV Jaya;Badung\n"), 'entities' => [$entity]]);
            $preview = $this->actingAs($this->admin)->get("/pengaturan/import/{$entity}")->viewData('page')['props']['preview'];
            $this->actingAs($this->admin)->post('/pengaturan/import-commit', ['token' => $preview['token'], 'entities' => [$entity]])->assertSessionHasNoErrors();
            $this->assertSame($before + 2, $model::query()->count());
            $this->assertNotEmpty($model::query()->where('nama', 'PT Maju')->value('kode'));
        }
    }

    public function test_import_program_lama_membaca_sql_insert(): void
    {
        $sql = "INSERT INTO `supplier` (`Nama`, `Kota`) VALUES ('PT Lama Jaya', 'Denpasar');\nINSERT INTO `supplier` (`Nama`, `Kota`) VALUES ('O\\'Brien', 'Badung');\n";
        $table = (new TableReader())->sql($sql);
        $this->assertArrayHasKey('supplier', $table);

        $this->actingAs($this->admin)->post('/pengaturan/import-preview', ['file' => $this->csv($sql, 'lama.sql'), 'entities' => ['supplier']])->assertSessionHasNoErrors();
        $preview = $this->actingAs($this->admin)->get('/pengaturan/import-lama')->viewData('page')['props']['preview'];
        $this->assertSame(2, $preview['sections'][0]['valid_count']);
        $this->actingAs($this->admin)->post('/pengaturan/import-commit', ['token' => $preview['token'], 'entities' => ['supplier']])->assertSessionHasNoErrors();
        $this->assertTrue(Supplier::query()->where('nama', "O'Brien")->exists());
    }

    public function test_file_import_dengan_ekstensi_tidak_diizinkan_ditolak(): void
    {
        $this->actingAs($this->admin)->post('/pengaturan/import-preview', ['file' => UploadedFile::fake()->create('x.exe', 5), 'entities' => ['item']])->assertSessionHasErrors('file');
    }

    // ---------------------------------------------------------------- export

    public function test_export_item_menghasilkan_csv_dengan_data_item(): void
    {
        $csv = self::ITEM_HEADER."BRG-1;Kopi;Umum;PCS;PCS;1;Barang;Tidak;1000;1500\n";
        $this->actingAs($this->admin)->post('/pengaturan/import-preview', ['file' => $this->csv($csv), 'entities' => ['item']]);
        $preview = $this->actingAs($this->admin)->get('/pengaturan/import/item')->viewData('page')['props']['preview'];
        $this->actingAs($this->admin)->post('/pengaturan/import-commit', ['token' => $preview['token'], 'entities' => ['item']]);

        $res = $this->actingAs($this->admin)->get('/pengaturan/export/item/unduh?format=ipos&harga=satu');
        $res->assertOk();
        $body = $res->streamedContent();
        $this->assertStringContainsString('BRG-1', $body);
        $this->assertStringContainsString('Kopi', $body);
        $this->actingAs($this->admin)->get('/pengaturan/export/item/unduh?format=aneh&harga=satu')->assertSessionHasErrors('format');
    }

    // ---------------------------------------------------------------- backup & restore

    public function test_backup_sql_dapat_diunduh_dan_berisi_penanda(): void
    {
        $res = $this->actingAs($this->admin)->get('/pengaturan/backup/unduh?format=sql')->assertOk();
        $body = $res->streamedContent();
        $this->assertStringContainsString('-- IPOSWEB-BACKUP v1', $body);
        $this->assertStringContainsString('INSERT INTO', $body);
    }

    public function test_restore_sql_memulihkan_data_ke_kondisi_backup(): void
    {
        Storage::fake('local');
        $dump = $this->actingAs($this->admin)->get('/pengaturan/backup/unduh?format=sql')->streamedContent();
        Supplier::query()->create(['kode' => 'SUP-X', 'nama' => 'Sesudah Backup']);
        $this->assertTrue(Supplier::query()->where('kode', 'SUP-X')->exists());

        $this->actingAs($this->admin)->post('/pengaturan/restore', [
            'file' => $this->csv($dump, 'backup.sql'), 'confirm' => 'RESTORE', 'acknowledge' => true,
        ])->assertRedirect(route('db.index'));

        $this->assertFalse(Supplier::query()->where('kode', 'SUP-X')->exists());
        $this->assertTrue(User::query()->where('username', 'admin')->exists());
    }

    public function test_nama_file_backup_memakai_jam_wib(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-15 00:30:00', 'UTC'));
        $res = $this->actingAs($this->admin)->get('/pengaturan/backup/unduh?format=sql')->assertOk();
        $this->assertStringContainsString('15-12-2026-073000', (string) $res->headers->get('Content-Disposition'));
    }

    public function test_backup_sql_tidak_memuat_daftar_profil_koneksi(): void
    {
        DatabaseConnection::query()->create(['name' => 'tokocabang', 'display_name' => 'Toko Cabang', 'driver' => 'sqlite', 'database' => 'database/profiles/tokocabang.sqlite']);
        $dump = $this->actingAs($this->admin)->get('/pengaturan/backup/unduh?format=sql')->streamedContent();
        $this->assertStringNotContainsString('"database_connections"', $dump);
        $this->assertStringNotContainsString('tokocabang', $dump);
    }

    public function test_restore_sql_lama_berisi_profil_koneksi_tidak_menghapus_profil(): void
    {
        DatabaseConnection::query()->create(['name' => 'tokocabang', 'display_name' => 'Toko Cabang', 'driver' => 'sqlite', 'database' => 'database/profiles/tokocabang.sqlite']);
        $dump = $this->actingAs($this->admin)->get('/pengaturan/backup/unduh?format=sql')->streamedContent();
        // Format backup lama: masih memuat seksi database_connections dengan isi berbeda.
        $dump .= "-- TABLE database_connections\nDELETE FROM \"database_connections\";\n"
            ."INSERT INTO \"database_connections\" (\"name\", \"display_name\", \"driver\", \"database\") VALUES ('palsu', 'Palsu', 'sqlite', 'x.sqlite');\n";

        app(BackupService::class)->restoreSql($this->writeTemp($dump));

        $this->assertTrue(DatabaseConnection::query()->where('name', 'tokocabang')->exists());
        $this->assertFalse(DatabaseConnection::query()->where('name', 'palsu')->exists());
    }

    public function test_file_backup_otomatis_test_tidak_masuk_folder_backup_aplikasi(): void
    {
        $dir = app(BackupService::class)->backupDir();
        $this->assertStringStartsWith(realpath(sys_get_temp_dir()), realpath($dir));
        $this->assertNotSame(realpath(storage_path('app/private/backups')), realpath($dir));

        $dump = $this->actingAs($this->admin)->get('/pengaturan/backup/unduh?format=sql')->streamedContent();
        app(BackupService::class)->restoreSql($this->writeTemp($dump));
        $this->assertNotEmpty(glob($dir.'/pre-restore-*'));
    }

    public function test_restore_ditolak_tanpa_konfirmasi_atau_file_asing(): void
    {
        $dump = $this->actingAs($this->admin)->get('/pengaturan/backup/unduh?format=sql')->streamedContent();
        $file = fn ($c, $n = 'b.sql') => $this->csv($c, $n);

        $this->actingAs($this->admin)->post('/pengaturan/restore', ['file' => $file($dump), 'confirm' => 'restore', 'acknowledge' => true])->assertSessionHasErrors('confirm');
        $this->actingAs($this->admin)->post('/pengaturan/restore', ['file' => $file($dump), 'confirm' => 'RESTORE'])->assertSessionHasErrors('acknowledge');
        $this->actingAs($this->admin)->post('/pengaturan/restore', ['file' => UploadedFile::fake()->create('b.exe', 5), 'confirm' => 'RESTORE', 'acknowledge' => true])->assertSessionHasErrors('file');

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(BackupService::class)->restoreSql($this->writeTemp("DROP TABLE users;\n"));
    }

    public function test_restore_sql_non_dump_tidak_mengubah_data(): void
    {
        $before = User::query()->count();
        try {
            app(BackupService::class)->restoreSql($this->writeTemp("-- IPOSWEB-BACKUP v1\nDROP TABLE users;\n"));
            $this->fail('Seharusnya ditolak.');
        } catch (\Throwable) {
        }
        $this->assertSame($before, User::query()->count());
    }

    public function test_file_sqlite_asing_tidak_dikenali(): void
    {
        $this->assertFalse(BackupService::isSqliteFile($this->writeTemp('bukan database')));
    }

    private function writeTemp(string $content): string
    {
        $p = tempnam(sys_get_temp_dir(), 'ip8b');
        file_put_contents($p, $content);

        return $p;
    }

    // ---------------------------------------------------------------- hapus database

    public function test_hapus_database_wajib_permission_dan_konfirmasi_nama(): void
    {
        $profile = DatabaseConnection::query()->create(['name' => 'tokocabang', 'display_name' => 'Toko Cabang', 'driver' => 'sqlite', 'database' => 'database/profiles/tokocabang.sqlite']);

        $biasa = $this->userWith([], 'biasa');
        $this->actingAs($biasa)->delete("/database-connection/{$profile->id}", ['confirm_name' => 'tokocabang'])->assertForbidden();

        $this->actingAs($this->admin)->delete("/database-connection/{$profile->id}", ['confirm_name' => 'salah'])->assertSessionHasErrors('confirm_name');
        $this->assertNotNull($profile->fresh());

        $this->actingAs($this->admin)->delete("/database-connection/{$profile->id}", ['confirm_name' => 'tokocabang'])->assertSessionHasNoErrors();
        $this->assertNull(DatabaseConnection::query()->find($profile->id));
    }

    public function test_database_utama_tidak_boleh_dihapus(): void
    {
        $main = DatabaseConnection::query()->where('name', 'dbkasir')->first() ?? DatabaseConnection::query()->create(['name' => 'dbkasir', 'display_name' => 'dbkasir', 'driver' => 'sqlite', 'database' => 'database/database.sqlite']);
        $res = $this->actingAs($this->admin)->delete("/database-connection/{$main->id}", ['confirm_name' => 'dbkasir']);
        $this->assertNotNull(DatabaseConnection::query()->find($main->id));
        $this->assertTrue($res->isRedirection() || $res->status() >= 400);
        DB::connection()->getPdo();
    }

    public function test_pengaturan_database_menjalankan_vacuum_reindex_dan_dibatasi_izin(): void
    {
        $this->actingAs($this->admin)->get('/pengaturan/database')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Pengaturan/PengaturanDatabase')->has('info.database'));
        foreach (['vacuum', 'vacuum_full', 'reindex'] as $aksi) {
            $this->actingAs($this->admin)->post('/pengaturan/database', ['aksi' => $aksi])->assertSessionHasNoErrors();
        }
        $this->actingAs($this->admin)->post('/pengaturan/database', ['aksi' => 'hapus'])->assertSessionHasErrors('aksi');

        $biasa = $this->userWith([], 'tanpaizin');
        $this->actingAs($biasa)->get('/pengaturan/database')->assertForbidden();
    }
}
