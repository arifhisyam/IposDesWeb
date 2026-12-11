<?php

namespace Tests\Feature;

use App\Models\{DebtPayment, Item, ItemSerial, Purchase, StockMovement, Supplier, Unit, Warehouse};
use App\Services\PurchasingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Menguji PurchasingService langsung (tanpa HTTP/auth).
 * Sesuaikan kolom wajib Supplier/Warehouse/Unit/Item pada setUp() bila migrasi Fase 2 berbeda.
 */
class PurchasingServiceTest extends TestCase
{
    use RefreshDatabase;

    private PurchasingService $svc;
    private Supplier $supplier;
    private Warehouse $wh;
    private Item $item;
    private Item $serialItem;
    private Unit $pcs;
    private Unit $dus;

    protected function setUp(): void
    {
        parent::setUp();
        $this->svc = app(PurchasingService::class);
        $this->supplier = Supplier::forceCreate(['kode' => 'S01', 'nama' => 'Supplier Satu']);
        $this->wh = Warehouse::forceCreate(['kode' => 'UTM', 'fungsi' => 'Toko Utama']);
        $this->pcs = Unit::forceCreate(['kode' => 'PCS', 'keterangan' => 'PCS']);
        $this->dus = Unit::forceCreate(['kode' => 'DUS', 'keterangan' => 'DUS']);
        $this->item = Item::forceCreate(['kode' => 'A001', 'nama' => 'Item A', 'base_unit_id' => $this->pcs->id, 'warehouse_id' => $this->wh->id, 'harga_pokok' => 0, 'is_serial' => false]);
        $this->serialItem = Item::forceCreate(['kode' => 'HP01', 'nama' => 'HP', 'base_unit_id' => $this->pcs->id, 'warehouse_id' => $this->wh->id, 'harga_pokok' => 0, 'is_serial' => true]);
        \DB::table('item_units')->insert(['item_id' => $this->item->id, 'unit_id' => $this->dus->id, 'konversi' => 12]);
    }

    private function buy(array $over = [], ?array $lines = null): Purchase
    {
        return $this->svc->createPurchase($over + [
            'tanggal' => '2026-12-10', 'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->wh->id, 'cara_bayar' => 'KREDIT', 'tempo_hari' => 10,
            'lines' => $lines ?? [['item_id' => $this->item->id, 'unit_id' => $this->dus->id, 'qty' => 2, 'harga' => 120000, 'diskon' => '10+5']],
        ]);
    }

    public function test_discount_chain_and_totals(): void
    {
        $this->assertEqualsWithDelta(0.8379, PurchasingService::discountFactor('10+5+2'), 0.0001);
        $p = $this->buy(['pajak_persen' => 11, 'biaya_lain' => 1000]);
        $sub = round(2 * 120000 * 0.9 * 0.95, 2); // 205200
        $this->assertEquals($sub, (float) $p->subtotal);
        $this->assertEquals(round($sub * 1.11 + 1000, 2), (float) $p->total);
    }

    public function test_purchase_adds_stock_in_base_unit_and_updates_harga_pokok(): void
    {
        $p = $this->buy();
        $mv = StockMovement::where('no_transaksi', $p->no_transaksi)->first();
        $this->assertEquals('BELI', $mv->tipe);
        $this->assertEquals(24, (float) $mv->qty_masuk);            // 2 dus x 12
        $this->assertEquals(round(205200 / 24, 4), (float) $this->item->fresh()->harga_pokok);
        $this->assertMatchesRegularExpression('#^\d{4}/BL/UTM/\d{4}$#', $p->no_transaksi);
    }

    public function test_credit_purchase_creates_debt_with_due_date_and_cash_is_paid(): void
    {
        $credit = $this->buy();
        $this->assertEquals('Hutang', $credit->status_bayar);
        $this->assertEquals((float) $credit->total, (float) $credit->sisa_hutang);
        $this->assertEquals('2026-12-20', $credit->jatuh_tempo->toDateString());

        $cash = $this->buy(['cara_bayar' => 'TUNAI']);
        $this->assertEquals('Lunas', $cash->status_bayar);
        $this->assertEquals(0.0, (float) $cash->sisa_hutang);
    }

