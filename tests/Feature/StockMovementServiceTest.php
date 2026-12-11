<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\Warehouse;
use App\Services\StockMovementService;
use Database\Seeders\MasterPendukungSeeder;
use Database\Seeders\MasterRelasiSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StockMovementServiceTest extends TestCase
{
    use RefreshDatabase;

    private StockMovementService $svc;

    private Warehouse $utm;

    private Warehouse $gd;

    private Unit $pcs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RbacSeeder::class, MasterPendukungSeeder::class, MasterRelasiSeeder::class]);
        $this->svc = app(StockMovementService::class);
        $this->utm = Warehouse::query()->where('kode', 'UTM')->firstOrFail();
        $this->gd = Warehouse::query()->where('kode', 'GD')->firstOrFail();
        $this->pcs = Unit::query()->where('kode', 'PCS')->firstOrFail();
    }

    private function item(string $kode, float $stokAwal = 0, float $min = 0, float $max = 0): Item
    {
        return Item::query()->create([
            'kode' => $kode, 'nama' => "Item {$kode}", 'tipe' => 'barang',
            'base_unit_id' => $this->pcs->id, 'warehouse_id' => $this->utm->id,
            'stok_awal' => $stokAwal, 'stok_minimum' => $min, 'stok_maksimum' => $max,
            'harga_pokok' => 1000, 'price_mode' => 'single',
        ]);
    }

    private function meta(string $no, string $tipe, string $tgl): array
    {
        return ['no_transaksi' => $no, 'tipe' => $tipe, 'tanggal' => Carbon::parse($tgl)];
    }

    public function test_record_in_out_and_on_hand_per_warehouse_and_date(): void
    {
        $item = $this->item('SM-1');
        $this->svc->in($item->id, $this->utm->id, 10, $this->meta('BL-1', 'BELI', '2026-12-01 08:00'));
        $this->svc->in($item->id, $this->gd->id, 4, $this->meta('BL-2', 'BELI', '2026-12-02 08:00'));
        $this->svc->out($item->id, $this->utm->id, 3, $this->meta('JL-1', 'JUAL', '2026-12-05 10:00'));

        $this->assertSame(7.0, $this->svc->onHand($item->id, $this->utm->id));
        $this->assertSame(4.0, $this->svc->onHand($item->id, $this->gd->id));
        $this->assertSame(11.0, $this->svc->itemStock($item->id));
        $this->assertSame(10.0, $this->svc->onHand($item->id, $this->utm->id, Carbon::parse('2026-12-04 23:59')));

        // qty nol tidak dicatat
        $this->assertNull($this->svc->record(['item_id' => $item->id, 'warehouse_id' => $this->utm->id] + $this->meta('X', 'MASUK', '2026-12-06')));
        $this->assertSame(3, StockMovement::query()->where('item_id', $item->id)->count());
    }

    public function test_out_rejects_insufficient_stock_and_negative_qty(): void
    {
        $item = $this->item('SM-2');
        $this->svc->in($item->id, $this->utm->id, 2, $this->meta('BL-1', 'BELI', '2026-12-01'));

        $this->expectException(ValidationException::class);
        $this->svc->out($item->id, $this->utm->id, 5, $this->meta('JL-1', 'JUAL', '2026-12-02'));
    }

    public function test_negative_quantity_is_rejected(): void
    {
        $item = $this->item('SM-3');
        $this->expectException(ValidationException::class);
        $this->svc->record(['item_id' => $item->id, 'warehouse_id' => $this->utm->id, 'qty_masuk' => -1] + $this->meta('X', 'MASUK', '2026-12-01'));
    }

    public function test_baseline_from_item_master_until_saldo_awal_exists(): void
    {
        $item = $this->item('SM-4', stokAwal: 5);
        $this->assertSame(5.0, $this->svc->onHand($item->id, $this->utm->id));
        $this->assertSame(0.0, $this->svc->onHand($item->id, $this->gd->id));

        $this->svc->in($item->id, $this->utm->id, 8, $this->meta('SA-1', 'SALDO_AWAL', '2026-01-01'));
        $this->assertSame(8.0, $this->svc->onHand($item->id, $this->utm->id), 'Saldo awal eksplisit menggantikan stok_awal master.');
    }

    public function test_remove_transaction_only_deletes_matching_type(): void
    {
        $item = $this->item('SM-5');
        $this->svc->in($item->id, $this->utm->id, 10, $this->meta('DOC-1', 'BELI', '2026-12-01'));
        $this->svc->out($item->id, $this->utm->id, 2, $this->meta('DOC-1', 'RETUR_BELI', '2026-12-02'));

        $this->assertSame(1, $this->svc->removeTransaction('DOC-1', 'RETUR_BELI'));
        $this->assertSame(10.0, $this->svc->onHand($item->id, $this->utm->id));
    }

    public function test_ledger_running_balance_and_assert_not_negative(): void
    {
        $item = $this->item('SM-6');
        $this->svc->in($item->id, $this->utm->id, 10, $this->meta('BL-1', 'BELI', '2026-11-20'));
        $this->svc->out($item->id, $this->utm->id, 4, $this->meta('JL-1', 'JUAL', '2026-12-03'));
        $this->svc->in($item->id, $this->utm->id, 6, $this->meta('MS-1', 'MASUK', '2026-12-10'));

        $l = $this->svc->ledger($item->id, $this->utm->id, Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31 23:59:59'));
        $this->assertSame(10.0, $l['saldo_awal']);
        $this->assertSame(6.0, $l['total_masuk']);
        $this->assertSame(4.0, $l['total_keluar']);
        $this->assertSame(12.0, $l['saldo_akhir']);
        $this->assertSame([6.0, 12.0], array_column($l['rows'], 'saldo'));
        $this->assertSame('Penjualan', $l['rows'][0]['tipe_label']);

        StockMovement::query()->whereIn('no_transaksi', ['BL-1', 'MS-1'])->delete();
        $this->expectException(ValidationException::class);
        $this->svc->assertNotNegative(["{$item->id}:{$this->utm->id}"]);
    }

    public function test_mutation_summary_and_below_minimum(): void
    {
        $a = $this->item('SM-7', min: 5, max: 20);
        $b = $this->item('SM-8', min: 2);
        $this->svc->in($a->id, $this->utm->id, 10, $this->meta('BL-1', 'BELI', '2026-11-01'));
        $this->svc->out($a->id, $this->utm->id, 7, $this->meta('JL-1', 'JUAL', '2026-12-05'));
        $this->svc->in($b->id, $this->utm->id, 9, $this->meta('BL-2', 'BELI', '2026-12-06'));

        $rows = $this->svc->mutationSummary(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31 23:59:59'), $this->utm->id)->keyBy('kode');
        $this->assertSame(10.0, $rows['SM-7']['stok_awal']);
        $this->assertSame(7.0, $rows['SM-7']['keluar']);
        $this->assertSame(3.0, $rows['SM-7']['stok_akhir']);
        $this->assertSame(3000.0, $rows['SM-7']['nilai_akhir']);
        $this->assertSame(9.0, $rows['SM-8']['masuk']);

        $min = $this->svc->belowMinimum($this->utm->id);
        $this->assertCount(1, $min);
        $this->assertSame('SM-7', $min[0]['kode']);
        $this->assertSame(17.0, $min[0]['saran_pesan']);
    }
}
