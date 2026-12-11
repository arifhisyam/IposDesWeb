<?php

namespace Tests\Feature;

use App\Models\InventoryDocument;
use App\Models\Item;
use App\Models\ItemSerial;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserGroup;
use App\Models\Warehouse;
use App\Services\SalesService;
use Database\Seeders\MasterPendukungSeeder;
use Database\Seeders\MasterRelasiSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PhaseFourItemMasukKeluarTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Warehouse $utm;
    private Warehouse $gd;
    private Unit $pcs;
    private Item $item;
    private SalesService $sales;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RbacSeeder::class, MasterPendukungSeeder::class, MasterRelasiSeeder::class]);

        $this->sales = app(SalesService::class);
        $this->admin = User::query()->where('username', 'admin')->firstOrFail();
        $this->utm = Warehouse::query()->where('kode', 'UTM')->firstOrFail();
        $this->gd = Warehouse::query()->where('kode', 'GD')->firstOrFail();
        $this->pcs = Unit::query()->where('kode', 'PCS')->firstOrFail();
        $this->item = $this->makeItem('FM-1');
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

    private function payload(array $lines, array $extra = []): array
    {
        return array_merge([
            'tanggal' => now()->format('Y-m-d\TH:i'),
            'warehouse_id' => $this->utm->id,
            'akun_kode' => '5-2201',
            'keterangan' => 'uji form',
            'lines' => $lines,
        ], $extra);
    }

    private function line(Item $item, float $qty, array $extra = []): array
    {
        return array_merge(['item_id' => $item->id, 'unit_id' => $this->pcs->id, 'qty' => $qty, 'harga' => 1000], $extra);
    }

    private function gudangUser(): User
    {
        return User::query()->updateOrCreate(['username' => 'gudang'], [
            'name' => 'Staf Gudang',
            'email' => 'gudang@iposweb.local',
            'location_code' => 'UTM',
            'user_group_id' => UserGroup::query()->where('code', 'GUDANG')->value('id'),
            'is_active' => true,
            'password' => Hash::make('gudang'),
        ]);
    }

    private function pageOf($response): array
    {
        return $response->viewData('page');
    }

    public function test_create_page_previews_number_with_pn_prefix_and_blocks_kasir(): void
    {
        $res = $this->actingAs($this->admin)->get('/persediaan/item-masuk/baru')->assertOk();
        $page = $this->pageOf($res);
        $this->assertSame('Persediaan/ItemForm', $page['component']);
        $this->assertMatchesRegularExpression('/^0001\/PN\/UTM\/\d{4}$/', $page['props']['nextNumber']);
        $this->assertSame('5-2201', $page['props']['defaultAccount']);

        $kasir = User::query()->where('username', 'kasir')->firstOrFail();
        $this->actingAs($kasir)->get('/persediaan/item-masuk/baru')->assertForbidden();
    }

    public function test_store_masuk_redirects_to_edit_and_posts_stock(): void
    {
        $res = $this->actingAs($this->admin)->post('/persediaan/item-masuk', $this->payload([$this->line($this->item, 5)]));

        $doc = InventoryDocument::query()->where('tipe', 'MASUK')->firstOrFail();
        $res->assertRedirect("/persediaan/item-masuk/{$doc->id}/edit");
        $this->assertMatchesRegularExpression('/^0001\/PN\/UTM\/\d{4}$/', $doc->no_transaksi);
        $this->assertEquals(5.0, $this->sales->onHand($this->item->id, $this->utm->id));

        $edit = $this->actingAs($this->admin)->get("/persediaan/item-masuk/{$doc->id}/edit")->assertOk();
        $props = $this->pageOf($edit)['props'];
        $this->assertSame($doc->no_transaksi, $props['document']['no_transaksi']);
        $this->assertSame('FM-1', $props['document']['lines'][0]['kode']);
        $this->assertNull($props['nextNumber']);
    }

    public function test_store_requires_lines_and_rejects_keluar_over_stock(): void
    {
        $this->actingAs($this->admin)->post('/persediaan/item-masuk', $this->payload([]))->assertSessionHasErrors('lines');

        $this->actingAs($this->admin)->post('/persediaan/item-masuk', $this->payload([$this->line($this->item, 2)]));
        $this->actingAs($this->admin)
            ->post('/persediaan/item-keluar', $this->payload([$this->line($this->item, 9)]))
            ->assertSessionHasErrors('lines');

        $this->assertSame(0, InventoryDocument::query()->where('tipe', 'KELUAR')->count());
        $this->assertEquals(2.0, $this->sales->onHand($this->item->id, $this->utm->id));

        $this->actingAs($this->admin)->post('/persediaan/item-keluar', $this->payload([$this->line($this->item, 2)]))->assertSessionHasNoErrors();
        $this->assertEquals(0.0, $this->sales->onHand($this->item->id, $this->utm->id));
    }

    public function test_update_keeps_number_and_recomputes_stock(): void
    {
        $this->actingAs($this->admin)->post('/persediaan/item-masuk', $this->payload([$this->line($this->item, 5)]));
        $doc = InventoryDocument::query()->where('tipe', 'MASUK')->firstOrFail();

        $res = $this->actingAs($this->admin)->put("/persediaan/item-masuk/{$doc->id}", $this->payload([$this->line($this->item, 8)]));
        $res->assertRedirect("/persediaan/item-masuk/{$doc->id}/edit");

        $this->assertSame($doc->no_transaksi, $doc->fresh()->no_transaksi);
        $this->assertEquals(8.0, $this->sales->onHand($this->item->id, $this->utm->id));
        $this->assertSame(1, InventoryDocument::query()->where('tipe', 'MASUK')->count());
    }

    public function test_destroy_redirects_by_origin_and_respects_permission_and_negative_stock(): void
    {
        $this->actingAs($this->admin)->post('/persediaan/item-masuk', $this->payload([$this->line($this->item, 5)]));
        $masuk = InventoryDocument::query()->where('tipe', 'MASUK')->firstOrFail();

        // staf gudang boleh tambah tetapi tidak boleh hapus
        $gudang = $this->gudangUser();
        $this->actingAs($gudang)->delete("/persediaan/item-masuk/{$masuk->id}")->assertForbidden();
        $this->actingAs($gudang)->post('/persediaan/item-masuk', $this->payload([$this->line($this->item, 1)]))->assertSessionHasNoErrors();

        // hapus MASUK 5 saat stok tinggal 6 setelah keluar 4 -> stok negatif ditolak
        $this->actingAs($this->admin)->post('/persediaan/item-keluar', $this->payload([$this->line($this->item, 4)]));
        $this->actingAs($this->admin)->delete("/persediaan/item-masuk/{$masuk->id}")->assertSessionHasErrors('lines');
        $this->assertNotNull(InventoryDocument::query()->find($masuk->id));

        $keluar = InventoryDocument::query()->where('tipe', 'KELUAR')->firstOrFail();
        $this->actingAs($this->admin)
            ->delete("/persediaan/item-keluar/{$keluar->id}", ['from' => 'form'])
            ->assertRedirect('/persediaan/item-keluar/baru');

        $this->actingAs($this->admin)
            ->delete("/persediaan/item-masuk/{$masuk->id}")
            ->assertRedirect('/persediaan/item-masuk');
        $this->assertNull(InventoryDocument::query()->find($masuk->id));
    }

    public function test_serial_flow_through_http_and_serial_lookup(): void
    {
        $sn = $this->makeItem('FM-SN', true);

        $this->actingAs($this->admin)->post('/persediaan/item-masuk', $this->payload([
            $this->line($sn, 2, ['serials' => ['S1', 'S2']]),
        ]))->assertSessionHasNoErrors();
        $this->assertSame(2, ItemSerial::query()->where('item_id', $sn->id)->where('status', 'available')->count());

        $res = $this->actingAs($this->admin)
            ->getJson("/persediaan/lookup/serial?item_id={$sn->id}&gudang={$this->utm->id}")
            ->assertOk();
        $this->assertEqualsCanonicalizing(['S1', 'S2'], $res->json());

        $this->actingAs($this->admin)->post('/persediaan/item-keluar', $this->payload([
            $this->line($sn, 1, ['serials' => ['S1']]),
        ]))->assertSessionHasNoErrors();
        $this->assertSame(['S2'], $this->actingAs($this->admin)
            ->getJson("/persediaan/lookup/serial?item_id={$sn->id}")->json());

        // jumlah serial tidak sama dengan jumlah -> ditolak
        $this->actingAs($this->admin)->post('/persediaan/item-keluar', $this->payload([
            $this->line($sn, 1, ['serials' => []]),
        ]))->assertSessionHasErrors('lines');
    }

    public function test_daftar_item_dialog_filters_and_returns_stock(): void
    {
        $this->actingAs($this->admin)->post('/persediaan/item-masuk', $this->payload([$this->line($this->item, 5)]));
        $this->makeItem('ZZ-OTHER');

        $res = $this->actingAs($this->admin)
            ->getJson('/persediaan/lookup/daftar-item?k1=FM-1&gudang=' . $this->utm->id)
            ->assertOk();

        $this->assertSame(1, count($res->json('data')));
        $this->assertSame('FM-1', $res->json('data.0.kode'));
        $this->assertEquals(5.0, (float) $res->json('data.0.stok'));
        $this->assertSame('PCS', $res->json('data.0.satuan'));

        $all = $this->actingAs($this->admin)->getJson('/persediaan/lookup/daftar-item')->assertOk();
        $this->assertGreaterThanOrEqual(2, count($all->json('data')));
    }

    public function test_print_page_renders_for_saved_document(): void
    {
        $this->actingAs($this->admin)->post('/persediaan/item-masuk', $this->payload([$this->line($this->item, 3)]));
        $doc = InventoryDocument::query()->where('tipe', 'MASUK')->firstOrFail();

        $res = $this->actingAs($this->admin)->get("/persediaan/item-masuk/{$doc->id}/cetak")->assertOk();
        $page = $this->pageOf($res);
        $this->assertSame('Persediaan/Cetak', $page['component']);
        $this->assertSame($doc->no_transaksi, $page['props']['document']['no_transaksi']);

        // dokumen MASUK tidak boleh dibuka lewat URL Item Keluar
        $this->actingAs($this->admin)->get("/persediaan/item-keluar/{$doc->id}/edit")->assertNotFound();
    }
}