    public function test_serial_numbers_saved_and_must_match_quantity(): void
    {
        $line = fn ($s) => [['item_id' => $this->serialItem->id, 'unit_id' => $this->pcs->id, 'qty' => 2, 'harga' => 1000000, 'serials' => $s]];
        $this->buy([], $line(['SN1', 'SN2']));
        $this->assertEquals(2, ItemSerial::where('item_id', $this->serialItem->id)->count());

        $this->expectException(ValidationException::class);
        $this->buy([], $line(['SN9']));
    }

    public function test_po_status_open_sebagian_selesai(): void
    {
        $po = $this->svc->savePO([
            'tanggal' => '2026-12-09', 'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->wh->id,
            'lines' => [['item_id' => $this->item->id, 'unit_id' => $this->pcs->id, 'qty' => 10, 'harga' => 5000]],
        ]);
        $this->assertEquals('Open', $po->status);
        $ref = $po->items->first()->id;

        $this->buy(['purchase_order_id' => $po->id], [['item_id' => $this->item->id, 'unit_id' => $this->pcs->id, 'qty' => 4, 'harga' => 5000, 'ref_id' => $ref]]);
        $this->assertEquals('Sebagian', $po->fresh()->status);

        $this->buy(['purchase_order_id' => $po->id], [['item_id' => $this->item->id, 'unit_id' => $this->pcs->id, 'qty' => 6, 'harga' => 5000, 'ref_id' => $ref]]);
        $this->assertEquals('Selesai', $po->fresh()->status);
    }

    public function test_cannot_receive_more_than_po_remaining_or_cancel_received_po(): void
    {
        $po = $this->svc->savePO([
            'tanggal' => '2026-12-09', 'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->wh->id,
            'lines' => [['item_id' => $this->item->id, 'unit_id' => $this->pcs->id, 'qty' => 5, 'harga' => 5000]],
        ]);
        $ref = $po->items->first()->id;
        $this->buy(['purchase_order_id' => $po->id], [['item_id' => $this->item->id, 'unit_id' => $this->pcs->id, 'qty' => 2, 'harga' => 5000, 'ref_id' => $ref]]);

        try {
            $this->buy(['purchase_order_id' => $po->id], [['item_id' => $this->item->id, 'unit_id' => $this->pcs->id, 'qty' => 9, 'harga' => 5000, 'ref_id' => $ref]]);
            $this->fail('Harus gagal: melebihi sisa PO');
        } catch (ValidationException) {
        }
        $this->expectException(ValidationException::class);
        $this->svc->cancelPO($po->fresh());
    }

    public function test_return_reduces_stock_and_debt_and_is_limited(): void
    {
        $p = $this->buy([], [['item_id' => $this->item->id, 'unit_id' => $this->pcs->id, 'qty' => 10, 'harga' => 10000]]);
        $pi = $p->items->first();

        $ret = $this->svc->createReturn([
            'tanggal' => '2026-12-11', 'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->wh->id, 'purchase_id' => $p->id,
            'lines' => [['item_id' => $this->item->id, 'unit_id' => $this->pcs->id, 'qty' => 3, 'harga' => 10000, 'ref_id' => $pi->id]],
        ]);
        $this->assertMatchesRegularExpression('#/RB/#', $ret->no_transaksi);
        $this->assertEquals(7.0, $this->svc->onHand($this->item->id, $this->wh->id));
        $this->assertEquals(70000.0, (float) $p->fresh()->sisa_hutang);
        $this->assertEquals('RETUR_BELI', StockMovement::where('no_transaksi', $ret->no_transaksi)->value('tipe'));

        $this->expectException(ValidationException::class); // sisa retur hanya 7
        $this->svc->createReturn([
            'tanggal' => '2026-12-11', 'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->wh->id, 'purchase_id' => $p->id,
            'lines' => [['item_id' => $this->item->id, 'unit_id' => $this->pcs->id, 'qty' => 8, 'harga' => 10000, 'ref_id' => $pi->id]],
        ]);
    }

