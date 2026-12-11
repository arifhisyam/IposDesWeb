<?php

namespace Tests\Feature;

use App\Models\{Bank, DebtPayment, Item, Journal, JournalLine, Purchase, PurchaseOrder, PurchaseReturn, Supplier, Unit, User, Warehouse};
use App\Services\JournalPostingService;
use Database\Seeders\MasterPendukungSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Fase 4A + 4B lewat HTTP (seperti pengguna di layar):
 *  - PO + DP -> Pembelian (potong DP) -> Kartu Stok -> Hutang -> Jurnal -> History Harga Beli
 *  - Retur (potong hutang / kas masuk), Saldo Awal Hutang, Pelunasan Hutang, BG/Cek (Cair, Batal)
 */
class PhaseFourPurchasingFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Supplier $supplier;
    private Warehouse $utm;
    private Unit $pcs;
    private Item $item;
    private Bank $bca;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RbacSeeder::class, MasterPendukungSeeder::class]);
        $this->admin = User::query()->where('username', 'admin')->firstOrFail();
        $this->utm = Warehouse::query()->where('kode', 'UTM')->firstOrFail();
        $this->pcs = Unit::query()->where('kode', 'PCS')->firstOrFail();
        $this->bca = Bank::query()->where('kode', 'BCA')->firstOrFail();
        $this->supplier = Supplier::forceCreate(['kode' => 'SUP-01', 'nama' => 'PT Sumber Barang']);
        $this->item = Item::forceCreate(['kode' => 'BRG-01', 'nama' => 'Kopi Sachet', 'tipe' => 'barang', 'base_unit_id' => $this->pcs->id,
            'warehouse_id' => $this->utm->id, 'harga_pokok' => 0, 'is_serial' => false, 'price_mode' => 'single']);
    }

    private function saldo(string $kode): float
    {
        return round((float) JournalLine::where('account_kode', $kode)->sum('debit') - (float) JournalLine::where('account_kode', $kode)->sum('kredit'), 2);
    }

    private function assertLedgerBalanced(): void
    {
        foreach (Journal::with('lines')->get() as $j) {
            $this->assertEqualsWithDelta($j->lines->sum('debit'), $j->lines->sum('kredit'), 0.001, "Jurnal {$j->no_transaksi} ({$j->jenis}) tidak seimbang");
        }
    }

    private function beli(array $over = []): Purchase
    {
        $this->actingAs($this->admin)->post('/pembelian/beli', $over + [
            'tanggal' => now()->toDateString(), 'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->utm->id,
            'cara_bayar' => 'KREDIT', 'tempo_hari' => 30,
            'lines' => [['item_id' => $this->item->id, 'unit_id' => $this->pcs->id, 'qty' => 10, 'harga' => 10000]],
        ])->assertSessionHasNoErrors()->assertRedirect('/pembelian/beli');

        return Purchase::query()->latest('id')->firstOrFail();
    }

    public function test_po_with_dp_to_purchase_stock_card_debt_journal_and_price_history(): void
    {
        // 1. Pesanan Pembelian + DP transfer
        $this->actingAs($this->admin)->post('/pembelian/po', [
            'tanggal' => now()->toDateString(), 'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->utm->id,
            'dp' => 30000, 'dp_cara_bayar' => 'TRANSFER', 'dp_bank_id' => $this->bca->id,
            'lines' => [['item_id' => $this->item->id, 'unit_id' => $this->pcs->id, 'qty' => 10, 'harga' => 10000, 'diskon' => '10+5']],
        ])->assertSessionHasNoErrors()->assertRedirect('/pembelian/po');
        $po = PurchaseOrder::query()->firstOrFail();
        $this->assertEquals(85500, (float) $po->total); // 100.000 x 0,9 x 0,95
        $this->assertSame('Open', $po->status);
        $this->assertEquals(30000, $this->saldo('1-1401'));
        $this->assertEquals(-30000, $this->saldo('1-1201'));

        $this->assertEquals(30000, $this->actingAs($this->admin)->getJson("/pembelian/lookup/po/{$po->id}")->assertOk()->json('po.dp_sisa'));

        // 2. Pembelian menarik PO (sebagian dulu: 4 pcs) -> DP terpotong maks. total faktur
        $poItem = $po->items()->first();
        $p1 = $this->beli(['purchase_order_id' => $po->id,
            'lines' => [['item_id' => $this->item->id, 'unit_id' => $this->pcs->id, 'qty' => 4, 'harga' => 10000, 'diskon' => '10+5', 'ref_id' => $poItem->id]]]);
        $this->assertEquals(34200, (float) $p1->total);
        $this->assertEquals(30000, (float) $p1->dp_po);
        $this->assertEquals(4200, (float) $p1->sisa_hutang);
        $this->assertSame('Sebagian', $po->fresh()->status);

        // sisa 6 pcs, DP sudah habis
        $p2 = $this->beli(['purchase_order_id' => $po->id,
            'lines' => [['item_id' => $this->item->id, 'unit_id' => $this->pcs->id, 'qty' => 6, 'harga' => 10000, 'diskon' => '10+5', 'ref_id' => $poItem->id]]]);
        $this->assertEquals(0, (float) $p2->dp_po);
        $this->assertSame('Selesai', $po->fresh()->status);

        // 3. Kartu stok & HPP average
        $this->actingAs($this->admin)
            ->get('/master/kartu-stok?kode=BRG-01&month='.now()->month.'&year='.now()->year)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Master/Tools/KartuStok')
                ->where('summary.total_masuk', 10)->where('summary.saldo_akhir', 10)->has('movements', 2));
        $this->assertEquals(8550, (float) $this->item->fresh()->harga_pokok);

        // 4. Hutang beredar per faktur
        $hutang = collect($this->actingAs($this->admin)->getJson("/pembelian/lookup/faktur?supplier_id={$this->supplier->id}&hutang=1")->assertOk()->json());
        $this->assertEquals(4200, $hutang->firstWhere('id', $p1->id)['bisa_dibayar']);
        $this->assertEquals(51300, $hutang->firstWhere('id', $p2->id)['bisa_dibayar']);

        // 5. Jurnal: persediaan 85.500, hutang 55.500, uang muka habis, bank -30.000
        $this->assertEquals(85500, $this->saldo('1-1301'));
        $this->assertEquals(-55500, $this->saldo('2-1101'));
        $this->assertEquals(0, $this->saldo('1-1401'));
        $this->assertEquals(-30000, $this->saldo('1-1201'));
        $this->assertLedgerBalanced();

        // 6. History Harga Beli
        $this->actingAs($this->admin)
            ->get('/pembelian/history-harga?proses=1&dari='.now()->startOfMonth()->toDateString().'&sampai='.now()->toDateString().'&supplier_id='.$this->supplier->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Pembelian/HistoryHarga')->has('rows', 2));

        // 7. Cetak PO
        $this->actingAs($this->admin)->get("/pembelian/po/{$po->id}/cetak")->assertOk();
    }

    public function test_return_reduces_debt_or_records_cash_refund(): void
    {
        // faktur kredit: retur potong hutang
        $kredit = $this->beli();
        $pi = $kredit->items()->first();
        $this->actingAs($this->admin)->post('/pembelian/retur', [
            'tanggal' => now()->toDateString(), 'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->utm->id,
            'purchase_id' => $kredit->id, 'cara_pengembalian' => 'HUTANG',
            'lines' => [['item_id' => $this->item->id, 'unit_id' => $this->pcs->id, 'qty' => 2, 'harga' => 10000, 'ref_id' => $pi->id]],
        ])->assertSessionHasNoErrors()->assertRedirect('/pembelian/retur');
        $this->assertEquals(80000, (float) $kredit->fresh()->sisa_hutang);
        $r1 = PurchaseReturn::query()->latest('id')->first();
        $this->assertEquals(20000, (float) $r1->potong_hutang);
        $this->assertEquals(0, (float) $r1->kas_masuk);

        // faktur tunai (lunas): retur -> kas masuk
        $tunai = $this->beli(['cara_bayar' => 'TUNAI']);
        $this->actingAs($this->admin)->post('/pembelian/retur', [
            'tanggal' => now()->toDateString(), 'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->utm->id,
            'purchase_id' => $tunai->id, 'cara_pengembalian' => 'HUTANG', // tidak ada hutang -> otomatis kas masuk
            'lines' => [['item_id' => $this->item->id, 'unit_id' => $this->pcs->id, 'qty' => 1, 'harga' => 10000, 'ref_id' => $tunai->items()->first()->id]],
        ])->assertSessionHasNoErrors();
        $r2 = PurchaseReturn::query()->latest('id')->first();
        $this->assertEquals(0, (float) $r2->potong_hutang);
        $this->assertEquals(10000, (float) $r2->kas_masuk);
        $this->assertEquals(0, (float) $tunai->fresh()->sisa_hutang);

        // retur bebas via transfer bank
        $this->actingAs($this->admin)->post('/pembelian/retur', [
            'tanggal' => now()->toDateString(), 'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->utm->id,
            'cara_pengembalian' => 'TRANSFER', 'bank_id' => $this->bca->id,
            'lines' => [['item_id' => $this->item->id, 'unit_id' => $this->pcs->id, 'qty' => 1, 'harga' => 10000]],
        ])->assertSessionHasNoErrors();

        // stok: 10 + 10 - 2 - 1 - 1 = 16
        $this->assertEquals(16, app(\App\Services\PurchasingService::class)->onHand($this->item->id, $this->utm->id));
        $this->assertEquals(-100000 + 10000, $this->saldo('1-1101'));   // bayar tunai 100rb, kas masuk 10rb
        $this->assertEquals(10000, $this->saldo('1-1201'));             // transfer masuk dari supplier
        $this->assertEquals(-80000, $this->saldo('2-1101'));
        $this->assertEquals(160000, $this->saldo('1-1301'));            // 200rb - 40rb diretur
        $this->assertLedgerBalanced();
    }

    public function test_serial_return_must_come_from_invoice_and_be_available(): void
    {
        $hp = Item::forceCreate(['kode' => 'HP-01', 'nama' => 'Handphone', 'tipe' => 'barang', 'base_unit_id' => $this->pcs->id,
            'warehouse_id' => $this->utm->id, 'harga_pokok' => 0, 'is_serial' => true, 'price_mode' => 'single']);
        $p = $this->beli(['lines' => [['item_id' => $hp->id, 'unit_id' => $this->pcs->id, 'qty' => 2, 'harga' => 1000000, 'serials' => ['SN-A', 'SN-B']]]]);
        $pi = $p->items()->first();
        $base = ['tanggal' => now()->toDateString(), 'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->utm->id, 'purchase_id' => $p->id];
        $line = fn ($sn) => ['lines' => [['item_id' => $hp->id, 'unit_id' => $this->pcs->id, 'qty' => 1, 'harga' => 1000000, 'ref_id' => $pi->id, 'serials' => [$sn]]]];

        $this->actingAs($this->admin)->post('/pembelian/retur', $base + $line('SN-X'))->assertSessionHasErrors('lines');
        $this->actingAs($this->admin)->post('/pembelian/retur', $base + $line('SN-A'))->assertSessionHasNoErrors();
        $this->assertSame('returned', \App\Models\ItemSerial::where('serial_number', 'SN-A')->value('status'));
        $this->actingAs($this->admin)->post('/pembelian/retur', $base + $line('SN-A'))->assertSessionHasErrors('lines'); // sudah diretur

        $this->assertEquals(['SN-B'], $this->actingAs($this->admin)->getJson("/pembelian/lookup/serial?item_id={$hp->id}&warehouse_id={$this->utm->id}")->json());
    }

    public function test_opening_debt_payment_and_bg_cek_status(): void
    {
        // Saldo awal hutang
        $this->actingAs($this->admin)->post('/pembelian/saldo-awal-hutang', [
            'supplier_id' => $this->supplier->id, 'tanggal' => now()->startOfMonth()->toDateString(),
            'no_faktur_supplier' => 'INV-LAMA-01', 'total' => 50000,
        ])->assertSessionHasNoErrors();
        $sa = Purchase::query()->where('is_saldo_awal', true)->firstOrFail();
        $this->assertMatchesRegularExpression('#/SH/#', $sa->no_transaksi);
        $this->assertEquals(50000, $this->saldo('3-9999'));
        $this->actingAs($this->admin)->get('/pembelian/saldo-awal-hutang')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Pembelian/SaldoAwalHutang')->has('rows', 1));
        // saldo awal tidak tampil di Daftar Pembelian maupun pilihan retur
        $this->actingAs($this->admin)->get('/pembelian/beli?hari=0')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('rows.data', 0));
        $this->assertCount(0, $this->actingAs($this->admin)->getJson("/pembelian/lookup/faktur?supplier_id={$this->supplier->id}")->json());

        $faktur = $this->beli(); // hutang 100.000

        // Pelunasan tunai: saldo awal lunas + faktur sebagian
        $this->actingAs($this->admin)->post('/pembelian/hutang', [
            'tanggal' => now()->toDateString(), 'supplier_id' => $this->supplier->id, 'cara_bayar' => 'TUNAI',
            'allocations' => [['purchase_id' => $sa->id, 'jumlah' => 50000], ['purchase_id' => $faktur->id, 'jumlah' => 40000]],
        ])->assertSessionHasNoErrors()->assertRedirect('/pembelian/hutang');
        $this->assertSame('Lunas', $sa->fresh()->status_bayar);
        $this->assertEquals(60000, (float) $faktur->fresh()->sisa_hutang);

        // saldo awal yang sudah dibayar tidak bisa dihapus
        $this->actingAs($this->admin)->delete("/pembelian/saldo-awal-hutang/{$sa->id}")->assertSessionHasErrors('purchase');

        // BG/Cek 1 -> Batal (alokasi kembali bebas), BG/Cek 2 -> Cair
        $bg = fn ($no) => $this->actingAs($this->admin)->post('/pembelian/hutang', [
            'tanggal' => now()->toDateString(), 'supplier_id' => $this->supplier->id, 'cara_bayar' => 'BG_CEK', 'bank_id' => $this->bca->id,
            'no_bg' => $no, 'tgl_jatuh_tempo_bg' => now()->toDateString(), 'allocations' => [['purchase_id' => $faktur->id, 'jumlah' => 60000]],
        ])->assertSessionHasNoErrors();
        $bg('BG-001');
        $bg1 = DebtPayment::where('no_bg', 'BG-001')->firstOrFail();
        $this->assertEquals(60000, (float) $faktur->fresh()->sisa_hutang); // belum cair
        $this->assertEquals(-60000, $this->saldo('2-1201'));               // hutang giro

        $this->actingAs($this->admin)->get('/pembelian/status-bg?status=Jatuh%20Tempo')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Pembelian/Hutang/StatusBg')->has('rows', 1));

        $this->actingAs($this->admin)->put('/pembelian/status-bg', ['updates' => [['id' => $bg1->id, 'status' => 'Batal', 'tgl_cair' => now()->toDateString()]]])
            ->assertSessionHasNoErrors();
        $this->assertSame('Batal', $bg1->fresh()->status);
        $this->assertEquals(0, $this->saldo('2-1201'));

        $bg('BG-002'); // alokasi 60.000 boleh lagi karena BG-001 batal
        $bg2 = DebtPayment::where('no_bg', 'BG-002')->firstOrFail();
        $this->actingAs($this->admin)->put('/pembelian/status-bg', ['updates' => [['id' => $bg2->id, 'status' => 'Cair', 'tgl_cair' => now()->toDateString()]]])
            ->assertSessionHasNoErrors();
        $this->assertSame('Lunas', $faktur->fresh()->status_bayar);
        $this->assertTrue(Journal::where('source_type', JournalPostingService::SRC_DEBT_PAYMENT)->where('source_id', $bg2->id)->where('tahap', 'BG_CAIR')->exists());

        // akhir: hutang & hutang giro nol; kas -90.000; bank -60.000
        $this->assertEquals(0, $this->saldo('2-1101'));
        $this->assertEquals(0, $this->saldo('2-1201'));
        $this->assertEquals(-90000, $this->saldo('1-1101'));
        $this->assertEquals(-60000, $this->saldo('1-1201'));
        $this->assertLedgerBalanced();

        // status yang sudah final tidak bisa diubah lagi
        $this->actingAs($this->admin)->put('/pembelian/status-bg', ['updates' => [['id' => $bg2->id, 'status' => 'Tolak']]])->assertSessionHasErrors('status');
    }

    public function test_item_detail_and_update_selling_price_from_purchase_form(): void
    {
        $this->beli();
        $this->actingAs($this->admin)->getJson("/pembelian/lookup/item/{$this->item->id}/detail")->assertOk()
            ->assertJsonPath('item.kode', 'BRG-01')
            ->assertJsonPath('stok.0.gudang', 'GD');
        $this->actingAs($this->admin)->putJson("/pembelian/lookup/item/{$this->item->id}/harga-jual", ['harga_jual' => 12500])->assertOk();
        $this->assertEquals(12500, (float) $this->item->fresh()->harga_jual_default);
        $this->assertEquals(25, (float) $this->item->fresh()->margin_persen); // HPP 10.000
    }
}
