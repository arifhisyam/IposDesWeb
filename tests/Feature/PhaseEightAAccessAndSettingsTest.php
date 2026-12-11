<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\CompanyProfile;
use App\Models\Permission;
use App\Models\User;
use App\Models\UserGroup;
use App\Services\AccessGroupService;
use App\Services\AccountAccessService;
use App\Services\AppSettingService;
use App\Services\CashTransactionService;
use App\Services\DocumentNumberService;
use App\Services\ManualJournalService;
use App\Services\TransactionNumberService;
use Database\Seeders\AccountSeeder;
use Database\Seeders\MasterPendukungSeeder;
use Database\Seeders\MasterRelasiSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Fase 8A: hak akses (middleware + akun buku besar), user, perusahaan, pengaturan umum, nomor transaksi. */
class PhaseEightAAccessAndSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const FULL = ['can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_delete' => true, 'can_print' => true];

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->seed([RbacSeeder::class, MasterPendukungSeeder::class, MasterRelasiSeeder::class, AccountSeeder::class]);
        $this->admin = User::query()->where('username', 'admin')->firstOrFail();
    }

    /** @param  array<int|string,mixed>  $perms  daftar key (akses penuh) atau key => flags */
    private function userWith(array $perms, string $username = 'tester', array $groupAttrs = []): User
    {
        $group = UserGroup::query()->create(['code' => strtoupper($username), 'name' => $username, 'is_super_admin' => false] + $groupAttrs);
        foreach ($perms as $k => $v) {
            [$key, $flags] = is_int($k) ? [$v, self::FULL] : [$k, $v];
            $group->permissions()->attach(Permission::query()->where('key', $key)->firstOrFail()->id, $flags);
        }

        return User::query()->create(['username' => $username, 'name' => $username, 'location_code' => 'UTM', 'user_group_id' => $group->id, 'is_active' => true, 'password' => 'secret1']);
    }

    private function accounts(): array
    {
        $kas = Account::query()->detail()->where('kelompok', 'ASET')->orderBy('kode')->first();
        $lain = Account::query()->detail()->where('kelompok', 'ASET')->where('kode', '!=', $kas->kode)->orderBy('kode')->first();
        $biaya = Account::query()->detail()->where('kelompok', 'BEBAN')->orderBy('kode')->first();

        return [$kas, $lain, $biaya];
    }

    // ---------------------------------------------------------------- hak akses (middleware)

    public function test_halaman_pengaturan_ditolak_403_tanpa_permission_dan_diizinkan_dengan_permission(): void
    {
        $urls = ['/pengaturan/user', '/pengaturan/kelompok-akses', '/pengaturan/perusahaan', '/pengaturan/umum', '/pengaturan/periode', '/pengaturan/nomor-transaksi'];
        $tanpa = $this->userWith(['master.item' => ['can_view' => true]], 'tanpa');
        foreach ($urls as $url) {
            $this->actingAs($tanpa)->get($url)->assertForbidden();
        }

        $ada = $this->userWith(['pengaturan.user', 'pengaturan.perusahaan', 'pengaturan.umum', 'pengaturan.periode', 'pengaturan.nomor'], 'ada');
        foreach ($urls as $url) {
            $this->actingAs($ada)->get($url)->assertOk();
        }
    }

    public function test_aksi_tulis_butuh_permission_yang_sesuai(): void
    {
        $viewOnly = $this->userWith(['pengaturan.user' => ['can_view' => true]], 'viewer');
        $this->actingAs($viewOnly)->post('/pengaturan/user', [])->assertForbidden();
        $this->actingAs($viewOnly)->delete('/pengaturan/user/'.$this->admin->id)->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $this->admin->id]);
    }

    public function test_matrix_disimpan_dan_menentukan_akses(): void
    {
        $kasirGroup = UserGroup::query()->where('code', 'KASIR')->firstOrFail();
        $payload = [
            'name' => 'Kasir', 'description' => null,
            'permissions' => [
                'master.item' => ['view' => true, 'create' => true, 'edit' => false, 'delete' => false, 'print' => false],
                'pembelian.transaksi' => ['view' => true, 'create' => false, 'edit' => false, 'delete' => false, 'print' => true, 'lock' => true],
                'proses.bulanan' => ['view' => true], // tab "Akses": satu centang memberi seluruh aksi
                'menu.master' => ['view' => true],
            ],
            'all_ledger_accounts' => true, 'ledger_accounts' => [],
        ];
        $this->actingAs($this->admin)->put('/pengaturan/kelompok-akses/'.$kasirGroup->id, $payload)->assertRedirect();

        $kasir = User::query()->where('username', 'kasir')->first();
        $this->assertTrue($kasir->hasPermission('master.item', 'create'));
        $this->assertFalse($kasir->hasPermission('master.item', 'edit'));
        $this->assertTrue($kasir->hasPermission('pembelian.transaksi', 'lock'));
        $this->assertTrue($kasir->hasPermission('proses.bulanan', 'delete'));
        $this->assertTrue($kasir->permissionMap()['menu.master']['view']);
        // Permission yang tidak dikirim tidak ikut berubah.
        $this->assertTrue($kasir->hasPermission('penjualan.kasir', 'create'));
    }

    public function test_grup_super_admin_tidak_bisa_diubah_dan_admin_tidak_mencabut_akses_sendiri(): void
    {
        $adminGroup = UserGroup::query()->where('code', 'ADMIN')->firstOrFail();
        $this->actingAs($this->admin)->put('/pengaturan/kelompok-akses/'.$adminGroup->id, ['name' => 'X', 'permissions' => []])->assertSessionHasErrors('group');

        $mgr = $this->userWith(['pengaturan.user'], 'mgr');
        $this->actingAs($mgr)->put('/pengaturan/kelompok-akses/'.$mgr->user_group_id, [
            'name' => 'mgr', 'permissions' => ['pengaturan.user' => ['view' => false]],
        ])->assertSessionHasErrors('group');
        $this->assertTrue($mgr->fresh()->hasPermission('pengaturan.user', 'edit'));
    }

    public function test_grup_baru_bisa_dibuat_dan_grup_terpakai_tidak_bisa_dihapus(): void
    {
        $this->actingAs($this->admin)->post('/pengaturan/kelompok-akses', ['code' => 'SPV', 'name' => 'Supervisor'])->assertRedirect();
        $spv = UserGroup::query()->where('code', 'SPV')->firstOrFail();
        $this->actingAs($this->admin)->post('/pengaturan/kelompok-akses', ['code' => 'SPV', 'name' => 'Dobel'])->assertSessionHasErrors('code');

        $kasirGroup = UserGroup::query()->where('code', 'KASIR')->firstOrFail();
        $this->actingAs($this->admin)->delete('/pengaturan/kelompok-akses/'.$kasirGroup->id)->assertSessionHasErrors('group');
        $this->actingAs($this->admin)->delete('/pengaturan/kelompok-akses/'.$spv->id)->assertRedirect();
        $this->assertDatabaseMissing('user_groups', ['code' => 'SPV']);
    }

    public function test_layar_kelompok_akses_memuat_semua_tab_referensi(): void
    {
        $matrix = app(AccessGroupService::class)->matrix(UserGroup::query()->where('code', 'KASIR')->first());
        $this->assertSame(['master', 'transaksi', 'laporan', 'menu', 'lainnya'], array_keys($matrix));
        $this->assertArrayHasKey('lock', $matrix['transaksi']['columns']); // "Kunci No & Tgl"
        $this->assertTrue($matrix['menu']['flag_only']);

        $id = UserGroup::query()->where('code', 'KASIR')->value('id');
        $this->actingAs($this->admin)->get('/pengaturan/kelompok-akses?group='.$id)
            ->assertInertia(fn ($p) => $p->component('Pengaturan/KelompokAkses')->has('matrix.lainnya.rows')->has('ledger.accounts', 4));
    }

    // ---------------------------------------------------------------- akses akun buku besar

    public function test_akses_akun_buku_besar_membatasi_service_kas_dan_jurnal(): void
    {
        [$kas, $lain, $biaya] = $this->accounts();
        $user = $this->userWith(['akuntansi.kas', 'akuntansi.jurnal'], 'terbatas', ['all_ledger_accounts' => false]);
        $user->userGroup->ledgerAccounts()->create(['account_kode' => $kas->kode, 'slot' => 1]);
        $user->userGroup->ledgerAccounts()->create(['account_kode' => $biaya->kode, 'slot' => 2]);

        $access = app(AccountAccessService::class);
        $this->assertTrue($access->canAccess($user, $kas->kode));
        $this->assertFalse($access->canAccess($user, $lain->kode));
        $this->assertNull($access->allowedCodes($this->admin)); // super admin tanpa batas

        $cash = app(CashTransactionService::class);
        $ok = $cash->save('KELUAR', ['tanggal' => '2026-12-10', 'account_kode' => $kas->kode, 'lines' => [['account_kode' => $biaya->kode, 'jumlah' => 1000]]], $user);
        $this->assertNotNull($ok->id);

        try {
            $cash->save('KELUAR', ['tanggal' => '2026-12-10', 'account_kode' => $lain->kode, 'lines' => [['account_kode' => $biaya->kode, 'jumlah' => 1000]]], $user);
            $this->fail('Akun di luar akses seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('account_kode', $e->errors());
        }

        $this->expectException(ValidationException::class);
        app(ManualJournalService::class)->create(['tanggal' => '2026-12-10', 'lines' => [
            ['account_kode' => $biaya->kode, 'debit' => 500], ['account_kode' => $lain->kode, 'kredit' => 500],
        ]], $user);
    }

    public function test_halaman_kas_dan_laporan_buku_besar_menghormati_akses_akun(): void
    {
        [$kas, $lain, $biaya] = $this->accounts();
        $txLain = app(CashTransactionService::class)->save('KELUAR', ['tanggal' => '2026-12-10', 'account_kode' => $lain->kode, 'lines' => [['account_kode' => $biaya->kode, 'jumlah' => 700]]], $this->admin);

        $user = $this->userWith(['akuntansi.kas', 'laporan.keuangan'], 'terbatas2', ['all_ledger_accounts' => false]);
        $user->userGroup->ledgerAccounts()->create(['account_kode' => $kas->kode, 'slot' => 1]);

        $this->actingAs($user)->get("/akuntansi/kas-keluar/{$txLain->id}/edit")->assertForbidden();
        $this->actingAs($user)->delete("/akuntansi/kas-keluar/{$txLain->id}")->assertForbidden();
        $this->assertDatabaseHas('cash_transactions', ['id' => $txLain->id]);

        $this->actingAs($user)->get('/laporan/buku-besar?tampil=1&akun='.$lain->kode)->assertForbidden();
        $this->actingAs($user)->get('/laporan/buku-besar?tampil=1&akun='.$kas->kode)->assertOk();
        $this->actingAs($this->admin)->get('/laporan/buku-besar?tampil=1&akun='.$lain->kode)->assertOk();
    }

    public function test_akun_turunan_ikut_diizinkan_dan_opsi_semua_akun(): void
    {
        $parent = Account::query()->whereHas('children')->first();
        $child = $parent->children()->first();
        $grp = UserGroup::query()->create(['code' => 'P', 'name' => 'P', 'is_super_admin' => false, 'all_ledger_accounts' => false]);
        $u = User::query()->create(['username' => 'ptest', 'name' => 'p', 'location_code' => 'UTM', 'user_group_id' => $grp->id, 'is_active' => true, 'password' => 'secret1']);
        $this->assertSame([], app(AccountAccessService::class)->allowedCodes($u)); // tanpa akun terpilih = tidak ada akses

        $put = fn (array $extra) => $this->actingAs($this->admin)->put('/pengaturan/kelompok-akses/'.$grp->id, ['name' => 'P', 'permissions' => []] + $extra);

        $put(['all_ledger_accounts' => false, 'ledger_accounts' => [$parent->kode]])->assertRedirect();
        $this->assertTrue(app(AccountAccessService::class)->canAccess($u->fresh(), $child->kode));

        $put(['all_ledger_accounts' => true, 'ledger_accounts' => []]);
        $this->assertNull(app(AccountAccessService::class)->allowedCodes($u->fresh()));

        $put(['all_ledger_accounts' => false, 'ledger_accounts' => ['TIDAK-ADA']])->assertSessionHasErrors('ledger_accounts');
    }

    // ---------------------------------------------------------------- daftar user

    public function test_crud_user_reset_password_dan_user_nonaktif_tidak_bisa_login(): void
    {
        $kasirGroup = UserGroup::query()->where('code', 'KASIR')->firstOrFail();
        $base = ['username' => 'budi', 'name' => 'Budi', 'location_code' => 'UTM', 'user_group_id' => $kasirGroup->id, 'is_active' => true];

        $this->actingAs($this->admin)->post('/pengaturan/user', $base + ['password' => 'rahasia1'])->assertRedirect();
        $budi = User::query()->where('username', 'budi')->firstOrFail();
        $this->assertNotSame('rahasia1', $budi->password); // ter-hash
        $this->assertTrue(Hash::check('rahasia1', $budi->password));

        $this->actingAs($this->admin)->post('/pengaturan/user', ['name' => 'Dobel'] + $base + ['password' => 'abcd1234'])->assertSessionHasErrors('username');

        $this->actingAs($this->admin)->put("/pengaturan/user/{$budi->id}/reset-password", ['password' => 'baru1234'])->assertRedirect();
        $this->assertTrue(Hash::check('baru1234', $budi->fresh()->password));

        $this->actingAs($this->admin)->put("/pengaturan/user/{$budi->id}", ['is_active' => false, 'name' => 'Budi S'] + $base)->assertRedirect();
        $this->assertFalse($budi->fresh()->is_active);
        $this->assertTrue(Hash::check('baru1234', $budi->fresh()->password)); // password kosong = tidak berubah

        $this->post('/logout');
        $this->post('/login', ['username' => 'budi', 'password' => 'baru1234'])->assertSessionHasErrors('username');
        $this->assertGuest();

        $this->actingAs($this->admin)->delete("/pengaturan/user/{$budi->id}")->assertRedirect();
        $this->assertDatabaseMissing('users', ['username' => 'budi']);
    }

    public function test_user_dinonaktifkan_saat_login_keluar_dan_pengaman_admin_terakhir(): void
    {
        $kasirGroup = UserGroup::query()->where('code', 'KASIR')->firstOrFail();
        // Satu-satunya admin aktif tidak boleh dipindah grup / dihapus.
        $this->actingAs($this->admin)->put('/pengaturan/user/'.$this->admin->id, [
            'username' => 'admin', 'name' => 'ADMIN', 'location_code' => 'UTM', 'user_group_id' => $kasirGroup->id, 'is_active' => true,
        ])->assertSessionHasErrors('user_group_id');
        $this->actingAs($this->admin)->delete('/pengaturan/user/'.$this->admin->id)->assertSessionHasErrors('user');

        $kasir = User::query()->where('username', 'kasir')->firstOrFail();
        $kasir->update(['is_active' => false]);
        $this->actingAs($kasir)->get('/')->assertRedirect('/login');
    }

    // ---------------------------------------------------------------- data perusahaan & pengaturan umum

    public function test_data_perusahaan_disimpan_logo_dibatasi_dan_dipakai_kop_laporan(): void
    {
        Storage::fake('public');
        $base = ['nama' => 'PT Maju Jaya', 'alamat1' => 'Jl. Merdeka 1', 'alamat2' => 'Denpasar', 'telepon' => '0361-1', 'npwp' => '01.234'];

        $this->actingAs($this->admin)->post('/pengaturan/perusahaan', $base + ['logo' => UploadedFile::fake()->create('virus.exe', 10, 'application/octet-stream')])->assertSessionHasErrors('logo');
        $this->actingAs($this->admin)->post('/pengaturan/perusahaan', $base + ['logo' => UploadedFile::fake()->image('logo.png')->size(2048)])->assertSessionHasErrors('logo');
        $this->actingAs($this->admin)->post('/pengaturan/perusahaan', ['nama' => ''])->assertSessionHasErrors('nama');

        $this->actingAs($this->admin)->post('/pengaturan/perusahaan', $base + ['logo' => UploadedFile::fake()->image('logo.png', 80, 80)])->assertRedirect();
        $c = CompanyProfile::current();
        $this->assertSame('PT Maju Jaya', $c->nama);
        Storage::disk('public')->assertExists($c->logo_path);

        $this->actingAs($this->admin)->get('/laporan/neraca-saldo/cetak')
            ->assertInertia(fn ($page) => $page->where('company.nama', 'PT Maju Jaya')->where('company.alamat', 'Jl. Merdeka 1, Denpasar')->where('company.telepon', '0361-1'));

        $this->actingAs($this->admin)->post('/pengaturan/perusahaan', $base + ['hapus_logo' => true])->assertRedirect();
        $this->assertNull(CompanyProfile::current()->logo_path);
        Storage::disk('public')->assertMissing($c->logo_path);
    }

    public function test_pengaturan_umum_tersimpan_dengan_validasi_dan_background_unggahan(): void
    {
        Storage::fake('public');
        $this->actingAs($this->admin)->post('/pengaturan/umum', ['settings' => ['jatuh_tempo_hari' => 30, 'cek_stok_penjualan' => 'jika_habis', 'pembulatan_aktif' => true, 'pecahan_custom' => 100, 'tidak_dikenal' => 'x']])->assertRedirect();
        $s = new AppSettingService;
        $this->assertSame(30, $s->get('jatuh_tempo_hari'));
        $this->assertSame('jika_habis', $s->get('cek_stok_penjualan'));
        $this->assertTrue($s->get('pembulatan_aktif'));
        $this->assertNull(DB::table('app_settings')->where('key', 'tidak_dikenal')->first());

        $this->actingAs($this->admin)->post('/pengaturan/umum', ['settings' => ['cek_stok_penjualan' => 'ngawur']])->assertSessionHasErrors('settings.cek_stok_penjualan');
        $this->actingAs($this->admin)->post('/pengaturan/umum', ['settings' => ['jatuh_tempo_hari' => 5], 'background' => UploadedFile::fake()->create('x.php', 5)])->assertSessionHasErrors('background');

        $this->actingAs($this->admin)->post('/pengaturan/umum', ['settings' => ['jatuh_tempo_hari' => 5], 'background' => UploadedFile::fake()->image('bg.jpg', 100, 60)])->assertRedirect();
        $s = new AppSettingService;
        $this->assertSame('upload', $s->get('background_mode'));
        Storage::disk('public')->assertExists($s->get('background_path'));
    }

    // ---------------------------------------------------------------- penomoran transaksi

    public function test_nomor_bawaan_tetap_format_ipos_dan_reset_bulanan(): void
    {
        $svc = app(DocumentNumberService::class);
        $this->assertSame('0001/BL/UTM/1226', $svc->next('BL', 'UTM', Carbon::parse('2026-12-15')));
        $this->assertSame('0002/BL/UTM/1226', $svc->next('BL', 'UTM', Carbon::parse('2026-12-20')));
        $this->assertSame('0003/BL/UTM/1226', $svc->peek('BL', 'UTM', Carbon::parse('2026-12-21')));
        $this->assertSame('0001/BL/UTM/0127', $svc->next('BL', 'UTM', Carbon::parse('2027-01-02'))); // reset bulanan
        $this->assertSame('0001/JL/UTM/1226', $svc->next('JL', 'UTM', Carbon::parse('2026-12-15'))); // modul berbeda = counter berbeda
    }

    public function test_format_kustom_padding_dan_reset_tahunan(): void
    {
        $fmt = app(TransactionNumberService::class);
        $fmt->save('UTM', 'JL', ['JL', '-', '[THN]', '[BLN]', '-', '[CNT]', ''], 5, 'monthly');
        $fmt->save('UTM', 'BL', ['BL/', '[THN]', '/', '[CNT]', '', '', ''], 3, 'yearly');

        $svc = app(DocumentNumberService::class);
        $this->assertSame('JL-2612-00001', $svc->next('JL', 'UTM', Carbon::parse('2026-12-15')));
        $this->assertSame('JL-2612-00002', $svc->next('JL', 'UTM', Carbon::parse('2026-12-16')));
        $this->assertSame('JL-2701-00001', $svc->next('JL', 'UTM', Carbon::parse('2027-01-02')));

        $this->assertSame('BL/26/001', $svc->next('BL', 'UTM', Carbon::parse('2026-01-15')));
        $this->assertSame('BL/26/002', $svc->next('BL', 'UTM', Carbon::parse('2026-12-15'))); // tahunan: tidak reset antar bulan
        $this->assertSame('BL/27/001', $svc->next('BL', 'UTM', Carbon::parse('2027-01-02')));
        $this->assertSame('BL/26/003', $svc->peek('BL', 'UTM', Carbon::parse('2026-12-15')));
    }

    public function test_validasi_format_menolak_nomor_ganda_atau_terlalu_panjang(): void
    {
        $fmt = app(TransactionNumberService::class);
        $fmt->save('UTM', 'KM', ['[CNT]', '/KM/', '[BLNTHN]'], 4, 'monthly');

        $cases = [
            'tanpa [CNT]' => ['JL', [['JL', '-', '[BLNTHN]'], 4, 'monthly']],
            'bulanan tanpa kode bulan/tahun' => ['JL', [['JL', '-', '[CNT]'], 4, 'monthly']],
            'bulanan tanpa bulan' => ['JL', [['[CNT]', '/', '[THN]'], 4, 'monthly']],
            'CNT ganda' => ['JL', [['[CNT]', '[CNT]', '[BLNTHN]'], 4, 'monthly']],
            'lebih dari 32 karakter' => ['JL', [['[CNT]', 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', '[BLNTHN]'], 4, 'monthly']],
            'sama dengan modul lain' => ['KK', [['[CNT]', '/KM/', '[BLNTHN]'], 4, 'monthly']],
        ];
        foreach ($cases as $why => [$prefix, [$parts, $digit, $reset]]) {
            try {
                $fmt->save('UTM', $prefix, $parts, $digit, $reset);
                $this->fail("Seharusnya ditolak: {$why}");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('format', $e->errors(), $why);
            }
        }
        $this->assertDatabaseCount('transaction_number_formats', 1); // hanya KM yang sah
    }

    public function test_halaman_nomor_transaksi_simpan_no_terakhir_dan_reset(): void
    {
        $payload = ['kantor' => 'UTM', 'prefix' => 'KM', 'format' => ['KM', '-', '[BLNTHN]', '-', '[CNT]', '', ''], 'digit_count' => 3, 'reset_mode' => 'monthly', 'last_number' => 41];
        $this->actingAs($this->admin)->put('/pengaturan/nomor-transaksi', $payload)->assertRedirect();

        $this->assertSame('KM-1226-042', app(DocumentNumberService::class)->peek('KM', 'UTM', Carbon::today()));
        $this->actingAs($this->admin)->get('/pengaturan/nomor-transaksi?kantor=UTM')
            ->assertInertia(fn ($page) => $page->where('modules', fn ($m) => collect($m)->firstWhere('prefix', 'KM')['example'] === 'KM-1226-042'));

        $this->actingAs($this->admin)->post('/pengaturan/nomor-transaksi/reset', ['kantor' => 'UTM', 'prefix' => 'KM'])->assertRedirect();
        $this->assertSame('KM-1226-001', app(DocumentNumberService::class)->peek('KM', 'UTM', Carbon::today()));

        $this->actingAs($this->admin)->put('/pengaturan/nomor-transaksi', ['prefix' => 'XX'] + $payload)->assertSessionHasErrors('prefix');
        $this->actingAs($this->admin)->put('/pengaturan/nomor-transaksi', ['format' => ['KM', '-', '[CNT]']] + $payload)->assertSessionHasErrors('format');
    }

    public function test_reset_no_terakhir_ditolak_bila_nomor_berikutnya_sudah_dipakai_dokumen(): void
    {
        [$kas, , $biaya] = $this->accounts();
        $tx = app(CashTransactionService::class)->save('KELUAR', ['tanggal' => '2026-12-10', 'account_kode' => $kas->kode, 'lines' => [['account_kode' => $biaya->kode, 'jumlah' => 100]]], $this->admin);
        $this->assertSame('0001/KK/UTM/1226', $tx->no_transaksi);

        $this->expectException(ValidationException::class);
        app(TransactionNumberService::class)->resetCounter('KK', 'UTM', Carbon::parse('2026-12-10'));
    }

    public function test_dokumen_nyata_memakai_format_kustom_dan_nomor_tidak_ganda(): void
    {
        app(TransactionNumberService::class)->save('UTM', 'KK', ['KK', '[THN]', '[BLN]', '/', '[CNT]', '', ''], 4, 'monthly');
        [$kas, , $biaya] = $this->accounts();
        $svc = app(CashTransactionService::class);
        $nos = [];
        for ($i = 0; $i < 5; $i++) {
            $nos[] = $svc->save('KELUAR', ['tanggal' => '2026-12-10', 'account_kode' => $kas->kode, 'lines' => [['account_kode' => $biaya->kode, 'jumlah' => 100 + $i]]], $this->admin)->no_transaksi;
        }
        $this->assertSame(['KK2612/0001', 'KK2612/0002', 'KK2612/0003', 'KK2612/0004', 'KK2612/0005'], $nos);
        $this->assertCount(5, array_unique($nos));
    }
}
