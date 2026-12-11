<?php

namespace Tests\Feature;

use App\Models\InventoryDocument;
use App\Models\Item;
use App\Models\ItemSerial;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\InventoryService;
use App\Services\SalesService;
use Database\Seeders\MasterPendukungSeeder;
use Database\Seeders\MasterRelasiSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PhaseFourInventoryServiceTest extends TestCase
{
    use RefreshDatabase;

    private InventoryService $svc;
    private SalesService $sales;
    private User $admin;
    private Warehouse $utm;
    private Warehouse $gd;
    private Unit $pcs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RbacSeeder::class, MasterPendukungSeeder::class, MasterRelasiSeeder::class]);

        $this->svc = app(InventoryService::class);
        $this->sales = app(SalesService::class);
        $this->admin = User::query()->where('username', 'admin')->firstOrFail();
        $this->utm = Warehouse::query()->where('kode', 'UTM')->firstOrFail();
        $this->gd = Warehouse::query()->where('kode', 'GD')->firstOrFail();
        $this->pcs = Unit::query()->where('kode', 'PCS')->firstOrFail();
    }

    private function makeItem(string $kode, bool $serial = false): Item
    {
        return Item::query()->create([
            'kode' => $kode,
            'nama' => "Item {$kode}",
            'tipe' => 'barang',
            'base_unit_id' => $this->pcs->id,
            'warehouse_id' => $this->utm->id,
            'stok_awal' => 0,
            'is_serial' => $serial,
            'harga_pokok' => 1000,
            'price_mode' => 'single',
        ]);
    }

    private function doc(string $tipe, array $lines, array $extra = [], ?InventoryDocument $existing = null): InventoryDocument
    {
        return $this->svc->save($tipe, array_merge([
            'tanggal' => now()->toDateString(),
            'warehouse_id' => $this->utm->id,
            'lines' => $lines,
        ], $extra), $this->admin, $existing);
    }

    private function assertInvalid(callable $fn, string $field = 'lines'): void
    {
        try {
            $fn();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());

            return;
        }
        $this->fail('Seharusnya melempar ValidationException pada field: ' . $field);
    }

    public function test_saldo_awal_is_singleton_posts_per_warehouse_and_sets_cost(): void
    {
        $item = $this->makeItem('SA-1');

        $doc = $this->svc->save('SALDO_AWAL', [
            'tanggal' => now()->startOfMonth()->toDateString(),
            'akun_kode' => '5-2200',
            'lines' => [
                ['item_id' => $item->id, 'warehouse_id' => $this->utm->id, 'unit_id' => $this->pcs->id, 'qty' => 10, 'harga' => 1500],
                ['item_id' => $item->id, 'warehouse_id' => $this->gd->id, 'unit_id' => $this->pcs->id, 'qty' => 4, 'harga' => 1500],
            ],
        ], $this->admin);

        $this->assertMatchesRegularExpression('/^\d{4}\/SA\/[A-Z]+\/\d{4}$/', $doc->no_transaksi);
        $this->assertEquals(10.0, $this->sales->onHand($item->id, $this->utm->id));
        $this->assertEquals(4.0, $this->sales->onHand($item->id, $this->gd->id));
        $this->assertEquals(1500.0, (float) $item->fresh()->harga_pokok);

        $this->assertInvalid(fn () => $this->svc->save('SALDO_AWAL', [
            'lines' => [['item_id' => $item->id, 'warehouse_id' => $this->utm->id, 'qty' => 1]],
        ], $this->admin), 'tipe');
    }

    public function test_masuk_and_keluar_validate_stock_and_edit_keeps_number(): void
    {
        $item = $this->makeItem('MK-1');

        $masuk = $this->doc('MASUK', [['item_id' => $item->id, 'unit_id' => $this->pcs->id, 'qty' => 5]]);
        $this->assertEquals(5.0, $this->sales->onHand($item->id, $this->utm->id));

        $keluar = $this->doc('KELUAR', [['item_id' => $item->id, 'unit_id' => $this->pcs->id, 'qty' => 3]]);
        $this->assertEquals(2.0, $this->sales->onHand($item->id, $this->utm->id));

        $this->assertInvalid(fn () => $this->doc('KELUAR', [['item_id' => $item->id, 'unit_id' => $this->pcs->id, 'qty' => 5]]));
        $this->assertEquals(2.0, $this->sales->onHand($item->id, $this->utm->id));

        $no = $keluar->no_transaksi;
        $edited = $this->doc('KELUAR', [['item_id' => $item->id, 'unit_id' => $this->pcs->id, 'qty' => 1]], [], $keluar);
        $this->assertSame($no, $edited->no_transaksi);
        $this->assertEquals(4.0, $this->sales->onHand($item->id, $this->utm->id));
        $this->assertSame(1, StockMovement::query()->where('document_id', $keluar->id)->count());

        // menghapus MASUK (5) saat stok tinggal 4 akan membuat stok negatif -> ditolak
        $this->assertInvalid(fn () => $this->svc->delete($masuk));
        $this->assertEquals(4.0, $this->sales->onHand($item->id, $this->utm->id));
        $this->assertNotNull(InventoryDocument::query()->find($masuk->id));
    }

    public function test_serial_item_flow_for_masuk_keluar_and_delete(): void
    {
        $item = $this->makeItem('SN-1', true);

        $this->doc('MASUK', [['item_id' => $item->id, 'unit_id' => $this->pcs->id, 'qty' => 2, 'serials' => ['A1', 'A2']]]);
        $this->assertSame(2, ItemSerial::query()->where('item_id', $item->id)->where('status', 'available')->count());

        // jumlah serial harus sama dengan qty
        $this->assertInvalid(fn () => $this->doc('MASUK', [['item_id' => $item->id, 'unit_id' => $this->pcs->id, 'qty' => 2, 'serials' => ['B1']]]));

        $keluar = $this->doc('KELUAR', [['item_id' => $item->id, 'unit_id' => $this->pcs->id, 'qty' => 1, 'serials' => ['A1']]]);
        $this->assertSame(InventoryService::SERIAL_OUT_STATUS, ItemSerial::query()->where('serial_number', 'A1')->value('status'));

        $this->assertInvalid(fn () => $this->doc('KELUAR', [['item_id' => $item->id, 'unit_id' => $this->pcs->id, 'qty' => 1, 'serials' => ['A1']]]));

        $this->svc->delete($keluar);
        $this->assertSame('available', ItemSerial::query()->where('serial_number', 'A1')->value('status'));
        $this->assertEquals(2.0, $this->sales->onHand($item->id, $this->utm->id));
    }

    public function test_opname_computes_difference_and_posts_adjustment(): void
    {
        $item = $this->makeItem('OP-1');
        $this->doc('MASUK', [['item_id' => $item->id, 'unit_id' => $this->pcs->id, 'qty' => 10]]);

        $minus = $this->doc('OPNAME', [['item_id' => $item->id, 'fisik' => 7]], ['akun_kode' => '5-2200']);
        $line = $minus->lines->first();
        $this->assertEquals(10.0, (float) $line->buku);
        $this->assertEquals(7.0, (float) $line->fisik);
        $this->assertEquals(-3.0, (float) $line->selisih);
        $this->assertEquals(7.0, $this->sales->onHand($item->id, $this->utm->id));

        $plus = $this->doc('OPNAME', [['item_id' => $item->id, 'fisik' => 12]]);
        $this->assertEquals(5.0, (float) $plus->lines->first()->selisih);
        $this->assertEquals(12.0, $this->sales->onHand($item->id, $this->utm->id));

        // selisih 0 -> tidak ada mutasi
        $same = $this->doc('OPNAME', [['item_id' => $item->id, 'fisik' => 12]]);
        $this->assertSame(0, StockMovement::query()->where('document_id', $same->id)->count());
    }

    public function test_transfer_moves_stock_and_serials_between_warehouses(): void
    {
        $item = $this->makeItem('TF-1');
        $sn = $this->makeItem('TF-SN', true);

        $this->doc('MASUK', [
            ['item_id' => $item->id, 'unit_id' => $this->pcs->id, 'qty' => 6],
            ['item_id' => $sn->id, 'unit_id' => $this->pcs->id, 'qty' => 2, 'serials' => ['T1', 'T2']],
        ]);

        $tf = $this->doc('TRANSFER', [
            ['item_id' => $item->id, 'unit_id' => $this->pcs->id, 'qty' => 4],
            ['item_id' => $sn->id, 'unit_id' => $this->pcs->id, 'qty' => 1, 'serials' => ['T1']],
        ], ['warehouse_to_id' => $this->gd->id]);

        $this->assertEquals(2.0, $this->sales->onHand($item->id, $this->utm->id));
        $this->assertEquals(4.0, $this->sales->onHand($item->id, $this->gd->id));
        $this->assertSame($this->gd->id, (int) ItemSerial::query()->where('serial_number', 'T1')->value('warehouse_id'));
        $this->assertSame($this->utm->id, (int) ItemSerial::query()->where('serial_number', 'T2')->value('warehouse_id'));

        $this->assertInvalid(fn () => $this->doc('TRANSFER', [['item_id' => $item->id, 'unit_id' => $this->pcs->id, 'qty' => 1]], ['warehouse_to_id' => $this->utm->id]), 'warehouse_to_id');
        $this->assertInvalid(fn () => $this->doc('TRANSFER', [['item_id' => $item->id, 'unit_id' => $this->pcs->id, 'qty' => 99]], ['warehouse_to_id' => $this->gd->id]));

        $this->svc->delete($tf);
        $this->assertEquals(6.0, $this->sales->onHand($item->id, $this->utm->id));
        $this->assertEquals(0.0, $this->sales->onHand($item->id, $this->gd->id));
        $this->assertSame($this->utm->id, (int) ItemSerial::query()->where('serial_number', 'T1')->value('warehouse_id'));
    }
}