<?php

namespace Tests\Feature;

use App\Models\{Account, Bank, Item, Journal, JournalLine, Purchase, Supplier, Unit, Warehouse};
use App\Services\JournalPostingService;
use App\Services\PurchasingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Lapisan jurnal: bagan akun default, JournalPostingService, dan posting otomatis
 * dari faktur pembelian, retur pembelian, pembayaran hutang, serta status BG/Cek.
 */
class JournalPostingTest extends TestCase
{
    use RefreshDatabase;

    private PurchasingService $svc;
    private JournalPostingService $journal;
    private Supplier $supplier;
    private Warehouse $wh;
    private Item $item;
    private Unit $pcs;
    private Unit $dus;

    protected function setUp(): void
    {
        parent::setUp();
        $this->svc = app(PurchasingService::class);
        $this->journal = app(JournalPostingService::class);
        $this->supplier = Supplier::forceCreate(['kode' => 'S01', 'nama' => 'Supplier Satu']);
        $this->wh = Warehouse::forceCreate(['kode' => 'UTM', 'fungsi' => 'Toko Utama']);
        $this->pcs = Unit::forceCreate(['kode' => 'PCS', 'keterangan' => 'PCS']);
        $this->dus = Unit::forceCreate(['kode' => 'DUS', 'keterangan' => 'DUS']);
        $this->item = Item::forceCreate(['kode' => 'A001', 'nama' => 'Item A', 'base_unit_id' => $this->pcs->id, 'warehouse_id' => $this->wh->id, 'harga_pokok' => 0, 'is_serial' => false]);
        DB::table('item_units')->insert(['item_id' => $this->item->id, 'unit_id' => $this->dus->id, 'konversi' => 12]);
    }

    private function buy(array $over = [], ?array $lines = null): Purchase
    {
        return $this->svc->createPurchase($over + [
            'tanggal' => '2026-12-10', 'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->wh->id, 'cara_bayar' => 'KREDIT', 'tempo_hari' => 10,
            'lines' => $lines ?? [['item_id' => $this->item->id, 'unit_id' => $this->dus->id, 'qty' => 2, 'harga' => 120000, 'diskon' => '10+5']],
        ]);
    }

    /** Saldo akun (debit - kredit) dari seluruh jurnal. */
    private function saldo(string $kode): float
    {
        return round((float) JournalLine::where('account_kode', $kode)->sum('debit') - (float) JournalLine::where('account_kode', $kode)->sum('kredit'), 2);
    }

    private function lines(string $sourceType, int $id, string $tahap = 'POSTING'): array
    {
        $j = Journal::where('source_type', $sourceType)->where('source_id', $id)->where('tahap', $tahap)->firstOrFail();

        return $j->lines->mapWithKeys(fn ($l) => [$l->account_kode => round($l->debit - $l->kredit, 2)])->all();
    }

    private function assertLedgerBalanced(): void
    {
        $this->assertEqualsWithDelta((float) JournalLine::sum('debit'), (float) JournalLine::sum('kredit'), 0.001);
        foreach (Journal::with('lines')->get() as $j) {
            $this->assertEqualsWithDelta($j->lines->sum('debit'), $j->lines->sum('kredit'), 0.001, "Jurnal {$j->no_transaksi} tidak seimbang");
        }
    }

    public function test_default_chart_of_accounts_is_seeded(): void
    {
        foreach (['1-1101', '1-1201', '1-1301', '1-1401', '1-1501', '2-1101', '2-1201', '5-1100', '6-9001'] as $kode) {
            $this->assertTrue(Account::where('kode', $kode)->exists(), "Akun {$kode} belum ada");
        }
        $this->assertSame('2-1101', $this->journal->account('hutang_usaha'));
    }

    public function test_credit_purchase_posts_inventory_tax_cost_and_payable(): void
    {
        // subtotal 205.200, potongan 5.200 -> 200.000, PPN 11% = 22.000, biaya lain 1.000, total 223.000
        $p = $this->buy(['potongan' => 5200, 'pajak_persen' => 11, 'biaya_lain' => 1000]);
        $this->assertEquals(223000, (float) $p->total);

        $l = $this->lines(JournalPostingService::SRC_PURCHASE, $p->id);
        $this->assertEquals(200000, $l['1-1301']);
        $this->assertEquals(22000, $l['1-1501']);
        $this->assertEquals(1000, $l['6-1101']);
        $this->assertEquals(-223000, $l['2-1101']);
        $this->assertSame(1, Journal::count(), 'Pembelian kredit tidak boleh membuat jurnal kas');
        $this->assertSame($this->supplier->id, JournalLine::where('account_kode', '2-1101')->value('supplier_id'));
        $this->assertLedgerBalanced();
    }

