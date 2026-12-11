<?php

namespace Tests\Feature;

use App\Models\{Item, Journal, JournalLine, Purchase, PurchaseOrder, Supplier, Unit, Warehouse};
use App\Services\JournalPostingService;
use App\Services\PurchasingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Langkah 2: DP saat Pesanan Pembelian (jurnal uang muka + pemotongan otomatis di faktur)
 * dan HPP rata-rata tertimbang (Average) untuk pembelian, retur, serta pembatalannya.
 */
class PurchaseDownPaymentAndAverageCostTest extends TestCase
{
    use RefreshDatabase;

    private PurchasingService $svc;
    private Supplier $supplier;
    private Warehouse $wh;
    private Item $item;
    private Unit $pcs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->svc = app(PurchasingService::class);
        $this->supplier = Supplier::forceCreate(['kode' => 'S01', 'nama' => 'Supplier Satu']);
        $this->wh = Warehouse::forceCreate(['kode' => 'UTM', 'fungsi' => 'Toko Utama']);
        $this->pcs = Unit::forceCreate(['kode' => 'PCS', 'keterangan' => 'PCS']);
        $this->item = Item::forceCreate(['kode' => 'A001', 'nama' => 'Item A', 'base_unit_id' => $this->pcs->id, 'warehouse_id' => $this->wh->id, 'harga_pokok' => 0, 'is_serial' => false]);
    }

    private function saldo(string $kode): float
    {
        return round((float) JournalLine::where('account_kode', $kode)->sum('debit') - (float) JournalLine::where('account_kode', $kode)->sum('kredit'), 2);
    }

    private function po(float $dp, int $qty = 10, float $harga = 10000, string $cara = 'TUNAI'): PurchaseOrder
    {
        return $this->svc->savePO([
            'tanggal' => '2026-12-01', 'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->wh->id,
            'dp' => $dp, 'dp_cara_bayar' => $cara,
            'lines' => [['item_id' => $this->item->id, 'unit_id' => $this->pcs->id, 'qty' => $qty, 'harga' => $harga]],
        ]);
    }

    private function receive(PurchaseOrder $po, float $qty, array $over = []): Purchase
    {
        $poItem = $po->items()->first();

        return $this->svc->createPurchase($over + [
            'tanggal' => '2026-12-05', 'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->wh->id,
            'purchase_order_id' => $po->id, 'cara_bayar' => 'KREDIT', 'tempo_hari' => 30,
            'lines' => [['item_id' => $this->item->id, 'unit_id' => $this->pcs->id, 'qty' => $qty, 'harga' => 10000, 'ref_id' => $poItem->id]],
        ]);
    }

    private function buy(float $qty, float $harga, array $over = []): Purchase
    {
        return $this->svc->createPurchase($over + [
            'tanggal' => '2026-12-05', 'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->wh->id, 'cara_bayar' => 'KREDIT',
            'lines' => [['item_id' => $this->item->id, 'unit_id' => $this->pcs->id, 'qty' => $qty, 'harga' => $harga]],
        ]);
    }

    // ------------------------------------------------------------------ DP

    public function test_po_down_payment_posts_advance_journal(): void
    {
        $po = $this->po(30000);
        $this->assertEquals(30000, (float) $po->fresh()->dp);
        $this->assertEquals(30000, $this->saldo('1-1401'));
        $this->assertEquals(-30000, $this->saldo('1-1101'));
        $this->assertSame('DP_PO', Journal::where('source_type', JournalPostingService::SRC_PURCHASE_ORDER)->value('jenis'));

        // ubah PO tanpa DP -> jurnal DP hilang
        $this->svc->savePO(['tanggal' => '2026-12-01', 'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->wh->id, 'dp' => 0,
            'lines' => [['item_id' => $this->item->id, 'unit_id' => $this->pcs->id, 'qty' => 10, 'harga' => 10000]]], null, $po);
        $this->assertSame(0, Journal::count());
    }

    public function test_dp_cannot_exceed_po_total(): void
    {
        $this->expectException(ValidationException::class);
        $this->po(150000);
    }

    public function test_purchase_from_po_deducts_dp_automatically(): void
    {
        $po = $this->po(30000);
        $p = $this->receive($po, 10);

        $this->assertEquals(100000, (float) $p->total);
        $this->assertEquals(30000, (float) $p->dp_po);
        $this->assertEquals(70000, (float) $p->sisa_hutang);
        $this->assertEquals(70000, $this->svc->allocatable($p));
        $this->assertEquals(30000, (float) $po->fresh()->dp_terpakai);

        $this->assertEquals(0, $this->saldo('1-1401'));        // uang muka habis terpakai
        $this->assertEquals(-70000, $this->saldo('2-1101'));   // hutang hanya sisa setelah DP
        $this->assertEquals(100000, $this->saldo('1-1301'));
    }

    public function test_cash_purchase_from_po_only_pays_remaining(): void
    {
        $po = $this->po(30000);
        $p = $this->receive($po, 10, ['cara_bayar' => 'TUNAI']);
        $this->assertSame('Lunas', $p->fresh()->status_bayar);
        $this->assertEquals(0, $this->saldo('2-1101'));
        $this->assertEquals(-100000, $this->saldo('1-1101')); // 30.000 DP + 70.000 pelunasan
    }

    public function test_dp_is_spread_over_partial_receipts(): void
    {
        $po = $this->po(80000);
        $p1 = $this->receive($po, 5);                       // total 50.000 -> DP terpakai 50.000
        $this->assertEquals(50000, (float) $p1->dp_po);
        $this->assertEquals(0, (float) $p1->sisa_hutang);
        $this->assertSame('Lunas', $p1->status_bayar);

        $p2 = $this->receive($po->fresh(), 5);              // sisa DP 30.000
        $this->assertEquals(30000, (float) $p2->dp_po);
        $this->assertEquals(20000, (float) $p2->sisa_hutang);
        $this->assertEquals(0, $this->saldo('1-1401'));
    }

    public function test_manual_dp_deduction_is_limited(): void
    {
        $po = $this->po(30000);
        $p = $this->receive($po, 5, ['dp_po' => 10000]);
        $this->assertEquals(10000, (float) $p->dp_po);
        $this->assertEquals(40000, (float) $p->sisa_hutang);
        $this->assertEquals(20000, $this->saldo('1-1401'));

        try {
            $this->receive($po->fresh(), 1, ['dp_po' => 15000]); // maks. min(sisa DP 20.000, total 10.000)
            $this->fail('Potongan DP melebihi batas harus ditolak');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('dp_po', $e->errors());
        }
    }

    public function test_deleting_purchase_restores_dp(): void
    {
        $po = $this->po(30000);
        $p = $this->receive($po, 10);
        $this->svc->deletePurchase($p);
        $this->assertEquals(0, (float) $po->fresh()->dp_terpakai);
        $this->assertEquals(30000, $this->saldo('1-1401'));
    }

    public function test_cancel_po_refunds_unused_dp(): void
    {
        $po = $this->po(30000);
        $this->svc->cancelPO($po);
        $this->assertTrue(Journal::where('source_id', $po->id)->where('tahap', 'BATAL')->exists());
        $this->assertEquals(0, $this->saldo('1-1401'));
        $this->assertEquals(0, $this->saldo('1-1101'));
    }

    // ------------------------------------------------------------------ HPP Average

    public function test_average_cost_across_purchases_and_reversal(): void
    {
        $this->buy(10, 1000);
        $this->assertEquals(1000, (float) $this->item->fresh()->harga_pokok);

        $p2 = $this->buy(10, 1300);
        $this->assertEquals(1150, (float) $this->item->fresh()->harga_pokok); // (10x1000 + 10x1300) / 20

        $this->svc->deletePurchase($p2);
        $this->assertEquals(1000, (float) $this->item->fresh()->harga_pokok);
    }

    public function test_invoice_discount_lowers_cost(): void
    {
        $this->buy(10, 1000, ['potongan' => 1000]);
        $this->assertEquals(900, (float) $this->item->fresh()->harga_pokok);
    }

    public function test_return_and_cancel_return_adjust_average(): void
    {
        $this->buy(10, 1000);
        $p2 = $this->buy(10, 1300);
        $ret = $this->svc->createReturn(['tanggal' => '2026-12-06', 'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->wh->id,
            'purchase_id' => $p2->id, 'lines' => [['item_id' => $this->item->id, 'unit_id' => $this->pcs->id, 'qty' => 5, 'harga' => 1300]]]);
        $this->assertEquals(1100, (float) $this->item->fresh()->harga_pokok); // (20x1150 - 6.500) / 15

        $this->svc->deleteReturn($ret);
        $this->assertEquals(1150, (float) $this->item->fresh()->harga_pokok);
    }

    public function test_service_item_uses_last_price(): void
    {
        $jasa = Item::forceCreate(['kode' => 'J01', 'nama' => 'Jasa', 'tipe' => 'jasa', 'base_unit_id' => $this->pcs->id, 'warehouse_id' => $this->wh->id, 'harga_pokok' => 0, 'is_serial' => false]);
        foreach ([500, 800] as $harga) {
            $this->svc->createPurchase(['tanggal' => '2026-12-05', 'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->wh->id, 'cara_bayar' => 'KREDIT',
                'lines' => [['item_id' => $jasa->id, 'unit_id' => $this->pcs->id, 'qty' => 1, 'harga' => $harga]]]);
        }
        $this->assertEquals(800, (float) $jasa->fresh()->harga_pokok);
    }
}
