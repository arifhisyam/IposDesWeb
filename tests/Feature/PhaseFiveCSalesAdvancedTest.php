<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Item;
use App\Models\ItemSerial;
use App\Models\JournalLine;
use App\Models\ReceivablePayment;
use App\Models\Sale;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\SalesService;
use App\Services\StockMovementService;
use Database\Seeders\MasterPendukungSeeder;
use Database\Seeders\MasterRelasiSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Fase 5C - Penjualan lanjutan: Retur Penjualan, Pembayaran Piutang, Status BG/Cek, Export CSV Faktur Pajak.
 */
class PhaseFiveCSalesAdvancedTest extends TestCase
{
    use RefreshDatabase;

    private SalesService $svc;
    private StockMovementService $stock;
    private User $admin;
    private Warehouse $wh;
    private Unit $pcs;
    private Customer $cust;
    private Item $a;
    private Item $sn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RbacSeeder::class, MasterPendukungSeeder::class, MasterRelasiSeeder::class]);
        $this->svc = app(SalesService::class);
        $this->stock = app(StockMovementService::class);
        $this->admin = User::where('username', 'admin')->firstOrFail();
        $this->wh = Warehouse::where('kode', 'UTM')->firstOrFail();
        $this->pcs = Unit::where('kode', 'PCS')->firstOrFail();
        $this->cust = Customer::create(['kode' => 'C-5C', 'nama' => 'Toko Lima C', 'npwp' => '01.234.567.8-901.000', 'alamat' => 'Jl. Pajak 1', 'is_active' => true]);

        $base = ['tipe' => 'barang', 'base_unit_id' => $this->pcs->id, 'warehouse_id' => $this->wh->id, 'is_active' => true];
        $this->a = Item::create($base + ['kode' => 'A-5C', 'nama' => 'Pulpen', 'stok_awal' => 50, 'harga_pokok' => 6000, 'harga_jual_default' => 10000]);
        $this->sn = Item::create($base + ['kode' => 'S-5C', 'nama' => 'Printer', 'stok_awal' => 2, 'harga_pokok' => 700000, 'harga_jual_default' => 1000000, 'is_serial' => true]);
        foreach (['SN-1', 'SN-2'] as $s) {
            ItemSerial::create(['item_id' => $this->sn->id, 'warehouse_id' => $this->wh->id, 'serial_number' => $s, 'status' => 'available']);
        }
    }

    private function saldo(string $kode): float
    {
        return round((float) JournalLine::where('account_kode', $kode)->sum('debit') - (float) JournalLine::where('account_kode', $kode)->sum('kredit'), 2);
    }

    private function sale(string $cara = 'KREDIT', array $over = []): Sale
    {
        return $this->svc->createSale($over + [
            'tanggal' => '2026-12-11', 'customer_id' => $this->cust->id, 'warehouse_id' => $this->wh->id,
            'cara_bayar' => $cara, 'tempo_hari' => 30, 'pajak_persen' => 11, 'no_faktur_pajak' => '010.000-26.00000001',
            'lines' => [['item_id' => $this->a->id, 'unit_id' => $this->pcs->id, 'qty' => 10, 'harga' => 10000]],
        ], $this->admin->id);
    }

    public function test_return_from_credit_sale_cuts_receivable_and_restores_stock_with_hpp_journal(): void
    {
        $sale = $this->sale(); // 100.000 + PPN 11% = 111.000 piutang
        $this->assertEquals(111000, (float) $sale->sisa_piutang);
        $before = $this->stock->onHand($this->a->id, $this->wh->id);

        $saleItem = $sale->items()->first();
        $ret = $this->svc->createReturn([
            'tanggal' => '2026-12-12', 'customer_id' => $this->cust->id, 'warehouse_id' => $this->wh->id, 'sale_id' => $sale->id,
            'lines' => [['item_id' => $this->a->id, 'unit_id' => $this->pcs->id, 'qty' => 4, 'harga' => 10000, 'ref_id' => $saleItem->id]],
        ], $this->admin->id);

        $this->assertEquals(40000, (float) $ret->total);
        $this->assertEquals($before + 4, $this->stock->onHand($this->a->id, $this->wh->id));
        $this->assertEquals(4, (float) $saleItem->fresh()->qty_retur_base);

        $sale->refresh();
        $this->assertEquals(40000, (float) $sale->retur_total);
        $this->assertEquals(71000, (float) $sale->sisa_piutang);

        // jurnal retur: Cr Piutang 40.000, Dr Retur Penjualan 40.000, Dr Persediaan / Cr HPP 4 x 6.000
        $this->assertEquals(40000, $this->saldo('4-1200'));
        $jr = \App\Models\Journal::where('jenis', 'RETUR_JUAL')->firstOrFail();
        $this->assertEquals((float) $jr->lines->sum('debit'), (float) $jr->lines->sum('kredit'));
        $this->assertEquals(24000, (float) $jr->lines->where('account_kode', '5-1100')->sum('kredit'));
        $this->assertEquals(40000, (float) $jr->lines->where('account_kode', '1-1601')->sum('kredit'));
        $this->assertEquals(0, (float) $jr->lines->where('account_kode', '1-1101')->sum('kredit'));

        // melebihi sisa yang bisa diretur ditolak
        try {
            $this->svc->createReturn([
                'tanggal' => '2026-12-12', 'customer_id' => $this->cust->id, 'warehouse_id' => $this->wh->id, 'sale_id' => $sale->id,
                'lines' => [['item_id' => $this->a->id, 'unit_id' => $this->pcs->id, 'qty' => 7, 'harga' => 10000, 'ref_id' => $saleItem->id]],
            ], $this->admin->id);
            $this->fail('Retur melebihi qty faktur seharusnya ditolak.');
        } catch (ValidationException) {
            $this->assertEquals(4, (float) $saleItem->fresh()->qty_retur_base);
        }

        // hapus retur mengembalikan semuanya
        $this->svc->deleteReturn($ret);
        $this->assertEquals($before, $this->stock->onHand($this->a->id, $this->wh->id));
        $this->assertEquals(111000, (float) $sale->fresh()->sisa_piutang);
        $this->assertEquals(0, $this->saldo('4-1200'));
    }

    public function test_return_from_paid_cash_sale_refunds_via_chosen_account_and_restores_serial(): void
    {
        $sale = $this->sale('TUNAI', [
            'pajak_persen' => 0,
            'lines' => [['item_id' => $this->sn->id, 'unit_id' => $this->pcs->id, 'qty' => 1, 'harga' => 1000000, 'serials' => ['SN-1']]],
        ]);
        $this->assertSame('sold', ItemSerial::where('serial_number', 'SN-1')->value('status'));
        $kasSebelum = $this->saldo('1-1101');

        $ret = $this->svc->createReturn([
            'tanggal' => '2026-12-12', 'customer_id' => $this->cust->id, 'warehouse_id' => $this->wh->id, 'sale_id' => $sale->id,
            'cara_refund' => 'TRANSFER',
            'lines' => [['item_id' => $this->sn->id, 'unit_id' => $this->pcs->id, 'qty' => 1, 'harga' => 1000000, 'ref_id' => $sale->items()->first()->id, 'serials' => ['SN-1']]],
        ], $this->admin->id);

        $this->assertSame('available', ItemSerial::where('serial_number', 'SN-1')->value('status'));
        $this->assertEquals(0, (float) $sale->fresh()->sisa_piutang);
        // seluruh retur dikembalikan uang lewat rekening Bank (bukan Kas)
        $this->assertEquals($kasSebelum, $this->saldo('1-1101'));
        $this->assertEquals(-1000000, $this->saldo('1-1201'));
        $this->assertEquals(700000, (float) \App\Models\Journal::where('jenis', 'RETUR_JUAL')->firstOrFail()->lines->where('account_kode', '5-1100')->sum('kredit'));

        $this->svc->deleteReturn($ret);
        $this->assertSame('sold', ItemSerial::where('serial_number', 'SN-1')->value('status'));
        $this->assertEquals(0, $this->saldo('1-1201'));
    }

    public function test_receivable_payment_partial_full_and_journal_for_cash_and_bank(): void
    {
        $sale = $this->sale(); // 111.000

        $p1 = $this->svc->makePayment([
            'tanggal' => '2026-12-12', 'customer_id' => $this->cust->id, 'cara_bayar' => 'TUNAI',
            'allocations' => [['sale_id' => $sale->id, 'jumlah' => 50000]],
        ], $this->admin->id);
        $this->assertSame('Lunas', $p1->status);
        $this->assertEquals(61000, (float) $sale->fresh()->sisa_piutang);
        $this->assertSame('Piutang', $sale->fresh()->status_bayar);
        $this->assertEquals(50000, $this->saldo('1-1101'));
        $this->assertEquals(61000, $this->saldo('1-1601'));
        $this->assertEquals(61000, (float) $this->cust->fresh()->saldo_piutang);

        // lebih dari sisa ditolak
        try {
            $this->svc->makePayment([
                'tanggal' => '2026-12-12', 'customer_id' => $this->cust->id, 'cara_bayar' => 'TUNAI',
                'allocations' => [['sale_id' => $sale->id, 'jumlah' => 61001]],
            ]);
            $this->fail('Pembayaran melebihi sisa piutang seharusnya ditolak.');
        } catch (ValidationException) {
            $this->assertEquals(61000, (float) $sale->fresh()->sisa_piutang);
        }

        $p2 = $this->svc->makePayment([
            'tanggal' => '2026-12-13', 'customer_id' => $this->cust->id, 'cara_bayar' => 'TRANSFER',
            'allocations' => [['sale_id' => $sale->id, 'jumlah' => 61000]],
        ], $this->admin->id);
        $sale->refresh();
        $this->assertSame('Lunas', $sale->status_bayar);
        $this->assertEquals(0, (float) $sale->sisa_piutang);
        $this->assertEquals(61000, $this->saldo('1-1201'));
        $this->assertEquals(0, $this->saldo('1-1601'));

        // hapus pembayaran mengembalikan piutang
        $this->svc->deletePayment($p2);
        $this->assertEquals(61000, (float) $sale->fresh()->sisa_piutang);
        $this->assertEquals(0, $this->saldo('1-1201'));
    }

    public function test_bg_cek_receivable_lifecycle_pending_cair_and_tolak(): void
    {
        $sale = $this->sale();

        // BG diterima: piutang tidak berkurang sebelum cair di laporan Pending; jurnal Dr Piutang Giro / Cr Piutang
        $bg = $this->svc->makePayment([
            'tanggal' => '2026-12-12', 'customer_id' => $this->cust->id, 'cara_bayar' => 'BG_CEK',
            'no_bg' => 'BG-001', 'tgl_jatuh_tempo_bg' => '2026-12-20',
            'allocations' => [['sale_id' => $sale->id, 'jumlah' => 111000]],
        ], $this->admin->id);
        $this->assertSame('Pending', $bg->status);
        $this->assertSame('Pending', $sale->fresh()->status_bayar);
        $this->assertEquals(111000, $this->saldo('1-1701'));
        $this->assertEquals(0, $this->saldo('1-1601'));

        // Cair: Dr Bank / Cr Piutang Giro
        $this->svc->setBgStatus($bg, 'Cair', '2026-12-21');
        $this->assertSame('Lunas', $sale->fresh()->status_bayar);
        $this->assertEquals(0, $this->saldo('1-1701'));
        $this->assertEquals(111000, $this->saldo('1-1201'));
        $this->assertSame('2026-12-21', $bg->fresh()->tgl_cair->toDateString());

        // yang sudah cair tidak bisa diproses/diubah/dihapus lagi
        foreach ([fn () => $this->svc->setBgStatus($bg, 'Tolak'), fn () => $this->svc->deletePayment($bg)] as $try) {
            try {
                $try();
                $this->fail('Seharusnya ditolak.');
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }

        // BG kedua ditolak: piutang hidup kembali
        $sale2 = $this->sale();
        $bg2 = $this->svc->makePayment([
            'tanggal' => '2026-12-12', 'customer_id' => $this->cust->id, 'cara_bayar' => 'BG_CEK',
            'no_bg' => 'BG-002', 'tgl_jatuh_tempo_bg' => '2026-12-25',
            'allocations' => [['sale_id' => $sale2->id, 'jumlah' => 111000]],
        ], $this->admin->id);
        $this->svc->setBgStatus($bg2, 'Tolak');
        $this->assertSame('Tolak', $bg2->fresh()->status);
        $this->assertSame('Piutang', $sale2->fresh()->status_bayar);
        $this->assertEquals(111000, (float) $sale2->fresh()->sisa_piutang);
        $this->assertEquals(111000, $this->saldo('1-1601'));
        $this->assertEquals(0, $this->saldo('1-1701'));
    }

    public function test_bg_status_page_marks_due_bg_as_jatuh_tempo_and_update_endpoint_works(): void
    {
        $sale = $this->sale();
        $due = $this->svc->makePayment([
            'tanggal' => '2026-12-01', 'customer_id' => $this->cust->id, 'cara_bayar' => 'BG_CEK',
            'no_bg' => 'BG-DUE', 'tgl_jatuh_tempo_bg' => '2000-01-01',
            'allocations' => [['sale_id' => $sale->id, 'jumlah' => 50000]],
        ], $this->admin->id);
        $this->svc->makePayment([
            'tanggal' => '2026-12-01', 'customer_id' => $this->cust->id, 'cara_bayar' => 'BG_CEK',
            'no_bg' => 'BG-FUT', 'tgl_jatuh_tempo_bg' => '2999-01-01',
            'allocations' => [['sale_id' => $sale->id, 'jumlah' => 10000]],
        ], $this->admin->id);

        $this->actingAs($this->admin)->get('/penjualan/status-bg?status=Jatuh Tempo')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Penjualan/Piutang/StatusBg')
                ->has('rows', 1)->where('rows.0.no_bg', 'BG-DUE')->where('rows.0.status_tampil', 'Jatuh Tempo'));

        $this->actingAs($this->admin)->put("/penjualan/status-bg/{$due->id}", ['status' => 'Cair', 'tgl_cair' => '2026-12-12'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Cair', $due->fresh()->status);
        $this->assertEquals(2, ReceivablePayment::where('cara_bayar', 'BG_CEK')->count());
    }

    public function test_return_and_payment_pages_work_through_http(): void
    {
        $sale = $this->sale();

        $this->actingAs($this->admin)->post('/penjualan/retur', [
            'tanggal' => '2026-12-12', 'customer_id' => $this->cust->id, 'warehouse_id' => $this->wh->id, 'sale_id' => $sale->id,
            'cara_refund' => 'TUNAI',
            'lines' => [['item_id' => $this->a->id, 'unit_id' => $this->pcs->id, 'qty' => 1, 'harga' => 10000, 'ref_id' => $sale->items()->first()->id]],
        ])->assertSessionHasNoErrors();
        $this->assertEquals(10000, (float) $sale->fresh()->retur_total);

        $this->actingAs($this->admin)->get('/penjualan/retur?hari=0')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Penjualan/Retur/Index')->has('rows', 1));

        $this->actingAs($this->admin)->post('/penjualan/piutang', [
            'tanggal' => '2026-12-12', 'customer_id' => $this->cust->id, 'cara_bayar' => 'TUNAI',
            'allocations' => [['sale_id' => $sale->id, 'jumlah' => 21000]],
        ])->assertSessionHasNoErrors();
        $this->assertEquals(80000, (float) $sale->fresh()->sisa_piutang);

        $this->actingAs($this->admin)->get('/penjualan/piutang?hari=0')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Penjualan/Piutang/Index')->has('rows', 1));

        $this->actingAs($this->admin)->get('/penjualan/lookup/faktur?customer_id='.$this->cust->id.'&piutang=1')
            ->assertOk()->assertJsonPath('0.no_transaksi', $sale->no_transaksi);
    }

    public function test_tax_xml_export_berisi_faktur_kena_pajak_dengan_identitas_pembeli(): void
    {
        $taxed = $this->sale();
        $this->sale('KREDIT', ['pajak_persen' => 0, 'no_faktur_pajak' => null]);
        $this->cust->update(['nik' => '3171000000000001', 'dokumen_pembeli' => 'National ID', 'nitku' => '0123456789012345000000']);

        $res = $this->actingAs($this->admin)->get('/penjualan/faktur-pajak/xml?dari=2026-12-01&sampai=2026-12-31&kena_pajak_only=1');
        $res->assertOk();
        $this->assertStringContainsString('application/xml', $res->headers->get('content-type'));
        $xml = simplexml_load_string($res->streamedContent());
        $this->assertNotFalse($xml);
        $this->assertCount(1, $xml->ListOfTaxInvoice->TaxInvoice);
        $inv = $xml->ListOfTaxInvoice->TaxInvoice[0];
        $this->assertSame($taxed->no_transaksi, (string) $inv->RefDesc);
        $this->assertSame('National ID', (string) $inv->BuyerDocument);
        $this->assertSame('3171000000000001', (string) $inv->BuyerDocumentNumber);
        $this->assertSame('0123456789012345000000', (string) $inv->BuyerIDTKU);
        $this->assertSame('100000', (string) $inv->ListOfGoodService->GoodService[0]->TaxBase);
        $this->assertSame('11000', (string) $inv->ListOfGoodService->GoodService[0]->VAT);
    }

    public function test_tax_csv_export_uses_efaktur_format_and_filters(): void
    {
        $taxed = $this->sale();
        $this->sale('KREDIT', ['pajak_persen' => 0, 'no_faktur_pajak' => null]); // tanpa pajak

        $res = $this->actingAs($this->admin)->get('/penjualan/faktur-pajak/csv?dari=2026-12-01&sampai=2026-12-31&kena_pajak_only=1');
        $res->assertOk();
        $this->assertStringContainsString('text/csv', $res->headers->get('content-type'));
        $this->assertStringContainsString('attachment', $res->headers->get('content-disposition'));
        $csv = $res->streamedContent();
        $lines = array_values(array_filter(explode("\r\n", $csv)));

        $this->assertStringStartsWith('"FK","KD_JENIS_TRANSAKSI","FG_PENGGANTI","NOMOR_FAKTUR"', $lines[0]);
        $this->assertStringStartsWith('"LT","NPWP","NAMA"', $lines[1]);
        $this->assertStringStartsWith('"OF","KODE_OBJEK","NAMA"', $lines[2]);
        $this->assertCount(5, $lines); // 3 header + 1 FK + 1 OF (hanya faktur kena pajak)

        $fk = str_getcsv($lines[3]);
        $this->assertSame('FK', $fk[0]);
        $this->assertSame('0100002600000001', $fk[3]);
        $this->assertSame('12', $fk[4]);
        $this->assertSame('2026', $fk[5]);
        $this->assertSame('11/12/2026', $fk[6]);
        $this->assertSame('012345678901000', $fk[7]);
        $this->assertSame('100000', $fk[10]);
        $this->assertSame('11000', $fk[11]);
        $this->assertSame($taxed->no_transaksi, $fk[18]);

        $of = str_getcsv($lines[4]);
        $this->assertSame(['OF', 'A-5C', 'Pulpen', '10000', '10', '100000', '0', '100000', '11000', '0', '0'], $of);

        // semua data (tidak hanya kena pajak) + pembulatan 2 desimal
        $all = $this->actingAs($this->admin)->get('/penjualan/faktur-pajak/csv?dari=2026-12-01&sampai=2026-12-31&kena_pajak_only=0&pembulatan=2')->streamedContent();
        $this->assertSame(2, substr_count($all, '"FK","01"'));
        $this->assertStringContainsString('"100000.00","11000.00"', $all);

        // di luar periode => tanpa baris data
        $none = $this->actingAs($this->admin)->get('/penjualan/faktur-pajak/csv?dari=2025-01-01&sampai=2025-01-31')->streamedContent();
        $this->assertCount(3, array_filter(explode("\r\n", $none)));

        // layar daftar
        $this->actingAs($this->admin)->get('/penjualan/faktur-pajak?dari=2026-12-01&sampai=2026-12-31')
            ->assertOk()->assertInertia(fn (Assert $p) => $p->component('Penjualan/FakturPajak')->has('rows', 1)->has('users')->has('customers'));
    }
}
