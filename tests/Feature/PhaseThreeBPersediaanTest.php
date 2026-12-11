<?php

namespace Tests\Feature;

use App\Models\InventoryDocument;
use App\Models\Item;
use App\Models\ItemSerial;
use App\Models\Journal;
use App\Models\JournalLine;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\JournalPostingService;
use App\Services\StockMovementService;
use Database\Seeders\MasterPendukungSeeder;
use Database\Seeders\MasterRelasiSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhaseThreeBPersediaanTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Warehouse $utm;

    private Warehouse $gd;

    private Unit $pcs;

    private StockMovementService $stock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RbacSeeder::class, MasterPendukungSeeder::class, MasterRelasiSeeder::class]);
        $this->admin = User::query()->where('username', 'admin')->firstOrFail();
        $this->utm = Warehouse::query()->where('kode', 'UTM')->firstOrFail();
        $this->gd = Warehouse::query()->where('kode', 'GD')->firstOrFail();
        $this->pcs = Unit::query()->where('kode', 'PCS')->firstOrFail();
        $this->stock = app(StockMovementService::class);
        $this->actingAs($this->admin);
    }

    private function item(string $kode, array $extra = []): Item
    {
        return Item::query()->create($extra + [
            'kode' => $kode, 'nama' => "Item {$kode}", 'tipe' => 'barang', 'base_unit_id' => $this->pcs->id,
            'warehouse_id' => $this->utm->id, 'stok_awal' => 0, 'harga_pokok' => 1000, 'price_mode' => 'single',
        ]);
    }

    private function saldo(string $kode): float
    {
        return round((float) JournalLine::where('account_kode', $kode)->sum('debit') - (float) JournalLine::where('account_kode', $kode)->sum('kredit'), 2);
    }

    private function journalOf(InventoryDocument $doc): ?Journal
    {
        return Journal::where('source_type', JournalPostingService::SRC_INVENTORY)->where('source_id', $doc->id)->first();
    }

    public function test_saldo_awal_item_per_gudang_with_serial_and_opening_journal(): void
    {
        $a = $this->item('SA-A');
        $sn = $this->item('SA-SN', ['is_serial' => true]);

        $this->get('/persediaan/saldo-awal')->assertRedirect('/persediaan/saldo-awal/baru');
        $this->get('/persediaan/saldo-awal/baru')->assertOk()->assertInertia(fn ($p) => $p->component('Persediaan/ItemForm')->where('tipe', 'SALDO_AWAL'));

        // gudang per baris wajib
        $this->post('/persediaan/saldo-awal', ['tanggal' => '2026-01-01', 'lines' => [['item_id' => $a->id, 'qty' => 5]]])
            ->assertSessionHasErrors('lines.0.warehouse_id');

        $this->post('/persediaan/saldo-awal', ['tanggal' => '2026-01-01', 'lines' => [
            ['item_id' => $a->id, 'warehouse_id' => $this->utm->id, 'qty' => 10, 'harga' => 1500],
            ['item_id' => $a->id, 'warehouse_id' => $this->gd->id, 'qty' => 4, 'harga' => 1500],
            ['item_id' => $sn->id, 'warehouse_id' => $this->utm->id, 'qty' => 2, 'harga' => 50000, 'serials' => ['SN-1', 'SN-2']],
        ]])->assertSessionHasNoErrors();

        $doc = InventoryDocument::where('tipe', 'SALDO_AWAL')->firstOrFail();
        $this->get('/persediaan/saldo-awal')->assertRedirect("/persediaan/saldo-awal/{$doc->id}/edit");

        $this->assertSame(10.0, $this->stock->onHand($a->id, $this->utm->id));
        $this->assertSame(4.0, $this->stock->onHand($a->id, $this->gd->id));
        $this->assertEquals(1500, (float) $a->fresh()->harga_pokok, 'HPP awal diambil dari saldo awal');
        $this->assertSame(2, ItemSerial::where('item_id', $sn->id)->where('status', 'available')->count());

        // 14 x 1.500 + 2 x 50.000 = 121.000
        $j = $this->journalOf($doc);
        $this->assertSame('SALDO_AWAL_ITEM', $j->jenis);
        $this->assertEquals(121000, $this->saldo('1-1301'));
        $this->assertEquals(-121000, $this->saldo('3-9999'));

        // hanya satu dokumen saldo awal
        $this->post('/persediaan/saldo-awal', ['tanggal' => '2026-01-01', 'lines' => [['item_id' => $a->id, 'warehouse_id' => $this->utm->id, 'qty' => 1]]])
            ->assertSessionHasErrors('tipe');

        $this->delete("/persediaan/saldo-awal/{$doc->id}")->assertSessionHasNoErrors();
        $this->assertNull($this->journalOf($doc));
        $this->assertSame(0.0, $this->stock->onHand($a->id, $this->utm->id));
    }

    public function test_item_masuk_keluar_post_journal_to_chosen_or_default_account(): void
    {
        $a = $this->item('MK-A');

        $page = $this->get('/persediaan/item-masuk/baru')->assertOk()->viewData('page');
        $this->assertArrayHasKey('1-1101', $page['props']['accounts'], 'Pilihan akun diambil dari Daftar Perkiraan');
        $this->assertSame('5-2201', $page['props']['defaultAccount']);

        $this->post('/persediaan/item-masuk', ['tanggal' => '2026-12-01', 'warehouse_id' => $this->utm->id, 'akun_kode' => '1-1000',
            'lines' => [['item_id' => $a->id, 'qty' => 1]]])->assertSessionHasErrors('akun_kode');

        $this->post('/persediaan/item-masuk', ['tanggal' => '2026-12-01', 'warehouse_id' => $this->utm->id, 'akun_kode' => '3-1101',
            'lines' => [['item_id' => $a->id, 'qty' => 8, 'harga' => 1000]]])->assertSessionHasNoErrors();
        $this->assertEquals(8000, $this->saldo('1-1301'));
        $this->assertEquals(-8000, $this->saldo('3-1101'));

        // item keluar tanpa akun -> akun default "Item Keluar" dari Setting Perkiraan
        $this->post('/persediaan/item-keluar', ['tanggal' => '2026-12-02', 'warehouse_id' => $this->utm->id,
            'lines' => [['item_id' => $a->id, 'qty' => 3]]])->assertSessionHasNoErrors();
        $this->assertEquals(5000, $this->saldo('1-1301'));
        $this->assertEquals(3000, $this->saldo('5-2202'));

        $keluar = InventoryDocument::where('tipe', 'KELUAR')->firstOrFail();
        $this->delete("/persediaan/item-keluar/{$keluar->id}")->assertSessionHasNoErrors();
        $this->assertEquals(0, $this->saldo('5-2202'));
        $this->assertSame(8.0, $this->stock->onHand($a->id, $this->utm->id));
    }

    public function test_opname_adjusts_stock_and_posts_difference_journal(): void
    {
        $a = $this->item('OP-A', ['harga_pokok' => 2000]);
        $b = $this->item('OP-B', ['harga_pokok' => 500]);
        $this->stock->in($a->id, $this->utm->id, 10, ['no_transaksi' => 'BL-1', 'tipe' => 'BELI', 'tanggal' => '2026-12-01 08:00']);
        $this->stock->in($b->id, $this->utm->id, 4, ['no_transaksi' => 'BL-1', 'tipe' => 'BELI', 'tanggal' => '2026-12-01 08:00']);

        $this->get('/persediaan/opname')->assertOk()->assertInertia(fn ($p) => $p->component('Persediaan/Daftar')->where('tipe', 'OPNAME'));
        $this->get('/persediaan/opname/baru')->assertOk()->assertInertia(fn ($p) => $p->component('Persediaan/OpnameForm'));

        $lookup = $this->getJson("/persediaan/lookup/stok-gudang?gudang={$this->utm->id}&q=OP-")->assertOk()->json();
        $this->assertEquals([10, 4], array_column($lookup, 'stok'));

        $this->post('/persediaan/opname', ['tanggal' => '2026-12-10T17:00', 'warehouse_id' => $this->utm->id, 'lines' => [
            ['item_id' => $a->id, 'fisik' => 7],   // kurang 3 x 2.000
            ['item_id' => $b->id, 'fisik' => 6],   // lebih 2 x 500
        ]])->assertSessionHasNoErrors();

        $doc = InventoryDocument::where('tipe', 'OPNAME')->with('lines')->firstOrFail();
        $this->assertEquals([10, 4], $doc->lines->pluck('buku')->map(fn ($v) => (float) $v)->all());
        $this->assertEquals([-3, 2], $doc->lines->pluck('selisih')->map(fn ($v) => (float) $v)->all());
        $this->assertSame(7.0, $this->stock->onHand($a->id, $this->utm->id));
        $this->assertSame(6.0, $this->stock->onHand($b->id, $this->utm->id));

        $this->assertEquals(6000, $this->saldo('8-1200'));
        $this->assertEquals(-1000, $this->saldo('7-1300'));
        $this->assertEquals(-5000, $this->saldo('1-1301'));

        // fisik wajib diisi
        $this->post('/persediaan/opname', ['tanggal' => '2026-12-11', 'warehouse_id' => $this->utm->id, 'lines' => [['item_id' => $a->id]]])
            ->assertSessionHasErrors('lines.0.fisik');
    }

    public function test_transfer_form_moves_stock_between_warehouses_without_journal(): void
    {
        $a = $this->item('TF-A');
        $this->stock->in($a->id, $this->utm->id, 10, ['no_transaksi' => 'BL-1', 'tipe' => 'BELI', 'tanggal' => '2026-12-01']);

        $this->get('/persediaan/transfer/baru')->assertOk()->assertInertia(fn ($p) => $p->component('Persediaan/ItemForm')->where('tipe', 'TRANSFER'));

        $this->post('/persediaan/transfer', ['tanggal' => '2026-12-05', 'warehouse_id' => $this->utm->id, 'warehouse_to_id' => $this->utm->id,
            'lines' => [['item_id' => $a->id, 'qty' => 1]]])->assertSessionHasErrors('warehouse_to_id');
        $this->post('/persediaan/transfer', ['tanggal' => '2026-12-05', 'warehouse_id' => $this->utm->id, 'warehouse_to_id' => $this->gd->id,
            'lines' => [['item_id' => $a->id, 'qty' => 15]]])->assertSessionHasErrors('lines');

        $this->post('/persediaan/transfer', ['tanggal' => '2026-12-05', 'warehouse_id' => $this->utm->id, 'warehouse_to_id' => $this->gd->id,
            'lines' => [['item_id' => $a->id, 'qty' => 6]]])->assertSessionHasNoErrors();
        $doc = InventoryDocument::where('tipe', 'TRANSFER')->firstOrFail();
        $this->assertSame(4.0, $this->stock->onHand($a->id, $this->utm->id));
        $this->assertSame(6.0, $this->stock->onHand($a->id, $this->gd->id));
        $this->assertNull($this->journalOf($doc));

        $this->get("/persediaan/transfer/{$doc->id}/edit")->assertOk()->assertInertia(fn ($p) => $p->where('document.warehouse_to_id', $this->gd->id));
        $this->put("/persediaan/transfer/{$doc->id}", ['tanggal' => '2026-12-05', 'warehouse_id' => $this->utm->id, 'warehouse_to_id' => $this->gd->id,
            'lines' => [['item_id' => $a->id, 'qty' => 2]]])->assertSessionHasNoErrors();
        $this->assertSame(8.0, $this->stock->onHand($a->id, $this->utm->id));
        $this->assertSame(2.0, $this->stock->onHand($a->id, $this->gd->id));
    }

    public function test_minimum_stock_monitoring_export_and_po_plan(): void
    {
        $supplier = Supplier::forceCreate(['kode' => 'SUP-MIN', 'nama' => 'Supplier Min']);
        $low = $this->item('MIN-A', ['stok_minimum' => 5, 'stok_maksimum' => 20, 'supplier_id' => $supplier->id]);
        $ok = $this->item('MIN-B', ['stok_minimum' => 2]);
        $this->stock->in($low->id, $this->utm->id, 3, ['no_transaksi' => 'BL-1', 'tipe' => 'BELI', 'tanggal' => '2026-12-01']);
        $this->stock->in($ok->id, $this->utm->id, 9, ['no_transaksi' => 'BL-1', 'tipe' => 'BELI', 'tanggal' => '2026-12-01']);

        $page = $this->get("/persediaan/stok-minimum?gudang={$this->utm->id}")->assertOk()->viewData('page');
        $this->assertSame('Persediaan/StokMinimum', $page['component']);
        $this->assertSame(['MIN-A'], array_column($page['props']['rows'], 'kode'));
        $this->assertEquals(17, $page['props']['rows'][0]['saran_pesan']);

        $csv = $this->get("/persediaan/stok-minimum/csv?gudang={$this->utm->id}")->assertOk()->streamedContent();
        $this->assertStringContainsString('MIN-A;"Item MIN-A";UTM', $csv);

        $po = $this->get("/pembelian/po/baru?supplier_id={$supplier->id}&warehouse_id={$this->utm->id}&items[0][item_id]={$low->id}&items[0][qty]=17")
            ->assertOk()->viewData('page');
        $this->assertSame($low->id, $po['props']['prefill']['items'][0]['item_id']);
        $this->assertEquals(17, $po['props']['prefill']['items'][0]['qty']);

        $kasir = User::query()->where('username', 'kasir')->firstOrFail();
        $this->actingAs($kasir)->get('/persediaan/stok-minimum')->assertForbidden();
        $this->actingAs($kasir)->get('/persediaan/opname')->assertForbidden();
        $this->actingAs($kasir)->get('/persediaan/mutasi')->assertForbidden();
    }

    public function test_mutation_summary_page_and_csv(): void
    {
        $a = $this->item('MT-A', ['harga_pokok' => 100]);
        $this->stock->in($a->id, $this->utm->id, 10, ['no_transaksi' => 'BL-1', 'tipe' => 'BELI', 'tanggal' => '2026-11-15']);
        $this->stock->out($a->id, $this->utm->id, 4, ['no_transaksi' => 'JL-1', 'tipe' => 'JUAL', 'tanggal' => '2026-12-03']);
        $this->stock->in($a->id, $this->utm->id, 2, ['no_transaksi' => 'MS-1', 'tipe' => 'MASUK', 'tanggal' => '2026-12-04']);
        $this->item('MT-Z'); // tanpa mutasi -> disembunyikan

        $page = $this->get('/persediaan/mutasi?dari=2026-12-01&sampai=2026-12-31&aktif=1')->assertOk()->viewData('page');
        $this->assertSame(['MT-A'], array_column($page['props']['rows'], 'kode'));
        $row = $page['props']['rows'][0];
        $this->assertEquals([10, 2, 4, 8], [$row['stok_awal'], $row['masuk'], $row['keluar'], $row['stok_akhir']]);
        $this->assertEquals(800, $page['props']['totals']['nilai_akhir']);

        $csv = $this->get('/persediaan/mutasi/csv?dari=2026-12-01&sampai=2026-12-31&aktif=1')->assertOk()->streamedContent();
        $this->assertStringContainsString('MT-A', $csv);
        $this->assertStringNotContainsString('MT-Z', $csv);
    }
}