    public function test_partial_then_full_debt_payment_and_overpay_rejected(): void
    {
        $p = $this->buy([], [['item_id' => $this->item->id, 'unit_id' => $this->pcs->id, 'qty' => 10, 'harga' => 10000]]); // 100.000
        $pay = fn ($amt, $cara = 'TUNAI', $extra = []) => $this->svc->makePayment([
            'tanggal' => '2026-12-11', 'supplier_id' => $this->supplier->id, 'cara_bayar' => $cara,
            'allocations' => [['purchase_id' => $p->id, 'jumlah' => $amt]],
        ] + $extra);

        $pay(40000);
        $this->assertEquals(60000.0, (float) $p->fresh()->sisa_hutang);
        $pay(60000, 'TRANSFER', ['bank_id' => 1]);
        $this->assertEquals('Lunas', $p->fresh()->status_bayar);

        $this->expectException(ValidationException::class);
        $pay(1);
    }

    public function test_bg_cek_reduces_debt_only_when_cair(): void
    {
        $p = $this->buy([], [['item_id' => $this->item->id, 'unit_id' => $this->pcs->id, 'qty' => 10, 'harga' => 10000]]);
        $bg = $this->svc->makePayment([
            'tanggal' => '2026-12-11', 'supplier_id' => $this->supplier->id, 'cara_bayar' => 'BG_CEK', 'no_bg' => 'BG-001',
            'allocations' => [['purchase_id' => $p->id, 'jumlah' => 100000]],
        ]);
        $this->assertEquals('Pending', $bg->status);
        $this->assertEquals(100000.0, (float) $p->fresh()->sisa_hutang);   // belum berkurang

        $this->svc->setBgStatus($bg, 'Cair', '2026-12-12');
        $this->assertEquals(0.0, (float) $p->fresh()->sisa_hutang);
        $this->assertEquals('Lunas', $p->fresh()->status_bayar);

        $this->expectException(ValidationException::class);               // tidak bisa diubah lagi
        $this->svc->setBgStatus($bg->fresh(), 'Tolak');
    }

    public function test_bg_tolak_keeps_debt_and_frees_allocation(): void
    {
        $p = $this->buy([], [['item_id' => $this->item->id, 'unit_id' => $this->pcs->id, 'qty' => 10, 'harga' => 10000]]);
        $bg = $this->svc->makePayment([
            'tanggal' => '2026-12-11', 'supplier_id' => $this->supplier->id, 'cara_bayar' => 'BG_CEK', 'no_bg' => 'BG-002',
            'allocations' => [['purchase_id' => $p->id, 'jumlah' => 100000]],
        ]);
        $this->svc->setBgStatus($bg, 'Tolak');
        $this->assertEquals(100000.0, (float) $p->fresh()->sisa_hutang);
        $this->assertEquals(100000.0, $this->svc->allocatable($p->fresh())); // bisa dibayar ulang
    }

    public function test_purchase_with_bg_payment_is_pending_until_cair(): void
    {
        $p = $this->buy(['cara_bayar' => 'BG_CEK', 'no_bg' => 'BG-777'], [['item_id' => $this->item->id, 'unit_id' => $this->pcs->id, 'qty' => 1, 'harga' => 50000]]);
        $this->assertEquals('Hutang', $p->status_bayar);
        $bg = DebtPayment::where('source_purchase_id', $p->id)->first();
        $this->svc->setBgStatus($bg, 'Cair');
        $this->assertEquals('Lunas', $p->fresh()->status_bayar);
    }

    public function test_delete_purchase_reverses_stock_but_blocked_with_manual_payment(): void
    {
        $p = $this->buy();
        $this->svc->deletePurchase($p);
        $this->assertEquals(0.0, $this->svc->onHand($this->item->id, $this->wh->id));

        $q = $this->buy([], [['item_id' => $this->item->id, 'unit_id' => $this->pcs->id, 'qty' => 1, 'harga' => 1000]]);
        $this->svc->makePayment(['tanggal' => '2026-12-11', 'supplier_id' => $this->supplier->id, 'cara_bayar' => 'TUNAI', 'allocations' => [['purchase_id' => $q->id, 'jumlah' => 500]]]);
        $this->expectException(ValidationException::class);
        $this->svc->deletePurchase($q->fresh());
    }

    public function test_document_numbers_increment_per_prefix(): void
    {
        $a = $this->buy();
        $b = $this->buy();
        $this->assertStringStartsWith('0001/BL/', $a->no_transaksi);
        $this->assertStringStartsWith('0002/BL/', $b->no_transaksi);
    }
}
