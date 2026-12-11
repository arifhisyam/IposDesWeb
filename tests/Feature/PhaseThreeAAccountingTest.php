<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountLink;
use App\Models\Customer;
use App\Models\Item;
use App\Models\Journal;
use App\Models\JournalLine;
use App\Models\Sale;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\JournalPostingService;
use App\Services\SalesService;
use Database\Seeders\AccountSeeder;
use Database\Seeders\MasterPendukungSeeder;
use Database\Seeders\MasterRelasiSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PhaseThreeAAccountingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $kasir;

    private SalesService $sales;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RbacSeeder::class, MasterPendukungSeeder::class, MasterRelasiSeeder::class, AccountSeeder::class]);
        $this->admin = User::query()->where('username', 'admin')->firstOrFail();
        $this->kasir = User::query()->where('username', 'kasir')->firstOrFail();
        $this->sales = app(SalesService::class);
    }

    private function saldo(string $kode): float
    {
        return round((float) JournalLine::where('account_kode', $kode)->sum('debit') - (float) JournalLine::where('account_kode', $kode)->sum('kredit'), 2);
    }

    private function assertLedgerBalanced(): void
    {
        foreach (Journal::with('lines')->get() as $j) {
            $this->assertEqualsWithDelta($j->lines->sum('debit'), $j->lines->sum('kredit'), 0.001, "Jurnal {$j->no_transaksi} ({$j->jenis}) tidak seimbang");
        }
    }

    // ------------------------------------------------------------------ COA

    public function test_chart_of_accounts_has_all_groups_and_seeder_is_idempotent(): void
    {
        foreach (array_keys(AccountSeeder::GROUPS) as $kelompok) {
            $this->assertTrue(Account::where('kelompok', $kelompok)->where('is_header', false)->exists(), "Kelompok {$kelompok} belum punya akun detail");
        }
        $this->assertSame('D', Account::where('kode', '4-1200')->value('saldo_normal'), 'Retur penjualan bersaldo normal debit');
        $this->assertSame('PENDAPATAN_LAIN', Account::where('kode', '7-1100')->value('kelompok'));

        $count = Account::count();
        AccountLink::where('kunci', 'kas')->update(['account_kode' => '1-1102']);
        (new AccountSeeder)->run();
        $this->assertSame($count, Account::count());
        $this->assertSame('1-1102', AccountLink::where('kunci', 'kas')->value('account_kode'), 'Seeder tidak boleh menimpa pilihan user');

        $page = $this->actingAs($this->admin)->get('/akuntansi/perkiraan')->assertOk()->viewData('page');
        $this->assertSame('Akuntansi/Perkiraan', $page['component']);
        $this->assertCount(8, $page['props']['groups']);
        $kas = collect($page['props']['accounts'])->firstWhere('kode', '1-1101');
        $this->assertSame(2, $kas['level']);

        $this->actingAs($this->kasir)->get('/akuntansi/perkiraan')->assertForbidden();
        $this->actingAs($this->kasir)->get('/akuntansi/setting-perkiraan')->assertForbidden();
        $this->actingAs($this->kasir)->get('/akuntansi/saldo-awal-perkiraan')->assertForbidden();
    }

    public function test_account_crud_validates_hierarchy_and_usage(): void
    {
        $this->actingAs($this->admin);

        $this->post('/akuntansi/perkiraan', [
            'kode' => '6-2701', 'nama' => 'Biaya Iklan', 'kelompok' => 'BEBAN', 'parent_kode' => '6',
            'is_header' => false, 'saldo_normal' => 'D', 'mata_uang' => 'idr', 'is_active' => true,
        ])->assertSessionHasNoErrors();
        $acc = Account::where('kode', '6-2701')->firstOrFail();
        $this->assertSame('IDR', $acc->mata_uang);

        // kode harus sesuai digit kelompok, induk harus header & sekelompok
        $this->post('/akuntansi/perkiraan', ['kode' => '1-9999', 'nama' => 'X', 'kelompok' => 'BEBAN', 'saldo_normal' => 'D'])->assertSessionHasErrors('kode');
        $this->post('/akuntansi/perkiraan', ['kode' => '6-2702', 'nama' => 'X', 'kelompok' => 'BEBAN', 'parent_kode' => '6-2101', 'saldo_normal' => 'D'])->assertSessionHasErrors('parent_kode');
        $this->post('/akuntansi/perkiraan', ['kode' => '6-2703', 'nama' => 'X', 'kelompok' => 'BEBAN', 'parent_kode' => '1-1000', 'saldo_normal' => 'D'])->assertSessionHasErrors('parent_kode');
        $this->post('/akuntansi/perkiraan', ['kode' => '6-2701', 'nama' => 'Dup', 'kelompok' => 'BEBAN', 'saldo_normal' => 'D'])->assertSessionHasErrors('kode');

        $this->put("/akuntansi/perkiraan/{$acc->id}", [
            'kode' => '6-2701', 'nama' => 'Biaya Iklan & Promosi', 'kelompok' => 'BEBAN', 'parent_kode' => '6',
            'is_header' => false, 'saldo_normal' => 'D', 'is_active' => false,
        ])->assertSessionHasNoErrors();
        $this->assertFalse($acc->fresh()->is_active);

        // induk dengan sub akun & akun yang dipakai pemetaan tidak boleh dihapus
        $this->delete('/akuntansi/perkiraan/'.Account::where('kode', '6')->value('id'))->assertSessionHasErrors('akun');
        $this->delete('/akuntansi/perkiraan/'.Account::where('kode', '1-1101')->value('id'))->assertSessionHasErrors('akun');
        $kasId = Account::where('kode', '1-1101')->value('id');
        $this->put("/akuntansi/perkiraan/{$kasId}", ['kode' => '1-1199', 'nama' => 'Kas', 'kelompok' => 'ASET', 'parent_kode' => '1-1000', 'saldo_normal' => 'D'])
            ->assertSessionHasErrors('kode');

        $this->delete("/akuntansi/perkiraan/{$acc->id}")->assertSessionHasNoErrors();
        $this->assertNull(Account::where('kode', '6-2701')->first());
    }

    // ------------------------------------------------------------------ Setting Perkiraan

    public function test_account_settings_drive_automatic_posting(): void
    {
        $page = $this->actingAs($this->admin)->get('/akuntansi/setting-perkiraan')->assertOk()->viewData('page');
        $this->assertSame(['DATA_ITEM', 'PEMBELIAN', 'PENJUALAN', 'HUTANG_PIUTANG', 'LAIN'], array_column($page['props']['groups'], 'key'));

        $this->put('/akuntansi/setting-perkiraan', ['links' => ['kas' => '1-1000']])->assertSessionHasErrors('links.kas'); // akun induk
        $this->put('/akuntansi/setting-perkiraan', ['links' => ['tidak_ada' => '1-1101']])->assertSessionHasErrors('links');
        $this->put('/akuntansi/setting-perkiraan', ['links' => ['kas' => '1-1102', 'piutang_usaha' => '1-1601']])->assertSessionHasNoErrors();

        $this->assertSame('1-1102', app(JournalPostingService::class)->account('kas'));
    }

    // ------------------------------------------------------------------ Saldo awal perkiraan

    public function test_opening_balance_must_balance_and_posts_journal(): void
    {
        $this->actingAs($this->admin);

        $this->put('/akuntansi/saldo-awal-perkiraan', ['tanggal' => '2026-01-01', 'rows' => [
            ['kode' => '1-1101', 'debit' => 5000000], ['kode' => '3-1101', 'kredit' => 4000000],
        ]])->assertSessionHasErrors('rows');
        $this->assertSame(0, Journal::count());

        // akun sub-ledger (piutang usaha) tidak boleh diisi di sini
        $this->put('/akuntansi/saldo-awal-perkiraan', ['tanggal' => '2026-01-01', 'rows' => [
            ['kode' => '1-1601', 'debit' => 100], ['kode' => '3-1101', 'kredit' => 100],
        ]])->assertSessionHasErrors('rows');

        $this->put('/akuntansi/saldo-awal-perkiraan', ['tanggal' => '2026-01-01', 'rows' => [
            ['kode' => '1-1101', 'debit' => 5000000], ['kode' => '1-2104', 'debit' => 3000000],
            ['kode' => '2-2101', 'kredit' => 2000000], ['kode' => '3-1101', 'kredit' => 6000000],
        ]])->assertSessionHasNoErrors();

        $j = Journal::where('source_type', JournalPostingService::SRC_OPENING_BALANCE)->firstOrFail();
        $this->assertSame('SALDO_AWAL', $j->jenis);
        $this->assertEquals(8000000, $j->total);
        $this->assertEquals(5000000, $this->saldo('1-1101'));
        $this->assertEquals(-6000000, $this->saldo('3-1101'));

        $page = $this->get('/akuntansi/saldo-awal-perkiraan')->assertOk()->viewData('page');
        $this->assertSame('2026-01-01', substr($page['props']['tanggal'], 0, 10));
        $this->assertSame('Saldo Awal Piutang', collect($page['props']['rows'])->firstWhere('kode', '1-1601')['locked']);

        // simpan ulang = jurnal diganti (bukan ditambah); kosong = jurnal dihapus
        $this->put('/akuntansi/saldo-awal-perkiraan', ['tanggal' => '2026-01-01', 'rows' => [
            ['kode' => '1-1101', 'debit' => 1000], ['kode' => '3-1101', 'kredit' => 1000],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(1, Journal::count());
        $this->assertEquals(1000, $this->saldo('1-1101'));
        $this->put('/akuntansi/saldo-awal-perkiraan', ['tanggal' => '2026-01-01', 'rows' => []])->assertSessionHasNoErrors();
        $this->assertSame(0, Journal::count());
    }

    // ------------------------------------------------------------------ Saldo awal piutang

    public function test_opening_receivable_posts_journal_and_can_be_paid(): void
    {
        $this->actingAs($this->admin);
        $cust = Customer::query()->firstOrFail();

        $this->post('/akuntansi/saldo-awal-piutang', ['customer_id' => $cust->id, 'tanggal' => '2026-01-01', 'total' => 0])->assertSessionHasErrors('total');
        $this->post('/akuntansi/saldo-awal-piutang', [
            'customer_id' => $cust->id, 'tanggal' => '2026-01-01', 'jatuh_tempo' => '2026-02-01', 'no_faktur_ref' => 'OLD-77', 'total' => 750000,
        ])->assertSessionHasNoErrors();

        $sp = Sale::where('is_saldo_awal', true)->firstOrFail();
        $this->assertStringContainsString('/SP/', $sp->no_transaksi);
        $this->assertEquals(750000, (float) $sp->sisa_piutang);
        $this->assertEquals(750000, (float) $cust->fresh()->saldo_piutang);
        $this->assertEquals(750000, $this->saldo('1-1601'));
        $this->assertEquals(-750000, $this->saldo('3-9999'));

        // tidak tampil di daftar penjualan, tapi tampil di lookup pembayaran piutang
        $this->get("/penjualan/jual/{$sp->id}/edit")->assertNotFound();
        $lookup = $this->getJson("/penjualan/lookup/faktur?customer_id={$cust->id}&piutang=1")->json();
        $this->assertSame($sp->id, $lookup[0]['id']);
        $this->assertEmpty($this->getJson("/penjualan/lookup/faktur?customer_id={$cust->id}")->json());

        $pay = $this->sales->makePayment([
            'tanggal' => '2026-01-05', 'customer_id' => $cust->id, 'cara_bayar' => 'TUNAI',
            'allocations' => [['sale_id' => $sp->id, 'jumlah' => 250000]],
        ], $this->admin->id);
        $this->assertEquals(500000, (float) $sp->fresh()->sisa_piutang);
        $this->assertEquals(500000, $this->saldo('1-1601'));
        $this->assertEquals(250000, $this->saldo('1-1101'));

        $this->delete("/akuntansi/saldo-awal-piutang/{$sp->id}")->assertSessionHasErrors('sale');
        $this->put("/akuntansi/saldo-awal-piutang/{$sp->id}", ['customer_id' => $cust->id, 'tanggal' => '2026-01-01', 'total' => 100000])->assertSessionHasErrors('total');

        $this->sales->deletePayment($pay);
        $this->delete("/akuntansi/saldo-awal-piutang/{$sp->id}")->assertSessionHasNoErrors();
        $this->assertSame(0, Journal::count());
        $this->assertEquals(0, (float) $cust->fresh()->saldo_piutang);
    }

    // ------------------------------------------------------------------ Jurnal penjualan otomatis

    public function test_sale_return_and_receivable_payment_post_balanced_journals(): void
    {
        $pcs = Unit::query()->where('kode', 'PCS')->firstOrFail();
        $utm = Warehouse::query()->where('kode', 'UTM')->firstOrFail();
        $cust = Customer::query()->firstOrFail();
        $item = Item::query()->create([
            'kode' => 'AK-01', 'nama' => 'Barang Akuntansi', 'tipe' => 'barang', 'base_unit_id' => $pcs->id,
            'warehouse_id' => $utm->id, 'stok_awal' => 10, 'harga_pokok' => 60000, 'price_mode' => 'single',
        ]);

        $sale = $this->sales->createSale([
            'tanggal' => '2026-12-11', 'channel' => 'BACKOFFICE', 'customer_id' => $cust->id, 'warehouse_id' => $utm->id,
            'cara_bayar' => 'KREDIT', 'tempo_hari' => 30, 'pajak_persen' => 11, 'potongan' => 10000, 'biaya_lain' => 5000,
            'lines' => [['item_id' => $item->id, 'unit_id' => $pcs->id, 'qty' => 2, 'harga' => 100000]],
        ], $this->admin->id);

        // subtotal 200.000 - potongan 10.000 = 190.000; PPN 20.900; biaya 5.000 => total 215.900
        $this->assertEquals(215900, (float) $sale->total);
        $this->assertEquals(215900, $this->saldo('1-1601'));
        $this->assertEquals(-200000, $this->saldo('4-1100'));
        $this->assertEquals(10000, $this->saldo('4-1300'));
        $this->assertEquals(-20900, $this->saldo('2-1301'));
        $this->assertEquals(-5000, $this->saldo('7-1100'));
        $this->assertEquals(120000, $this->saldo('5-1100'));
        $this->assertEquals(-120000, $this->saldo('1-1301'));

        $ret = $this->sales->createReturn([
            'tanggal' => '2026-12-12', 'customer_id' => $cust->id, 'warehouse_id' => $utm->id, 'sale_id' => $sale->id,
            'lines' => [['item_id' => $item->id, 'unit_id' => $pcs->id, 'qty' => 1, 'harga' => 100000, 'ref_id' => $sale->items->first()->id]],
        ], $this->admin->id);
        $this->assertEquals(100000, $this->saldo('4-1200'));
        $this->assertEquals(115900, $this->saldo('1-1601'));
        $this->assertEquals(-60000, $this->saldo('1-1301'));

        $pay = $this->sales->makePayment([
            'tanggal' => '2026-12-13', 'customer_id' => $cust->id, 'cara_bayar' => 'BG_CEK', 'no_bg' => 'BG-AK-1',
            'allocations' => [['sale_id' => $sale->id, 'jumlah' => 115900]],
        ], $this->admin->id);
        $this->assertEquals(0, $this->saldo('1-1601'));
        $this->assertEquals(115900, $this->saldo('1-1701'));
        $this->sales->setBgStatus($pay, 'Cair', '2026-12-20');
        $this->assertEquals(0, $this->saldo('1-1701'));
        $this->assertEquals(115900, $this->saldo('1-1201'));
        $this->assertLedgerBalanced();

        // hapus berantai: jurnal ikut hilang
        $this->expectException(ValidationException::class);
        try {
            $this->sales->deleteSale($sale->fresh()); // masih ada retur
        } finally {
            $this->sales->deleteReturn($ret);
            $this->assertFalse(Journal::where('source_type', JournalPostingService::SRC_SALE_RETURN)->exists());
        }
    }

    public function test_item_account_override_including_retur_penjualan(): void
    {
        $pcs = Unit::query()->where('kode', 'PCS')->firstOrFail();
        $utm = Warehouse::query()->where('kode', 'UTM')->firstOrFail();
        $cust = Customer::query()->firstOrFail();

        $form = $this->actingAs($this->admin)->get('/master/item/baru')->assertOk()->viewData('page');
        $this->assertContains('4-1200', array_column($form['props']['accounts'], 'kode'));

        // override per item: retur & pendapatan ke akun khusus, sisanya ikut Setting Perkiraan (null)
        $item = Item::query()->create([
            'kode' => 'AK-RT', 'nama' => 'Barang Retur', 'tipe' => 'barang', 'base_unit_id' => $pcs->id, 'warehouse_id' => $utm->id,
            'stok_awal' => 5, 'harga_pokok' => 1000, 'price_mode' => 'single',
            'acc_pendapatan_jual' => '4-3100', 'acc_retur_jual' => '4-1300',
        ]);
        $this->assertNull($item->fresh()->acc_persediaan);

        $sale = $this->sales->createSale([
            'tanggal' => '2026-12-11', 'channel' => 'BACKOFFICE', 'customer_id' => $cust->id, 'warehouse_id' => $utm->id, 'cara_bayar' => 'KREDIT',
            'lines' => [['item_id' => $item->id, 'unit_id' => $pcs->id, 'qty' => 2, 'harga' => 5000]],
        ], $this->admin->id);
        $this->assertEquals(-10000, $this->saldo('4-3100'));

        $this->sales->createReturn([
            'tanggal' => '2026-12-11', 'customer_id' => $cust->id, 'warehouse_id' => $utm->id, 'sale_id' => $sale->id,
            'lines' => [['item_id' => $item->id, 'unit_id' => $pcs->id, 'qty' => 1, 'harga' => 5000, 'ref_id' => $sale->items->first()->id]],
        ], $this->admin->id);
        $this->assertEquals(5000, $this->saldo('4-1300'));
        $this->assertEquals(0, $this->saldo('4-1200'));

        // akun induk tidak boleh dipilih sebagai override
        $this->put("/master/item/{$item->id}", ['nama' => 'Barang Retur', 'tipe' => 'barang', 'acc_retur_jual' => '4'])
            ->assertSessionHasErrors('acc_retur_jual');
    }

    public function test_journal_posting_service_rejects_unbalanced_or_header_accounts(): void
    {
        $svc = app(JournalPostingService::class);
        $header = ['no_transaksi' => 'T-1', 'tanggal' => '2026-12-11', 'jenis' => 'TEST', 'source_type' => 'test', 'source_id' => 1];

        try {
            $svc->post($header, [['akun' => '1-1101', 'debit' => 100], ['akun' => '3-1101', 'kredit' => 90]]);
            $this->fail('Jurnal tidak seimbang harus ditolak');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('jurnal', $e->errors());
        }

        try {
            $svc->post($header, [['akun' => '1-1000', 'debit' => 100], ['akun' => '3-1101', 'kredit' => 100]]);
            $this->fail('Akun induk harus ditolak');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('1-1000', $e->errors()['jurnal'][0]);
        }

        $this->assertSame(0, Journal::count());
    }
}
