<?php

namespace Tests\Feature;

use App\Models\CustomerGroup;
use App\Models\Item;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ItemPricingService;
use Database\Seeders\MasterPendukungSeeder;
use Database\Seeders\MasterRelasiSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PhaseTwoCMasterItemTest extends TestCase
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

    public function test_rbac_restricts_kasir_from_creating_or_deleting_items(): void
    {
        $kasir = User::query()->where('username', 'kasir')->firstOrFail();

        $this->actingAs($kasir)->get('/master/item')->assertOk();
        $this->actingAs($kasir)->get('/master/item/baru')->assertForbidden();
        $this->actingAs($kasir)->post('/master/item', [
            'nama' => 'Item Uji',
            'tipe' => 'barang',
            'price_mode' => 'single',
        ])->assertForbidden();
    }

    public function test_admin_can_create_barang_with_image_multi_unit_multi_price_tiered_discount_and_serials(): void
    {
        Storage::fake('public');

        $admin = User::query()->where('username', 'admin')->firstOrFail();
        $pcs = Unit::query()->where('kode', 'PCS')->firstOrFail();
        $dus = Unit::query()->where('kode', 'DUS')->firstOrFail();
        $utm = Warehouse::query()->where('kode', 'UTM')->firstOrFail();
        $gold = CustomerGroup::query()->firstOrFail();

        $res = $this->actingAs($admin)->post('/master/item', [
            'kode' => 'ITM-TEST-01',
            'barcode' => '899000111222',
            'nama' => 'Beras Premium 5kg',
            'tipe' => 'barang',
            'warehouse_id' => $utm->id,
            'base_unit_id' => $pcs->id,
            'is_active' => true,
            'is_serial' => true,
            'harga_pokok' => 50000,
            'price_mode' => 'unit',
            'harga_jual_default' => 65000,
            'tiered_discount' => '10+5+2',
            'image' => UploadedFile::fake()->image('beras.png', 70, 70),
            'unit_conversions' => [
                [
                    'unit_id' => $dus->id,
                    'konversi' => 12,
                    'barcode' => '899000111299',
                    'harga_pokok' => 580000,
                ],
            ],
            'prices' => [
                [
                    'mode' => 'unit',
                    'unit_id' => $pcs->id,
                    'harga_jual' => 65000,
                ],
                [
                    'mode' => 'unit',
                    'unit_id' => $dus->id,
                    'harga_jual' => 750000,
                ],
            ],
            'discounts' => [
                [
                    'customer_group_id' => $gold->id,
                    'pot_1' => 10,
                    'pot_2' => 5,
                    'pot_3' => 2,
                    'pot_4' => 0,
                ],
            ],
            'serials' => [
                ['serial_number' => 'SN-001', 'warehouse_id' => $utm->id, 'status' => 'available'],
                ['serial_number' => 'SN-002', 'warehouse_id' => $utm->id, 'status' => 'available'],
            ],
        ]);

        $item = Item::query()->where('kode', 'ITM-TEST-01')->firstOrFail();
        $res->assertRedirect("/master/item/{$item->id}/edit");

        $this->assertNotNull($item->image_path);
        Storage::disk('public')->assertExists($item->image_path);
        $this->assertCount(1, $item->unitConversions);
        $this->assertCount(2, $item->prices);
        $this->assertCount(1, $item->discounts);
        $this->assertCount(2, $item->serials);

        // Verify ItemPricingService calculations
        $pricing = app(ItemPricingService::class);
        $this->assertSame(24.0, $pricing->convertToBaseQty($item, $dus->id, 2));

        // 750000 * 0.9 * 0.95 * 0.98 = 628425.00
        $resolved = $pricing->resolveSellingPrice($item, 1, $dus->id, $gold->id);
        $this->assertSame(750000.0, $resolved['gross_price']);
        $this->assertSame(628425.0, $resolved['net_price']);
    }

    public function test_admin_can_create_rakitan_jasa_non_inventory_and_duplicate_item(): void
    {
        $admin = User::query()->where('username', 'admin')->firstOrFail();
        $pcs = Unit::query()->where('kode', 'PCS')->firstOrFail();

        $component = Item::query()->create([
            'kode' => 'CMP-001',
            'nama' => 'Komponen Baut',
            'tipe' => 'barang',
            'base_unit_id' => $pcs->id,
            'harga_pokok' => 1000,
            'harga_jual_default' => 2000,
            'price_mode' => 'single',
        ]);

        $this->actingAs($admin)->post('/master/item', [
            'kode' => 'SRV-001',
            'nama' => 'Jasa Pemasangan',
            'tipe' => 'jasa',
            'price_mode' => 'single',
            'harga_jual_default' => 50000,
        ])->assertRedirect();

        $this->actingAs($admin)->post('/master/item', [
            'kode' => 'NON-001',
            'nama' => 'Biaya Packing',
            'tipe' => 'non_inventory',
            'price_mode' => 'single',
            'harga_jual_default' => 5000,
        ])->assertRedirect();

        $this->actingAs($admin)->post('/master/item', [
            'kode' => 'ASM-001',
            'nama' => 'Paket Rakitan A',
            'tipe' => 'rakitan',
            'base_unit_id' => $pcs->id,
            'price_mode' => 'single',
            'harga_jual_default' => 25000,
            'assembly_components' => [
                ['component_item_id' => $component->id, 'unit_id' => $pcs->id, 'qty' => 5],
            ],
        ])->assertRedirect();

        $asm = Item::query()->where('kode', 'ASM-001')->firstOrFail();
        $this->assertCount(1, $asm->assemblyComponents);

        // Duplicate item
        $this->actingAs($admin)->post("/master/item/{$asm->id}/duplicate")->assertRedirect();
        $this->assertDatabaseHas('items', ['nama' => 'Paket Rakitan A (Copy)', 'tipe' => 'rakitan']);

        // Filter index by tipe=rakitan
        $this->actingAs($admin)->get('/master/item?tipe=rakitan')->assertOk();
    }
}
