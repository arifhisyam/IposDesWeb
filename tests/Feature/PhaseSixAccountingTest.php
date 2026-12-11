<?php

namespace Tests\Feature;

use App\Models\AccountingPeriod;
use App\Models\AccountLink;
use App\Models\CashTransaction;
use App\Models\ClosingLog;
use App\Models\FiscalYear;
use App\Models\Item;
use App\Models\Journal;
use App\Models\JournalLine;
use App\Models\Permission;
use App\Models\StockPeriodBalance;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserGroup;
use App\Models\Warehouse;
use App\Services\CashTransactionService;
use App\Services\JournalPostingService;
use App\Services\ManualJournalService;
use App\Services\MonthlyClosingService;
use App\Services\PeriodLockService;
use App\Services\StockMovementService;
use App\Services\YearEndClosingService;
use Database\Seeders\AccountSeeder;
use Database\Seeders\MasterPendukungSeeder;
use Database\Seeders\MasterRelasiSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Fase 6: Kas Masuk/Keluar/Transfer, Jurnal Umum, Proses Bulanan dan Proses Tahunan. */
class PhaseSixAccountingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $kasir;

    private CashTransactionService $cash;

    private MonthlyClosingService $monthly;

    private YearEndClosingService $yearly;

    private PeriodLockService $locks;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->seed([RbacSeeder::class, MasterPendukungSeeder::class, MasterRelasiSeeder::class, AccountSeeder::class]);
        $this->admin = User::query()->where('username', 'admin')->firstOrFail();
        $this->kasir = User::query()->where('username', 'kasir')->firstOrFail();
        $this->cash = app(CashTransactionService::class);
        $this->monthly = app(MonthlyClosingService::class);
        $this->yearly = app(YearEndClosingService::class);
        $this->locks = app(PeriodLockService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ------------------------------------------------------------------ helper

    private function saldo(string $kode): float
    {
        $q = JournalLine::query()->where('account_kode', $kode);

        return round((float) (clone $q)->sum('debit') - (float) (clone $q)->sum('kredit'), 2);
    }

    /** @param  array<int,string>  $akun */
    private function saldoMap(array $akun): array
    {
        return collect($akun)->mapWithKeys(fn ($k) => [$k => $this->saldo($k)])->all();
    }

    private function assertLedgerBalanced(): void
    {
        $this->assertSame(round((float) JournalLine::sum('debit'), 2), round((float) JournalLine::sum('kredit'), 2), 'Buku besar harus seimbang.');
        foreach (Journal::with('lines')->get() as $j) {
            $this->assertSame(round((float) $j->lines->sum('debit'), 2), round((float) $j->lines->sum('kredit'), 2), "Jurnal {$j->no_transaksi} tidak seimbang");
        }
    }

    private function masuk(string $tgl, float $jumlah, string $lawan = '4-3100', string $akun = '1-1101'): CashTransaction
    {
        return $this->cash->save('MASUK', [
            'tanggal' => $tgl, 'account_kode' => $akun, 'keterangan' => 'Uji',
            'lines' => [['account_kode' => $lawan, 'jumlah' => $jumlah]],
        ], $this->admin);
    }

    private function keluar(string $tgl, float $jumlah, string $biaya = '6-2301', string $akun = '1-1101'): CashTransaction
    {
        return $this->cash->save('KELUAR', [
            'tanggal' => $tgl, 'account_kode' => $akun, 'keterangan' => 'Uji',
            'lines' => [['account_kode' => $biaya, 'jumlah' => $jumlah]],
        ], $this->admin);
    }

    /** Proses Bulanan berurutan sampai periode (mulai Januari tahun periode bila belum ada yang terkunci). */
    private function lockThrough(string $periode): void
    {
        $last = $this->locks->lastLocked();
        $cur = $last
            ? Carbon::createFromFormat('Y-m-d', $last.'-01')->addMonth()
            : Carbon::createFromFormat('Y-m-d', substr($periode, 0, 4).'-01-01');
        while ($cur->format('Y-m') <= $periode) {
            $this->monthly->process($cur->format('Y-m'), $this->admin->id);
            $cur->addMonth();
        }
    }

    private function seedYear2025(): void
    {
        $this->masuk('2025-03-10', 1000000);               // pendapatan 4-3100
        $this->masuk('2025-04-02', 50000, '7-1100');       // pendapatan lain
        $this->keluar('2025-06-10', 300000);               // biaya 6-2301
        app(ManualJournalService::class)->create([         // HPP 200.000 dari persediaan
            'tanggal' => '2025-07-01', 'keterangan' => 'HPP manual',
            'lines' => [
                ['account_kode' => '5-1100', 'debit' => 200000],
                ['account_kode' => '1-1301', 'kredit' => 200000],
            ],
        ], $this->admin);
    }

    private function item(): Item
    {
        return Item::query()->create([
            'kode' => 'P6-1', 'nama' => 'Item Fase 6', 'tipe' => 'barang',
            'base_unit_id' => Unit::query()->where('kode', 'PCS')->value('id'),
            'warehouse_id' => Warehouse::query()->where('kode', 'UTM')->value('id'),
            'stok_awal' => 0, 'harga_pokok' => 1000, 'price_mode' => 'single',
        ]);
    }

    private function warehouseId(): int
    {
        return (int) Warehouse::query()->where('kode', 'UTM')->value('id');
    }

    private function stockIn(Item $item, float $qty, string $no, string $tgl): void
    {
        app(StockMovementService::class)->in($item->id, $this->warehouseId(), $qty, ['no_transaksi' => $no, 'tipe' => 'BELI', 'tanggal' => Carbon::parse($tgl)]);
    }

    private function assertRejected(callable $fn, string $key = 'periode'): void
    {
        try {
            $fn();
            $this->fail('Seharusnya ditolak (ValidationException).');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors());
        }
    }

    // ------------------------------------------------------------------ Kas

    public function test_kas_masuk_membentuk_jurnal_seimbang_dengan_referensi_dokumen(): void
    {
        $this->actingAs($this->admin);
        $this->post('/akuntansi/kas-masuk', [
            'tanggal' => '2026-12-10', 'account_kode' => '1-1101', 'keterangan' => 'Jasa servis',
            'lines' => [
                ['account_kode' => '4-2000', 'jumlah' => 700000, 'keterangan' => 'Servis'],
                ['account_kode' => '4-3100', 'jumlah' => 300000],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $tx = CashTransaction::firstOrFail();
        $this->assertStringStartsWith('0001/KM/UTM/', $tx->no_transaksi);
        $this->assertSame(1000000.0, $tx->total);
        $this->assertSame('IDR', $tx->mata_uang);

        $j = Journal::where('source_type', 'cash_transaction')->where('source_id', $tx->id)->firstOrFail();
        $this->assertSame('KAS_MASUK', $j->jenis);
        $this->assertSame($tx->no_transaksi, $j->no_transaksi);
        $this->assertSame(1000000.0, $this->saldo('1-1101'));
        $this->assertSame(-700000.0, $this->saldo('4-2000'));
        $this->assertLedgerBalanced();

        // edit = posting ulang, tetap satu jurnal
        $this->put("/akuntansi/kas-masuk/{$tx->id}", [
            'tanggal' => '2026-12-10', 'account_kode' => '1-1201',
            'lines' => [['account_kode' => '4-2000', 'jumlah' => 250000]],
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, Journal::where('source_type', 'cash_transaction')->count());
        $this->assertSame(0.0, $this->saldo('1-1101'));
        $this->assertSame(250000.0, $this->saldo('1-1201'));
        $this->assertLedgerBalanced();

        $this->delete("/akuntansi/kas-masuk/{$tx->id}")->assertSessionHasNoErrors();
        $this->assertSame(0, Journal::count());
        $this->assertSame(0, CashTransaction::count());
    }

    public function test_kas_keluar_dan_validasi_input(): void
    {
        $this->actingAs($this->admin);
        $this->post('/akuntansi/kas-keluar', [
            'tanggal' => '2026-12-11', 'account_kode' => '1-1201',
            'lines' => [['account_kode' => '6-2301', 'jumlah' => 450000], ['account_kode' => '6-2201', 'jumlah' => 150000]],
        ])->assertSessionHasNoErrors();

        $tx = CashTransaction::firstOrFail();
        $this->assertStringContainsString('/KK/', $tx->no_transaksi);
        $this->assertSame(600000.0, $tx->total);
        $this->assertSame(-600000.0, $this->saldo('1-1201'));
        $this->assertSame(450000.0, $this->saldo('6-2301'));
        $this->assertSame('KAS_KELUAR', Journal::firstOrFail()->jenis);
        $this->assertLedgerBalanced();

        // akun bukan kas/bank, akun lawan sama dengan kas, jumlah nol, akun header
        $base = ['tanggal' => '2026-12-11', 'account_kode' => '1-1101'];
        $this->post('/akuntansi/kas-keluar', ['account_kode' => '6-2301', 'lines' => [['account_kode' => '6-2301', 'jumlah' => 1]]] + $base)->assertSessionHasErrors('account_kode');
        $this->post('/akuntansi/kas-keluar', $base + ['lines' => [['account_kode' => '1-1101', 'jumlah' => 1]]])->assertSessionHasErrors('lines');
        $this->post('/akuntansi/kas-keluar', $base + ['lines' => [['account_kode' => '6-2301', 'jumlah' => 0]]])->assertSessionHasErrors('lines.0.jumlah');
        $this->post('/akuntansi/kas-keluar', $base + ['lines' => [['account_kode' => '6', 'jumlah' => 5]]])->assertSessionHasErrors('lines');
        $this->post('/akuntansi/kas-keluar', $base)->assertSessionHasErrors('lines');
        $this->assertSame(1, CashTransaction::count());
    }

    public function test_kas_transfer_membentuk_jurnal_dan_menolak_akun_sama(): void
    {
        $this->actingAs($this->admin);
        $this->post('/akuntansi/kas-transfer', [
            'tanggal' => '2026-12-12', 'account_kode' => '1-1101', 'account_tujuan' => '1-1201', 'jumlah' => 2500000, 'keterangan' => 'Setor bank',
        ])->assertSessionHasNoErrors();

        $tx = CashTransaction::firstOrFail();
        $this->assertStringContainsString('/KT/', $tx->no_transaksi);
        $this->assertSame(2500000.0, $this->saldo('1-1201'));
        $this->assertSame(-2500000.0, $this->saldo('1-1101'));
        $this->assertSame('KAS_TRANSFER', Journal::firstOrFail()->jenis);
        $this->assertLedgerBalanced();

        $this->post('/akuntansi/kas-transfer', ['tanggal' => '2026-12-12', 'account_kode' => '1-1101', 'account_tujuan' => '1-1101', 'jumlah' => 1])
            ->assertSessionHasErrors('account_tujuan');
        $this->post('/akuntansi/kas-transfer', ['tanggal' => '2026-12-12', 'account_kode' => '1-1101', 'account_tujuan' => '4-1100', 'jumlah' => 1])
            ->assertSessionHasErrors('account_tujuan');
        $this->post('/akuntansi/kas-transfer', ['tanggal' => '2026-12-12', 'account_kode' => '1-1101', 'account_tujuan' => '1-1201', 'jumlah' => 0])
            ->assertSessionHasErrors('jumlah');
        $this->assertSame(1, CashTransaction::count());

        $page = $this->get('/akuntansi/kas-transfer')->assertOk()->viewData('page');
        $this->assertSame('Akuntansi/Kas/Index', $page['component']);
        $this->assertCount(1, $page['props']['rows']['data']);
    }

    // ------------------------------------------------------------------ Jurnal Umum

    public function test_jurnal_umum_menolak_tidak_seimbang_dan_memakai_sen_bukan_float(): void
    {
        $this->actingAs($this->admin);

        $this->post('/akuntansi/jurnal', [
            'tanggal' => '2026-12-10', 'keterangan' => 'Salah',
            'lines' => [['account_kode' => '6-2301', 'debit' => 100000], ['account_kode' => '1-1101', 'kredit' => 99999.99]],
        ])->assertSessionHasErrors('lines');
        $this->assertSame(0, Journal::count());

        // 0,10 + 0,20 = 0,30 harus seimbang (float mentah akan gagal)
        $this->post('/akuntansi/jurnal', [
            'tanggal' => '2026-12-10', 'keterangan' => 'Sen',
            'lines' => [
                ['account_kode' => '6-2301', 'debit' => 0.10], ['account_kode' => '6-2201', 'debit' => 0.20],
                ['account_kode' => '1-1101', 'kredit' => 0.30],
            ],
        ])->assertSessionHasNoErrors();

        $j = Journal::firstOrFail();
        $this->assertSame('manual', $j->source_type);
        $this->assertSame($j->id, (int) $j->source_id);
        $this->assertSame('MANUAL', $j->jenis);
        $this->assertStringContainsString('/JU/', $j->no_transaksi);

        // satu baris / dua sisi sekaligus / akun header ditolak
        $this->post('/akuntansi/jurnal', ['tanggal' => '2026-12-10', 'lines' => [['account_kode' => '1-1101', 'debit' => 5]]])->assertSessionHasErrors('lines');
        $this->post('/akuntansi/jurnal', ['tanggal' => '2026-12-10', 'lines' => [
            ['account_kode' => '1-1101', 'debit' => 5, 'kredit' => 5], ['account_kode' => '6-2301', 'debit' => 5],
        ]])->assertSessionHasErrors('lines');
        $this->post('/akuntansi/jurnal', ['tanggal' => '2026-12-10', 'lines' => [
            ['account_kode' => '1', 'debit' => 5], ['account_kode' => '6-2301', 'kredit' => 5],
        ]])->assertSessionHasErrors('lines');
        $this->assertSame(1, Journal::count());
        $this->assertLedgerBalanced();
    }

    public function test_jurnal_otomatis_tidak_bisa_diubah_tetapi_manual_bisa(): void
    {
        $this->actingAs($this->admin);
        $tx = $this->masuk('2026-12-10', 100000);
        $auto = Journal::where('source_type', 'cash_transaction')->firstOrFail();

        $payload = ['tanggal' => '2026-12-10', 'lines' => [['account_kode' => '1-1101', 'debit' => 5], ['account_kode' => '6-2301', 'kredit' => 5]]];
        $this->put("/akuntansi/jurnal/{$auto->id}", $payload)->assertSessionHasErrors('jurnal');
        $this->delete("/akuntansi/jurnal/{$auto->id}")->assertSessionHasErrors('jurnal');
        $this->get("/akuntansi/jurnal/{$auto->id}/edit")->assertSessionHasErrors('jurnal');
        $this->assertSame(100000.0, $this->saldo('1-1101'));

        $manual = app(ManualJournalService::class)->create([
            'tanggal' => '2026-12-11', 'keterangan' => 'Penyesuaian',
            'lines' => [['account_kode' => '6-2301', 'debit' => 10000], ['account_kode' => '2-1501', 'kredit' => 10000]],
        ], $this->admin);

        $this->put("/akuntansi/jurnal/{$manual->id}", [
            'tanggal' => '2026-12-11', 'keterangan' => 'Revisi',
            'lines' => [['account_kode' => '6-2301', 'debit' => 12000], ['account_kode' => '2-1501', 'kredit' => 12000]],
        ])->assertSessionHasNoErrors();
        $this->assertSame(12000.0, $this->saldo('6-2301'));
        $this->assertSame(1, Journal::where('source_type', 'manual')->count());
        $this->assertSame($this->admin->id, (int) Journal::where('source_type', 'manual')->firstOrFail()->updated_by);

        $this->delete('/akuntansi/jurnal/'.Journal::where('source_type', 'manual')->value('id'))->assertSessionHasNoErrors();
        $this->assertSame(0, Journal::where('source_type', 'manual')->count());
        $this->assertSame($tx->no_transaksi, Journal::firstOrFail()->no_transaksi);

        // daftar jurnal dengan filter sumber
        $page = $this->get('/akuntansi/jurnal?dari=2026-12-01&sampai=2026-12-31&sumber=otomatis')->assertOk()->viewData('page');
        $this->assertSame('Akuntansi/Jurnal/Index', $page['component']);
        $this->assertCount(1, $page['props']['rows']['data']);
        $page = $this->get('/akuntansi/jurnal?dari=2026-12-01&sampai=2026-12-31&sumber=manual')->viewData('page');
        $this->assertCount(0, $page['props']['rows']['data']);
    }

    public function test_hak_akses_kas_jurnal_dan_proses(): void
    {
        $this->actingAs($this->kasir);
        $this->get('/akuntansi/kas-masuk')->assertForbidden();
        $this->post('/akuntansi/kas-keluar', [])->assertForbidden();
        $this->get('/akuntansi/jurnal')->assertForbidden();
        $this->get('/proses/bulanan')->assertForbidden();
        $this->post('/proses/bulanan/buka-kunci', ['bulan' => 1, 'tahun' => 2026, 'alasan' => 'x', 'konfirmasi' => 1])->assertForbidden();
        $this->post('/proses/tahunan/buka', ['tahun' => 2025, 'alasan' => 'x', 'konfirmasi' => 1])->assertForbidden();

        // akuntan: boleh proses bulanan/tahunan, tetapi tidak punya izin buka kunci
        $group = UserGroup::create(['code' => 'AKT', 'name' => 'Akuntan', 'is_super_admin' => false]);
        foreach (['proses.bulanan', 'proses.tahunan'] as $key) {
            $group->permissions()->attach(Permission::where('key', $key)->value('id'), ['can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_delete' => false, 'can_print' => false]);
        }
        $akt = User::create(['username' => 'akt', 'name' => 'Akuntan', 'email' => 'akt@x.test', 'password' => Hash::make('x'), 'user_group_id' => $group->id, 'is_active' => true, 'location_code' => 'UTM']);
        $this->actingAs($akt);
        $this->get('/proses/bulanan')->assertOk();
        $this->post('/proses/bulanan/buka-kunci', ['bulan' => 1, 'tahun' => 2026, 'alasan' => 'x', 'konfirmasi' => 1])->assertForbidden();
        $this->post('/proses/tahunan/buka', ['tahun' => 2025, 'alasan' => 'x', 'konfirmasi' => 1])->assertForbidden();
    }

    // ------------------------------------------------------------------ Proses Bulanan

    public function test_proses_bulanan_saldo_kunci_dan_penolakan_transaksi_di_periode_terkunci(): void
    {
        $this->actingAs($this->admin);
        $oct = $this->masuk('2026-10-10', 800000);
        $this->keluar('2026-10-15', 300000);
        $nov = $this->masuk('2026-11-05', 100000);
        $item = $this->item();
        $stock = app(StockMovementService::class);
        $this->stockIn($item, 10, 'BL-OKT', '2026-10-12');
        $stock->out($item->id, $this->warehouseId(), 4, ['no_transaksi' => 'JL-NOV', 'tipe' => 'JUAL', 'tanggal' => Carbon::parse('2026-11-03')]);

        // berurutan: November sebelum Oktober ditolak; bulan yang belum berjalan ditolak; konfirmasi wajib
        $this->post('/proses/bulanan', ['bulan' => 11, 'tahun' => 2026, 'konfirmasi' => 1])->assertSessionHasErrors('periode');
        $this->post('/proses/bulanan', ['bulan' => 1, 'tahun' => 2027, 'konfirmasi' => 1])->assertSessionHasErrors('periode');
        $this->post('/proses/bulanan', ['bulan' => 10, 'tahun' => 2026])->assertSessionHasErrors('konfirmasi');
        $this->assertSame([], $this->locks->lockedPeriods());

        $this->post('/proses/bulanan', ['bulan' => 10, 'tahun' => 2026, 'konfirmasi' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['2026-10'], $this->locks->lockedPeriods());

        // saldo benar
        $kas = DB::table('account_period_balances')->where(['periode' => '2026-10', 'account_kode' => '1-1101'])->first();
        $this->assertEquals([0, 800000, 300000, 500000], [(float) $kas->saldo_awal, (float) $kas->mutasi_debit, (float) $kas->mutasi_kredit, (float) $kas->saldo_akhir]);
        $stok = StockPeriodBalance::where(['periode' => '2026-10', 'item_id' => $item->id])->firstOrFail();
        $this->assertEquals([0, 10, 0, 10, 10000], [(float) $stok->qty_awal, (float) $stok->qty_masuk, (float) $stok->qty_keluar, (float) $stok->qty_akhir, (float) $stok->nilai_akhir]);

        // transaksi di periode terkunci ditolak: dibuat, diubah, dihapus (kas, jurnal manual, stok)
        $line = ['account_kode' => '4-3100', 'jumlah' => 1];
        $this->post('/akuntansi/kas-masuk', ['tanggal' => '2026-10-20', 'account_kode' => '1-1101', 'lines' => [$line]])->assertSessionHasErrors('tanggal');
        $this->put("/akuntansi/kas-masuk/{$oct->id}", ['tanggal' => '2026-10-10', 'account_kode' => '1-1101', 'lines' => [$line]])->assertSessionHasErrors('tanggal');
        $this->put("/akuntansi/kas-masuk/{$oct->id}", ['tanggal' => '2026-11-10', 'account_kode' => '1-1101', 'lines' => [$line]])->assertSessionHasErrors('tanggal'); // tanggal lama terkunci
        $this->delete("/akuntansi/kas-masuk/{$oct->id}")->assertSessionHasErrors('tanggal');
        $this->post('/akuntansi/jurnal', ['tanggal' => '2026-10-31', 'lines' => [['account_kode' => '1-1101', 'debit' => 1], ['account_kode' => '6-2301', 'kredit' => 1]]])->assertSessionHasErrors('tanggal');
        $this->assertSame(800000.0, CashTransaction::find($oct->id)->total);
        $this->assertNotNull(Journal::where('source_id', $oct->id)->first());

        $this->assertRejected(fn () => $this->stockIn($item, 1, 'BL-X', '2026-10-25'), 'tanggal');
        $this->assertRejected(fn () => $stock->removeTransaction('BL-OKT'), 'tanggal');

        // November masih terbuka
        $this->put("/akuntansi/kas-masuk/{$nov->id}", ['tanggal' => '2026-11-05', 'account_kode' => '1-1101', 'lines' => [['account_kode' => '4-3100', 'jumlah' => 120000]]])->assertSessionHasNoErrors();
        $this->assertLedgerBalanced();

        // idempoten: proses ulang tidak menggandakan saldo/snapshot
        $before = DB::table('account_period_balances')->where('periode', '2026-10')->count();
        $this->post('/proses/bulanan', ['bulan' => 10, 'tahun' => 2026, 'konfirmasi' => 1, 'perbaikan_stok' => 1])->assertSessionHasNoErrors();
        $this->assertSame($before, DB::table('account_period_balances')->where('periode', '2026-10')->count());
        $this->assertSame(1, StockPeriodBalance::where(['periode' => '2026-10', 'item_id' => $item->id])->count());
        $this->assertSame(1, AccountingPeriod::where('periode', '2026-10')->count());
        $this->assertSame(1, ClosingLog::where(['tipe' => 'BULAN', 'periode' => '2026-10', 'aksi' => 'LOCK'])->count());

        // November: saldo awal = saldo akhir Oktober
        $this->post('/proses/bulanan', ['bulan' => 11, 'tahun' => 2026, 'konfirmasi' => 1])->assertSessionHasNoErrors();
        $kasNov = DB::table('account_period_balances')->where(['periode' => '2026-11', 'account_kode' => '1-1101'])->first();
        $this->assertEquals([500000, 120000, 0, 620000], [(float) $kasNov->saldo_awal, (float) $kasNov->mutasi_debit, (float) $kasNov->mutasi_kredit, (float) $kasNov->saldo_akhir]);
        $stokNov = StockPeriodBalance::where(['periode' => '2026-11', 'item_id' => $item->id])->firstOrFail();
        $this->assertEquals([10, 4, 6], [(float) $stokNov->qty_awal, (float) $stokNov->qty_keluar, (float) $stokNov->qty_akhir]);
    }

    public function test_kunci_bulan_tidak_berurutan_ditolak_dan_buka_kunci_hanya_mundur_berurutan(): void
    {
        $this->actingAs($this->admin);
        $this->masuk('2026-09-10', 100000);

        // Oktober sebelum September (bulan transaksi pertama) ditolak
        $this->assertRejected(fn () => $this->monthly->process('2026-10', $this->admin->id));
        $this->monthly->process('2026-09', $this->admin->id);

        // melompati Oktober ke November ditolak
        $this->assertRejected(fn () => $this->monthly->process('2026-11', $this->admin->id));
        $this->assertSame(['2026-09'], $this->locks->lockedPeriods());
        $this->monthly->process('2026-10', $this->admin->id);
        $this->monthly->process('2026-11', $this->admin->id);

        // buka kunci hanya dari bulan terakhir (mundur berurutan)
        $this->post('/proses/bulanan/buka-kunci', ['bulan' => 9, 'tahun' => 2026, 'alasan' => 'Koreksi', 'konfirmasi' => 1])->assertSessionHasErrors('periode');
        $this->post('/proses/bulanan/buka-kunci', ['bulan' => 11, 'tahun' => 2026, 'konfirmasi' => 1])->assertSessionHasErrors('alasan');
        $this->post('/proses/bulanan/buka-kunci', ['bulan' => 11, 'tahun' => 2026, 'alasan' => 'Koreksi', 'konfirmasi' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['2026-09', '2026-10'], $this->locks->lockedPeriods());

        $p = AccountingPeriod::where('periode', '2026-11')->firstOrFail();
        $this->assertSame('OPEN', $p->status);
        $this->assertSame($this->admin->id, (int) $p->unlocked_by);
        $this->assertNotNull($p->unlocked_at);
        $this->assertSame('Koreksi', $p->alasan_buka);
        $this->assertSame(0, DB::table('account_period_balances')->where('periode', '2026-11')->count());
        $this->assertSame(1, ClosingLog::where(['periode' => '2026-11', 'aksi' => 'UNLOCK', 'user_id' => $this->admin->id])->count());

        // November terbuka lagi: transaksi diperbolehkan, lalu bisa dikunci ulang
        $this->masuk('2026-11-20', 5000);
        $this->monthly->process('2026-11', $this->admin->id);
        $this->assertSame(['2026-09', '2026-10', '2026-11'], $this->locks->lockedPeriods());
    }

    // ------------------------------------------------------------------ Proses Tahunan

    public function test_proses_tahunan_menolak_bila_ada_bulan_belum_diproses(): void
    {
        $this->actingAs($this->admin);
        $this->seedYear2025();
        $this->lockThrough('2025-11'); // Desember belum

        $res = $this->post('/proses/tahunan', ['tahun' => 2025, 'konfirmasi' => 1])->assertSessionHasErrors('tahun');
        $this->assertStringContainsString('Desember', $res->baseResponse->getSession()->get('errors')->first('tahun'));
        $this->post('/proses/tahunan', ['tahun' => 2025])->assertSessionHasErrors('konfirmasi');
        $this->assertSame(0, FiscalYear::count());
        $this->assertSame(0, Journal::where('source_type', 'year_end_closing')->count());
    }

    public function test_proses_tahunan_closing_entry_carry_forward_dan_idempoten(): void
    {
        $this->actingAs($this->admin);
        $this->seedYear2025();
        $item = $this->item();
        $this->stockIn($item, 10, 'BL-25', '2025-05-02');
        $this->lockThrough('2025-12');

        $this->assertSame(-1000000.0, $this->saldo('4-3100')); // sebelum closing akun nominal bersaldo

        $this->post('/proses/tahunan', ['tahun' => 2025, 'konfirmasi' => 1])->assertSessionHasNoErrors();

        // closing entry: laba = 1.000.000 + 50.000 - 300.000 - 200.000 = 550.000
        $closing = Journal::where(['source_type' => 'year_end_closing', 'source_id' => 2025])->with('lines')->firstOrFail();
        $this->assertSame('TUTUP_TAHUN', $closing->jenis);
        $this->assertSame('2025-12-31', $closing->tanggal->toDateString());
        $this->assertSame(round((float) $closing->lines->sum('debit'), 2), round((float) $closing->lines->sum('kredit'), 2));
        $this->assertSame(1050000.0, round((float) $closing->lines->sum('debit'), 2));
        $this->assertSame(-550000.0, $this->saldo('3-2101'));
        foreach (['4-3100', '7-1100', '6-2301', '5-1100'] as $nominal) {
            $this->assertSame(0.0, $this->saldo($nominal), "Akun nominal {$nominal} harus nol setelah closing");
        }

        $fy = FiscalYear::where('tahun', 2025)->firstOrFail();
        $this->assertSame('CLOSED', $fy->status);
        $this->assertSame(550000.0, $fy->laba_bersih);
        $this->assertSame($closing->id, (int) $fy->closing_journal_id);
        $this->assertSame($this->admin->id, (int) $fy->closed_by);

        // carry-forward: saldo awal 2026 = saldo akhir akun riil 2025; akun nominal tidak ada
        $open = DB::table('account_year_openings')->where('tahun', 2026)->get()->keyBy('account_kode');
        $this->assertEquals(750000, $open['1-1101']->debit);
        $this->assertEquals(200000, $open['1-1301']->kredit);
        $this->assertEquals(550000, $open['3-2101']->kredit);
        $this->assertFalse($open->has('4-3100') || $open->has('6-2301') || $open->has('5-1100'));
        $this->assertEquals((float) $open->sum('debit'), (float) $open->sum('kredit'));
        foreach ($open as $kode => $row) {
            $this->assertEquals($this->saldo($kode), round($row->debit - $row->kredit, 2), "Saldo awal {$kode} harus sama dengan saldo akhir 2025");
        }

        // carry-forward stok: stok akhir Desember 2025 -> stok awal Januari 2026
        $jan = StockPeriodBalance::where(['periode' => '2026-01', 'item_id' => $item->id])->firstOrFail();
        $this->assertEquals([10, 10000, 10], [(float) $jan->qty_awal, (float) $jan->nilai_awal, (float) $jan->qty_akhir]);

        // idempoten: dijalankan ulang tidak menggandakan jurnal tutup / saldo awal
        $journals = Journal::count();
        $openings = DB::table('account_year_openings')->count();
        $this->post('/proses/tahunan', ['tahun' => 2025, 'konfirmasi' => 1])->assertSessionHasNoErrors();
        $this->assertSame($journals, Journal::count());
        $this->assertSame($openings, DB::table('account_year_openings')->count());
        $this->assertSame(-550000.0, $this->saldo('3-2101'));
        $this->assertSame(1, ClosingLog::where(['tipe' => 'TAHUN', 'aksi' => 'CLOSE'])->count());
        $this->assertLedgerBalanced();

        // tahun tertutup: transaksi di tahun itu ditolak
        $this->post('/akuntansi/kas-masuk', ['tanggal' => '2025-12-31', 'account_kode' => '1-1101', 'lines' => [['account_kode' => '4-3100', 'jumlah' => 1]]])->assertSessionHasErrors('tanggal');
    }

    public function test_jurnal_tutup_tidak_terblokir_kuncinya_sendiri_dan_bypass_tidak_terbuka_untuk_umum(): void
    {
        $this->seedYear2025();
        $this->lockThrough('2025-12');

        // jalur biasa ke 31 Des 2025 (periode terkunci) ditolak
        $this->assertRejected(fn () => app(JournalPostingService::class)->post(
            ['no_transaksi' => 'X', 'tanggal' => '2025-12-31', 'jenis' => 'UJI', 'source_type' => 'uji', 'source_id' => 1],
            [['akun' => '1-1101', 'debit' => 1], ['akun' => '4-3100', 'kredit' => 1]],
        ), 'tanggal');

        // jurnal tutup tetap berhasil diposting ke Desember 2025 yang terkunci
        $this->yearly->close(2025, $this->admin->id);
        $this->assertSame(1, Journal::where('source_type', 'year_end_closing')->whereDate('tanggal', '2025-12-31')->count());
        $this->assertTrue($this->locks->isLocked('2025-12-31'), 'Setelah closing periode kembali terkunci.');

        // bypass hanya untuk service closing
        $this->expectException(\InvalidArgumentException::class);
        $this->locks->runAsClosing($this, fn () => true);
    }

    public function test_laba_ditahan_dari_pengaturan_dan_harus_akun_modal(): void
    {
        $this->actingAs($this->admin);
        $this->seedYear2025();
        $this->lockThrough('2025-12');

        // akun bukan Modal ditolak sebelum closing
        AccountLink::where('kunci', 'laba_ditahan')->update(['account_kode' => '1-1101']);
        $this->post('/proses/tahunan', ['tahun' => 2025, 'konfirmasi' => 1])->assertSessionHasErrors('tahun');
        $this->assertSame(0, Journal::where('source_type', 'year_end_closing')->count());
        $this->assertSame(0, FiscalYear::count());

        // akun Modal lain dipakai (tidak di-hardcode 3-2101)
        AccountLink::where('kunci', 'laba_ditahan')->update(['account_kode' => '3-1101']);
        app(JournalPostingService::class)->flushLinks();
        $this->post('/proses/tahunan', ['tahun' => 2025, 'konfirmasi' => 1])->assertSessionHasNoErrors();
        $this->assertSame(-550000.0, $this->saldo('3-1101'));
        $this->assertSame(0.0, $this->saldo('3-2101'));
    }

    public function test_buka_tutup_tahun_mengembalikan_saldo_ke_kondisi_sebelum_closing(): void
    {
        $this->actingAs($this->admin);
        $this->seedYear2025();
        $item = $this->item();
        $this->stockIn($item, 10, 'BL-25', '2025-05-02');
        $this->lockThrough('2025-12');

        $akun = ['1-1101', '1-1301', '3-2101', '4-3100', '7-1100', '6-2301', '5-1100'];
        $before = $this->saldoMap($akun);
        $journalsBefore = Journal::count();
        $dec = fn () => DB::table('account_period_balances')->where('periode', '2025-12')->orderBy('account_kode')->get(['account_kode', 'saldo_akhir'])->toArray();
        $decBefore = $dec();

        $this->yearly->close(2025, $this->admin->id);
        $this->assertNotEquals($before, $this->saldoMap($akun));

        // Desember 2025 tidak bisa dibuka kuncinya selama tahun masih tertutup
        $this->post('/proses/bulanan/buka-kunci', ['bulan' => 12, 'tahun' => 2025, 'alasan' => 'x', 'konfirmasi' => 1])->assertSessionHasErrors('periode');

        // Januari 2026 sudah dikunci -> buka tutup tahun ditolak sampai kunci Januari dibuka
        $this->monthly->process('2026-01', $this->admin->id);
        $this->post('/proses/tahunan/buka', ['tahun' => 2025, 'alasan' => 'Salah input', 'konfirmasi' => 1])->assertSessionHasErrors('tahun');
        $this->post('/proses/bulanan/buka-kunci', ['bulan' => 1, 'tahun' => 2026, 'alasan' => 'Mundur', 'konfirmasi' => 1])->assertSessionHasNoErrors();

        // alasan dan konfirmasi wajib
        $this->post('/proses/tahunan/buka', ['tahun' => 2025, 'konfirmasi' => 1])->assertSessionHasErrors('alasan');
        $this->post('/proses/tahunan/buka', ['tahun' => 2025, 'alasan' => 'Salah input'])->assertSessionHasErrors('konfirmasi');
        $this->post('/proses/tahunan/buka', ['tahun' => 2025, 'alasan' => 'Salah input', 'konfirmasi' => 1])->assertSessionHasNoErrors();

        // saldo kembali seperti sebelum closing
        $this->assertSame($before, $this->saldoMap($akun));
        $this->assertSame($journalsBefore, Journal::count());
        $this->assertSame(0, Journal::where('source_type', 'year_end_closing')->count());
        $this->assertSame(0, DB::table('account_year_openings')->count());
        $this->assertSame(0, StockPeriodBalance::where('periode', '2026-01')->count());
        $this->assertEquals($decBefore, $dec());

        $fy = FiscalYear::where('tahun', 2025)->firstOrFail();
        $this->assertSame('OPEN', $fy->status);
        $this->assertNull($fy->closing_journal_id);
        $this->assertSame($this->admin->id, (int) $fy->reopened_by);
        $this->assertNotNull($fy->reopened_at);
        $this->assertSame('Salah input', $fy->alasan_buka);
        $this->assertSame(1, ClosingLog::where(['tipe' => 'TAHUN', 'periode' => '2025', 'aksi' => 'REOPEN', 'user_id' => $this->admin->id, 'alasan' => 'Salah input'])->count());
        $this->assertLedgerBalanced();

        // tutup ulang menghasilkan hasil yang sama
        $this->yearly->close(2025, $this->admin->id);
        $this->assertSame(-550000.0, $this->saldo('3-2101'));
        $this->assertSame(1, Journal::where('source_type', 'year_end_closing')->count());
    }
}
