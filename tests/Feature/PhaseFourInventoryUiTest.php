<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\InventoryService;
use Database\Seeders\MasterPendukungSeeder;
use Database\Seeders\MasterRelasiSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhaseFourInventoryUiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Warehouse $utm;
    private Warehouse $gd;
    private Unit $pcs;
    private Item $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RbacSeeder::class, MasterPendukungSeeder::class, MasterRelasiSeeder::class]);

        $this->admin = User::query()->where('username', 'admin')->firstOrFail();
        $this->utm = Warehouse::query()->where('kode', 'UTM')->firstOrFail();
        $this->gd = Warehouse::query()->where('kode', 'GD')->firstOrFail();
        $this->pcs = Unit::query()->where('kode', 'PCS')->firstOrFail();

        $this->item = Item::query()->create([
            'kode' => 'LK-1',
            'nama' => 'Item List Satu',
            'tipe' => 'barang',
            'base_unit_id' => $this->pcs->id,
            'warehouse_id' => $this->utm->id,
            'stok_awal' => 0,
            'harga_pokok' => 1000,
            'price_mode' => 'single',
        ]);
    }

    private function postDoc(string $tipe, array $extra = []): void
    {
        app(InventoryService::class)->save($tipe, array_merge([
            'tanggal' => now()->toDateString(),
            'warehouse_id' => $this->utm->id,
            'lines' => [['item_id' => $this->item->id, 'unit_id' => $this->pcs->id, 'qty' => 5]],
        ], $extra), $this->admin);
    }

    private function pageOf($response): array
    {
        return $response->viewData('page');
    }

    public function test_list_pages_render_for_admin_and_are_blocked_for_kasir(): void
    {
        foreach (['/persediaan/item-masuk', '/persediaan/item-keluar', '/persediaan/transfer'] as $url) {
            $res = $this->actingAs($this->admin)->get($url)->assertOk();
            $this->assertSame('Persediaan/Daftar', $this->pageOf($res)['component']);
        }

        $kasir = User::query()->where('username', 'kasir')->firstOrFail();
        $this->actingAs($kasir)->get('/persediaan/item-masuk')->assertForbidden();
        $this->actingAs($kasir)->get('/persediaan/transfer')->assertForbidden();
    }

    public function test_item_masuk_list_filters_by_type_warehouse_and_keyword(): void
    {
        $this->postDoc('MASUK', ['keterangan' => 'Penerimaan uji']);
        $this->postDoc('MASUK', ['warehouse_id' => $this->gd->id]);
        $this->postDoc('TRANSFER', ['warehouse_to_id' => $this->gd->id, 'lines' => [['item_id' => $this->item->id, 'unit_id' => $this->pcs->id, 'qty' => 1]]]);

        $res = $this->actingAs($this->admin)->get('/persediaan/item-masuk?gudang=' . $this->utm->id)->assertOk();
        $props = $this->pageOf($res)['props'];
        $this->assertSame('MASUK', $props['tipe']);
        $this->assertCount(1, $props['rows']['data']);
        $this->assertSame('UTM', $props['rows']['data'][0]['dari']);

        $res = $this->actingAs($this->admin)->get('/persediaan/item-masuk?gudang=')->assertOk();
        $this->assertCount(2, $this->pageOf($res)['props']['rows']['data']);

        $res = $this->actingAs($this->admin)->get('/persediaan/item-masuk?gudang=&q=uji')->assertOk();
        $this->assertCount(1, $this->pageOf($res)['props']['rows']['data']);

        $res = $this->actingAs($this->admin)->get('/persediaan/transfer?gudang=' . $this->gd->id)->assertOk();
        $rows = $this->pageOf($res)['props']['rows']['data'];
        $this->assertCount(1, $rows);
        $this->assertSame('GD', $rows[0]['tujuan']);
    }

    public function test_lookup_item_returns_units_and_stock(): void
    {
        $this->postDoc('MASUK');

        $res = $this->actingAs($this->admin)
            ->getJson('/persediaan/lookup/item?q=LK-1&gudang=' . $this->utm->id)
            ->assertOk();

        $this->assertSame('LK-1', $res->json('0.kode'));
        $this->assertEquals(5.0, (float) $res->json('0.stok'));
        $this->assertSame('PCS', $res->json('0.units.0.nama'));

        $this->actingAs($this->admin)->getJson('/persediaan/lookup/gudang')->assertOk()->assertJsonCount(2);
    }
}