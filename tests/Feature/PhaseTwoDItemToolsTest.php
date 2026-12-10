<?php

namespace Tests\Feature;

use App\Models\BarcodeTemplate;
use App\Models\Item;
use App\Models\PeriodDiscount;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\MasterPendukungSeeder;
use Database\Seeders\MasterRelasiSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PhaseTwoDItemToolsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([
            RbacSeeder::class,
            MasterPendukungSeeder::class,
            MasterRelasiSeeder::class,
        ]);
    }

    public function test_rbac_blocks_kasir_from_item_tools(): void
    {
        $kasir = User::query()->where('username', 'kasir')->firstOrFail();

        $this->actingAs($kasir)->get('/master/kartu-stok')->assertForbidden();
        $this->actingAs($kasir)->get('/master/barcode')->assertForbidden();
        $this->actingAs($kasir)->get('/master/datasheet')->assertForbidden();
        $this->actingAs($kasir)->get('/master/diskon')->assertForbidden();
    }

    public function test_kartu_stok_calculates_running_balance_for_selected_period(): void
    {
        $admin = User::query()->where('username', 'admin')->firstOrFail();
        $pcs = Unit::query()->where('kode', 'PCS')->firstOrFail();
        $utm = Warehouse::query()->where('kode', 'UTM')->firstOrFail();

        $item = Item::query()->create([
            'kode' => 'KS-001',
            'nama' => 'Kopi Bubuk',
            'tipe' => 'barang',
            'base_unit_id' => $pcs->id,
            'warehouse_id' => $utm->id,
            'stok_awal' => 10,
            'price_mode' => 'single',
        ]);

        StockMovement::query()->create([
            'item_id' => $item->id,
            'warehouse_id' => $utm->id,
            'no_transaksi' => 'BL-001',
            'kantor' => 'UTM',
            'tanggal' => now()->startOfMonth()->addDay(),
            'tipe' => 'BELI',
            'keterangan' => 'Pembelian supplier',
            'qty_masuk' => 15,
            'qty_keluar' => 0,
            'relasi_nama' => 'PT Kopi',
        ]);

        StockMovement::query()->create([
            'item_id' => $item->id,
            'warehouse_id' => $utm->id,
            'no_transaksi' => 'JL-001',
            'kantor' => 'UTM',
            'tanggal' => now()->startOfMonth()->addDays(2),
            'tipe' => 'JUAL',
            'keterangan' => 'Penjualan kasir',
            'qty_masuk' => 0,
            'qty_keluar' => 4,
            'relasi_nama' => 'UMUM',
        ]);

        $this->actingAs($admin)
            ->get("/master/kartu-stok?kode=KS-001&month=".now()->month.'&year='.now()->year)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Master/Tools/KartuStok')
                ->where('summary.saldo_awal', 10)
                ->where('summary.total_masuk', 15)
                ->where('summary.total_keluar', 4)
                ->where('summary.saldo_akhir', 21)
                ->has('movements', 2)
            );
    }

    public function test_barcode_templates_datasheet_bulk_update_and_period_discounts(): void
    {
        $admin = User::query()->where('username', 'admin')->firstOrFail();
        $pcs = Unit::query()->where('kode', 'PCS')->firstOrFail();

        $item = Item::query()->create([
            'kode' => 'DS-001',
            'nama' => 'Gula Pasir 1kg',
            'tipe' => 'barang',
            'base_unit_id' => $pcs->id,
            'harga_pokok' => 10000,
            'harga_jual_default' => 12000,
            'margin_persen' => 20,
            'price_mode' => 'single',
        ]);

        // Barcode page & template CRUD
        $this->actingAs($admin)->get('/master/barcode')->assertOk();
        $this->actingAs($admin)->post('/master/barcode/templates', [
            'nama' => 'CUSTOM_40x20',
            'width_mm' => 40,
            'height_mm' => 20,
            'columns' => 2,
        ])->assertRedirect();
        $tpl = BarcodeTemplate::query()->where('nama', 'CUSTOM_40x20')->firstOrFail();
        $this->actingAs($admin)->delete("/master/barcode/templates/{$tpl->id}")->assertRedirect();

        // Datasheet bulk update & export
        $this->actingAs($admin)->put('/master/datasheet', [
            'rows' => [
                [
                    'id' => $item->id,
                    'harga_pokok' => 10000,
                    'harga_jual_default' => 15000,
                ],
            ],
        ])->assertRedirect();

        $item->refresh();
        $this->assertEquals(15000, (float) $item->harga_jual_default);
        $this->assertEquals(50, (float) $item->margin_persen);

        $this->actingAs($admin)->get('/master/datasheet/export')->assertOk();

        // Diskon Periode CRUD
        $this->actingAs($admin)->post('/master/diskon', [
            'kode' => 'PROMO-1212',
            'nama' => 'Promo Akhir Tahun',
            'tipe_periode' => 'tanggal',
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-31',
            'pot_1' => 10,
            'pot_2' => 5,
            'prioritas' => 1,
            'is_active' => true,
            'applies_to_all' => false,
            'item_ids' => [$item->id],
        ])->assertRedirect();

        $discount = PeriodDiscount::query()->where('kode', 'PROMO-1212')->firstOrFail();
        $this->assertCount(1, $discount->items);

        $this->actingAs($admin)->put("/master/diskon/{$discount->id}", [
            'kode' => 'PROMO-1212',
            'nama' => 'Promo Diubah',
            'tipe_periode' => 'selamanya',
            'pot_1' => 15,
            'prioritas' => 2,
            'is_active' => true,
            'applies_to_all' => true,
        ])->assertRedirect();

        $this->assertDatabaseHas('period_discounts', ['kode' => 'PROMO-1212', 'tipe_periode' => 'selamanya']);

        $this->actingAs($admin)->delete("/master/diskon/{$discount->id}")->assertRedirect();
        $this->assertDatabaseMissing('period_discounts', ['kode' => 'PROMO-1212']);
    }
}