    public function test_invoice_discount_is_allocated_across_lines(): void
    {
        $jasa = Item::forceCreate(['kode' => 'J001', 'nama' => 'Ongkos Pasang', 'tipe' => 'jasa', 'base_unit_id' => $this->pcs->id, 'warehouse_id' => $this->wh->id, 'harga_pokok' => 0, 'is_serial' => false]);
        $p = $this->buy(['potongan' => 1000], [
            ['item_id' => $this->item->id, 'unit_id' => $this->pcs->id, 'qty' => 3, 'harga' => 1000],
            ['item_id' => $jasa->id, 'unit_id' => $this->pcs->id, 'qty' => 1, 'harga' => 1000],
        ]);
        $l = $this->lines(JournalPostingService::SRC_PURCHASE, $p->id);
        $this->assertEquals(2250, $l['1-1301']); // 3.000 - 750
        $this->assertEquals(750, $l['6-9001']);  // 1.000 - 250, jasa -> beban
        $this->assertEquals(-3000, $l['2-1101']);
        $this->assertLedgerBalanced();
    }

    public function test_cash_purchase_posts_purchase_and_payment_and_clears_payable(): void
    {
        $p = $this->buy(['cara_bayar' => 'TUNAI']);
        $this->assertSame(2, Journal::count());
        $this->assertEquals(0, $this->saldo('2-1101'));
        $this->assertEquals(-(float) $p->total, $this->saldo('1-1101'));
        $this->assertEquals((float) $p->total, $this->saldo('1-1301'));
        $this->assertLedgerBalanced();
    }

    public function test_transfer_uses_bank_account_when_set(): void
    {
        Account::forceCreate(['kode' => '1-1202', 'nama' => 'Bank BCA', 'kelompok' => 'ASET', 'saldo_normal' => 'D', 'parent_kode' => '1-1000']);
        $bank = Bank::forceCreate(['kode' => 'BCA', 'nama_bank' => 'BCA', 'account_kode' => '1-1202']);
        $p = $this->buy(['cara_bayar' => 'TRANSFER', 'bank_id' => $bank->id]);
        $this->assertEquals(-(float) $p->total, $this->saldo('1-1202'));
        $this->assertEquals(0, $this->saldo('1-1201'));
    }

    public function test_partial_debt_payment_journal(): void
    {
        $p = $this->buy();
        $pay = $this->svc->makePayment(['tanggal' => '2026-12-11', 'supplier_id' => $this->supplier->id, 'cara_bayar' => 'TUNAI',
            'allocations' => [['purchase_id' => $p->id, 'jumlah' => 50000]]]);
        $l = $this->lines(JournalPostingService::SRC_DEBT_PAYMENT, $pay->id);
        $this->assertEquals(50000, $l['2-1101']);
        $this->assertEquals(-50000, $l['1-1101']);
        $this->assertEquals(-((float) $p->total - 50000), $this->saldo('2-1101'));

        $this->svc->deletePayment($pay);
        $this->assertFalse(Journal::where('source_type', JournalPostingService::SRC_DEBT_PAYMENT)->exists());
        $this->assertLedgerBalanced();
    }

    public function test_bg_cek_issue_then_cair(): void
    {
        $bank = Bank::forceCreate(['kode' => 'BCA', 'nama_bank' => 'BCA']);
        $p = $this->buy();
        $pay = $this->svc->makePayment(['tanggal' => '2026-12-11', 'supplier_id' => $this->supplier->id, 'cara_bayar' => 'BG_CEK',
            'bank_id' => $bank->id, 'no_bg' => 'BG-001', 'tgl_jatuh_tempo_bg' => '2026-12-20',
            'allocations' => [['purchase_id' => $p->id, 'jumlah' => (float) $p->total]]]);

        $this->assertEquals(-(float) $p->total, $this->saldo('2-1201')); // hutang giro terbentuk
        $this->assertEquals(0, $this->saldo('1-1201'));                  // bank belum berkurang

        $this->svc->setBgStatus($pay, 'Cair', '2026-12-20');
        $cair = Journal::where('source_id', $pay->id)->where('tahap', 'BG_CAIR')->firstOrFail();
        $this->assertSame('2026-12-20', $cair->tanggal->toDateString());
        $this->assertEquals(0, $this->saldo('2-1201'));
        $this->assertEquals(0, $this->saldo('2-1101'));
        $this->assertEquals(-(float) $p->total, $this->saldo('1-1201'));
        $this->assertLedgerBalanced();
    }

