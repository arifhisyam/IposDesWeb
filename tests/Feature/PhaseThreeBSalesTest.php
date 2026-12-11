<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Item;
use App\Models\ItemAssembly;
use App\Models\ItemSerial;
use App\Models\PointSetting;
use App\Models\ReceivablePayment;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\SalesService;
use Database\Seeders\MasterPendukungSeeder;
use Database\Seeders\MasterRelasiSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PhaseThreeBSalesTest extends TestCase
{
    use RefreshDatabase;

    private SalesService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([
            RbacSeeder::class,
            MasterPendukungSeeder::class,
            MasterRelasiSeeder::class,
        ]);
        $this->svc = app(SalesService::class);
    }

    public function test_rbac_allows_kasir_on_pos_but_blocks_so_and_backoffice_sales(): void
    {
        $kasir = User::query()->where('username', 'kasir')->firstOrFail();

        $this->actingAs($kasir)->get('/penjualan/kasir')->assertOk();
        $this->actingAs($kasir)->get('/penjualan/kasir/terminal')->assertOk();
        $this->actingAs($kasir)->get('/penjualan/so/baru')->assertForbidden();
        $this->actingAs($kasir)->get('/penjualan/jual/baru')->assertForbidden();
    }

    public function test_so_backoffice_sale_kasir_pos_return_points_and_bg_piutang(): void
    {
        $admin = User::query()->where('username', 'admin')->firstOrFail();
        $pcs = Unit::query()->where('kode', 'PCS')->firstOrFail();
        $utm = Warehouse::query()->where('kode', 'UTM')->firstOrFail();
        $cust = Customer::query()->firstOrFail();

        PointSetting::query()->updateOrCreate([], [
            'mode' => 'total_transaksi',
            'nominal_per_point' => 10000,
            'non_member_kode' => 'NONMEMBER',
            'non_member_dapat_point' => true,
        ]);

        $item = Item::query()->create([
            'kode' => 'SL-001',
            'nama' => 'Mouse Wireless',
            'tipe' => 'barang',
            'base_unit_id' => $pcs->id,
            'warehouse_id' => $utm->id,
            'stok_awal' => 20,
            'harga_pokok' => 50000,
            'harga_jual_default' => 100000,
            'price_mode' => 'single',
        ]);

        $serialItem = Item::query()->create([
            'kode' => 'SL-SN1',
            'nama' => 'SSD 1TB',
            'tipe' => 'barang',
            'base_unit_id' => $pcs->id,
            'warehouse_id' => $utm->id,
            'stok_awal' => 5,
            'is_serial' => true,
            'harga_pokok' => 800000,
            'harga_jual_default' => 1000000,
            'price_mode' => 'single',
        ]);
        ItemSerial::query()->create(['item_id' => $serialItem->id, 'warehouse_id' => $utm->id, 'serial_number' => 'SSD-001', 'status' => 'available']);

        $compItem = Item::query()->create([
            'kode' => 'SL-CMP',
            'nama' => 'Kabel SATA',
            'tipe' => 'barang',
            'base_unit_id' => $pcs->id,
            'warehouse_id' => $utm->id,
            'stok_awal' => 10,
            'harga_pokok' => 5000,
            'harga_jual_default' => 10000,
            'price_mode' => 'single',
        ]);
        $rakitan = Item::query()->create([
            'kode' => 'SL-ASM',
            'nama' => 'Paket Upgrade',
            'tipe' => 'rakitan',
            'base_unit_id' => $pcs->id,
            'warehouse_id' => $utm->id,
            'harga_pokok' => 10000,
            'harga_jual_default' => 25000,
            'price_mode' => 'single',
        ]);
        ItemAssembly::query()->create(['parent_item_id' => $rakitan->id, 'component_item_id' => $compItem->id, 'unit_id' => $pcs->id, 'qty' => 2]);

        // 1. Sales Order -> Sebagian -> Selesai
        $so = $this->svc->saveSO([
            'tanggal' => '2026-12-11',
            'customer_id' => $cust->id,
            'warehouse_id' => $utm->id,
            'lines' => [['item_id' => $item->id, 'unit_id' => $pcs->id, 'qty' => 5, 'harga' => 100000]],
        ], $admin->id);
        $this->assertEquals('Open', $so->status);

        $soLineId = $so->items->first()->id;
        $saleCredit = $this->svc->createSale([
            'tanggal' => '2026-12-11',
            'channel' => 'BACKOFFICE',
            'customer_id' => $cust->id,
            'warehouse_id' => $utm->id,
            'sales_order_id' => $so->id,
            'cara_bayar' => 'KREDIT',
            'tempo_hari' => 14,
            'pajak_persen' => 11,
            'no_faktur_pajak' => '010.000-26.00000001',
            'lines' => [['item_id' => $item->id, 'unit_id' => $pcs->id, 'qty' => 3, 'harga' => 100000, 'ref_id' => $soLineId]],
        ], $admin->id);

        $this->assertEquals('Sebagian', $so->fresh()->status);
        $this->assertEquals('Piutang', $saleCredit->status_bayar);
        $this->assertEquals(333000.0, (float) $saleCredit->sisa_piutang);
        $this->assertEquals(30.0, (float) $saleCredit->point_earned);
        $this->assertEquals(17.0, $this->svc->onHand($item->id, $utm->id));

        // 2. Retur Penjualan reduces piutang & restores stock
        $ret = $this->svc->createReturn([
            'tanggal' => '2026-12-11',
            'customer_id' => $cust->id,
            'warehouse_id' => $utm->id,
            'sale_id' => $saleCredit->id,
            'lines' => [['item_id' => $item->id, 'unit_id' => $pcs->id, 'qty' => 1, 'harga' => 100000, 'ref_id' => $saleCredit->items->first()->id]],
        ], $admin->id);

        $this->assertEquals('RETUR_JUAL', StockMovement::where('no_transaksi', $ret->no_transaksi)->value('tipe'));
        $this->assertEquals(18.0, $this->svc->onHand($item->id, $utm->id));
        $this->assertEquals(233000.0, (float) $saleCredit->fresh()->sisa_piutang);

        // 3. BG/Cek Piutang: Pending until Cair
        $bg = $this->svc->makePayment([
            'tanggal' => '2026-12-11',
            'customer_id' => $cust->id,
            'cara_bayar' => 'BG_CEK',
            'no_bg' => 'BG-PIU-01',
            'allocations' => [['sale_id' => $saleCredit->id, 'jumlah' => 233000]],
        ], $admin->id);
        $this->assertEquals('Pending', $bg->status);
        $this->assertEquals(233000.0, (float) $saleCredit->fresh()->sisa_piutang);

        $this->svc->setBgStatus($bg, 'Cair', '2026-12-12');
        $this->assertEquals(0.0, (float) $saleCredit->fresh()->sisa_piutang);
        $this->assertEquals('Lunas', $saleCredit->fresh()->status_bayar);

        // 4. Kasir POS with Serial & Rakitan
        $posRes = $this->actingAs($admin)->post('/penjualan/kasir', [
            'tanggal' => '2026-12-11',
            'customer_id' => $cust->id,
            'warehouse_id' => $utm->id,
            'cara_bayar' => 'TUNAI',
            'bayar' => 1100000,
            'lines' => [
                ['item_id' => $serialItem->id, 'unit_id' => $pcs->id, 'qty' => 1, 'harga' => 1000000, 'serials' => ['SSD-001']],
                ['item_id' => $rakitan->id, 'unit_id' => $pcs->id, 'qty' => 2, 'harga' => 25000],
            ],
        ]);
        $posRes->assertRedirect();
        $this->assertEquals('sold', ItemSerial::where('serial_number', 'SSD-001')->value('status'));
        $this->assertEquals(6.0, $this->svc->onHand($compItem->id, $utm->id)); // 10 - (2*2)

        // 5. Extra pages: History Harga, Point, Faktur Pajak CSV
        $this->actingAs($admin)->get('/penjualan/history-harga?proses=1')->assertOk();
        $this->actingAs($admin)->get('/penjualan/point')->assertOk();
        $this->actingAs($admin)->get('/penjualan/faktur-pajak')->assertOk();
        $this->actingAs($admin)->get('/penjualan/faktur-pajak/csv')->assertOk();
    }

    public function test_kasir_cannot_underpay_cash(): void
    {
        $pcs = Unit::query()->where('kode', 'PCS')->firstOrFail();
        $utm = Warehouse::query()->where('kode', 'UTM')->firstOrFail();
        $cust = Customer::query()->firstOrFail();

        $item = Item::query()->create([
            'kode' => 'SL-UNDER',
            'nama' => 'Barang Uji',
            'tipe' => 'barang',
            'base_unit_id' => $pcs->id,
            'warehouse_id' => $utm->id,
            'stok_awal' => 5,
            'harga_jual_default' => 50000,
            'price_mode' => 'single',
        ]);

        $this->expectException(ValidationException::class);
        $this->svc->createSale([
            'tanggal' => '2026-12-11',
            'channel' => 'KASIR',
            'customer_id' => $cust->id,
            'warehouse_id' => $utm->id,
            'cara_bayar' => 'TUNAI',
            'bayar' => 10000,
            'lines' => [['item_id' => $item->id, 'unit_id' => $pcs->id, 'qty' => 1, 'harga' => 50000]],
        ]);
    }
}