    public function test_bg_cek_tolak_restores_payable(): void
    {
        $bank = Bank::forceCreate(['kode' => 'BCA', 'nama_bank' => 'BCA']);
        $p = $this->buy();
        $pay = $this->svc->makePayment(['tanggal' => '2026-12-11', 'supplier_id' => $this->supplier->id, 'cara_bayar' => 'BG_CEK',
            'bank_id' => $bank->id, 'no_bg' => 'BG-002', 'allocations' => [['purchase_id' => $p->id, 'jumlah' => 10000]]]);
        $this->svc->setBgStatus($pay, 'Tolak', '2026-12-15');

        $this->assertTrue(Journal::where('source_id', $pay->id)->where('tahap', 'BG_TOLAK')->exists());
        $this->assertEquals(0, $this->saldo('2-1201'));
        $this->assertEquals(-(float) $p->total, $this->saldo('2-1101'));
        $this->assertEquals(0, $this->saldo('1-1201'));
        $this->assertLedgerBalanced();
    }

    public function test_purchase_return_journal_and_removal(): void
    {
        $p = $this->buy();
        $ret = $this->svc->createReturn(['tanggal' => '2026-12-12', 'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->wh->id,
            'purchase_id' => $p->id,
            'lines' => [['item_id' => $this->item->id, 'unit_id' => $this->dus->id, 'qty' => 1, 'harga' => 120000, 'diskon' => '10+5']]]);
        $l = $this->lines(JournalPostingService::SRC_PURCHASE_RETURN, $ret->id);
        $this->assertEquals(102600, $l['2-1101']);
        $this->assertEquals(-102600, $l['1-1301']);
        $this->assertLedgerBalanced();

        $this->svc->deleteReturn($ret);
        $this->assertFalse(Journal::where('source_type', JournalPostingService::SRC_PURCHASE_RETURN)->exists());
    }

    public function test_purchase_return_with_potongan_pajak_dan_biaya_lain_seimbang(): void
    {
        $p = $this->buy();
        $ret = $this->svc->createReturn(['tanggal' => '2026-12-12', 'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->wh->id,
            'purchase_id' => $p->id, 'potongan' => 2600, 'pajak_persen' => 10, 'biaya_lain' => 1000,
            'lines' => [['item_id' => $this->item->id, 'unit_id' => $this->dus->id, 'qty' => 1, 'harga' => 120000, 'diskon' => '10+5']]]);
        // sub 102.600 - potongan 2.600 = 100.000; pajak 10.000; biaya 1.000 => 111.000
        $this->assertEquals(111000, (float) $ret->total);
        $l = $this->lines(JournalPostingService::SRC_PURCHASE_RETURN, $ret->id);
        $this->assertEquals(-100000, $l['1-1301']);
        $this->assertEquals(-10000, $l['1-1501']);
        $this->assertEquals(-1000, $l['6-1101']);
        $this->assertLedgerBalanced();

        $this->svc->deleteReturn($ret);
        $this->assertFalse(Journal::where('source_type', JournalPostingService::SRC_PURCHASE_RETURN)->exists());
    }

    public function test_update_and_delete_purchase_keep_journals_in_sync(): void
    {
        $p = $this->buy(['cara_bayar' => 'TUNAI']);
        $p2 = $this->svc->updatePurchase($p, [
            'tanggal' => '2026-12-10', 'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->wh->id, 'cara_bayar' => 'KREDIT',
            'lines' => [['item_id' => $this->item->id, 'unit_id' => $this->pcs->id, 'qty' => 5, 'harga' => 1000]],
        ]);
        $this->assertSame(1, Journal::count());
        $this->assertEquals(-5000, $this->saldo('2-1101'));
        $this->assertEquals(0, $this->saldo('1-1101'));

        $this->svc->deletePurchase($p2);
        $this->assertSame(0, Journal::count());
        $this->assertSame(0, JournalLine::count());
    }

    public function test_unbalanced_or_unknown_account_is_rejected(): void
    {
        $hdr = ['no_transaksi' => 'X1', 'tanggal' => '2026-12-10', 'jenis' => 'TEST', 'source_type' => 'test', 'source_id' => 1];

        try {
            $this->journal->post($hdr, [['akun' => '1-1101', 'debit' => 100], ['akun' => '2-1101', 'kredit' => 90]]);
            $this->fail('Jurnal tidak seimbang harus ditolak');
        } catch (ValidationException) {
        }
        try {
            $this->journal->post($hdr, [['akun' => '9-9999', 'debit' => 100], ['akun' => '2-1101', 'kredit' => 100]]);
            $this->fail('Akun tidak dikenal harus ditolak');
        } catch (ValidationException) {
        }
        try {
            $this->journal->post($hdr, [['akun' => '1-1000', 'debit' => 100], ['akun' => '2-1101', 'kredit' => 100]]);
            $this->fail('Akun header tidak boleh diposting');
        } catch (ValidationException) {
        }
        $this->assertSame(0, Journal::count());
    }
}
