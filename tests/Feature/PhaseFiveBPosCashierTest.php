<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\CustomerPointTransaction;
use App\Models\EMoney;
use App\Models\Item;
use App\Models\ItemDiscount;
use App\Models\ItemPrice;
use App\Models\Journal;
use App\Models\JournalLine;
use App\Models\PointSetting;
use App\Models\PosHold;
use App\Models\Sale;
use App\Models\Salesperson;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\SalesService;
use App\Services\StockMovementService;
use Database\Seeders\MasterPendukungSeeder;
use Database\Seeders\MasterRelasiSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Fase 5B - Kasir POS: transaksi kasir (multi harga, multi diskon, 4 sales), split payment,
 * point pelanggan (earn, tukar diskon, tukar barang, ambil point), hold/recall dan customer display.
 */
class PhaseFiveBPosCashierTest extends TestCase
{
    use RefreshDatabase;

    private StockMovementService $stock;
    private User $kasir;
    private User $admin;
    private Warehouse $wh;
    private Unit $pcs;
    private Customer $member;
    private Customer $umum;
    private Bank $bank;
    private EMoney $emoney;
    /** @var array<string, Item> */
    private array $it = [];
    /** @var array<int, Salesperson> */
    private array $sp = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RbacSeeder::class, MasterPendukungSeeder::class, MasterRelasiSeeder::class]);
        $this->stock = app(StockMovementService::class);
        $this->kasir = User::where('username', 'kasir')->firstOrFail();
        $this->admin = User::where('username', 'admin')->firstOrFail();
        $this->wh = Warehouse::where('kode', 'UTM')->firstOrFail();
        $this->pcs = Unit::where('kode', 'PCS')->firstOrFail();
        $this->umum = Customer::where('kode', 'UMUM')->firstOrFail();

        $silver = CustomerGroup::where('kode', 'Silver')->firstOrFail();
        $this->member = Customer::create(['kode' => 'M-001', 'nama' => 'Member Setia', 'customer_group_id' => $silver->id, 'is_active' => true]);

        $this->bank = Bank::updateOrCreate(['kode' => 'BCA'], ['nama_bank' => 'Bank BCA', 'account_kode' => null]);
        $this->emoney = EMoney::updateOrCreate(['kode' => 'GOPAY'], ['keterangan' => 'GoPay', 'account_kode' => null]);

        $base = ['tipe' => 'barang', 'base_unit_id' => $this->pcs->id, 'warehouse_id' => $this->wh->id, 'is_active' => true];
        // A: grosir qty >= 10 = 9.000, komisi item 100
        $this->it['A'] = Item::create($base + ['kode' => 'A-001', 'barcode' => '899000000001', 'nama' => 'Pulpen', 'stok_awal' => 100,
            'harga_pokok' => 6000, 'harga_jual_default' => 10000, 'price_mode' => 'qty', 'komisi_sales' => 100]);
        ItemPrice::create(['item_id' => $this->it['A']->id, 'mode' => 'qty', 'min_qty' => 10, 'max_qty' => 0, 'harga_jual' => 9000]);
        // B: harga level 2 = 45.000 + diskon bertingkat grup Silver 10+5
        $this->it['B'] = Item::create($base + ['kode' => 'B-001', 'barcode' => '899000000002', 'nama' => 'Kalkulator', 'stok_awal' => 20,
            'harga_pokok' => 30000, 'harga_jual_default' => 50000, 'price_mode' => 'level']);
        ItemPrice::create(['item_id' => $this->it['B']->id, 'mode' => 'level', 'level_harga' => '2', 'harga_jual' => 45000]);
        ItemDiscount::create(['item_id' => $this->it['B']->id, 'customer_group_id' => $silver->id, 'pot_1' => 10, 'pot_2' => 5]);
        // G: hadiah tukar point (25 point per pcs)
        $this->it['G'] = Item::create($base + ['kode' => 'G-001', 'barcode' => '899000000003', 'nama' => 'Gantungan Kunci', 'stok_awal' => 10,
            'harga_pokok' => 2000, 'harga_jual_default' => 5000, 'price_mode' => 'single', 'poin_tukar' => 25, 'no_point' => true]);

        foreach ([[1, 'Sales Satu', 1], [2, 'Sales Dua', 0.5], [3, 'Sales Tiga', 0], [4, 'Sales Empat', 2], [5, 'Sales Lima', 0]] as [$n, $nama, $pct]) {
            $this->sp[$n] = Salesperson::create(['kode' => "SL-{$n}", 'nama' => $nama, 'komisi_persen' => $pct, 'is_active' => true]);
        }

        PointSetting::query()->update(['mode' => 'discount', 'nominal_per_point' => 10000, 'nilai_tukar_per_point' => 100,
            'tukar_dari' => null, 'tukar_sampai' => null, 'non_member_kode' => 'UMUM', 'non_member_dapat_point' => false]);
    }

    private function saldo(string $kode): float
    {
        $q = JournalLine::where('account_kode', $kode);

        return round((float) (clone $q)->sum('debit') - (float) (clone $q)->sum('kredit'), 2);
    }

    private function onHand(string $k): float
    {
        return $this->stock->onHand($this->it[$k]->id, $this->wh->id);
    }

    private function payload(array $over = []): array
    {
        return $over + [
            'tanggal' => '2026-12-11', 'customer_id' => $this->member->id, 'warehouse_id' => $this->wh->id,
            'lines' => [
                ['item_id' => $this->it['A']->id, 'unit_id' => $this->pcs->id, 'qty' => 12, 'harga' => 9000],       // 108.000
                ['item_id' => $this->it['B']->id, 'unit_id' => $this->pcs->id, 'qty' => 2, 'harga' => 45000, 'diskon' => '10+5'], // 76.950
            ],
        ];
    }

    private function assertJournalsBalanced(): void
    {
        foreach (Journal::all() as $j) {
            $this->assertEqualsWithDelta(
                (float) JournalLine::where('journal_id', $j->id)->sum('debit'),
                (float) JournalLine::where('journal_id', $j->id)->sum('kredit'),
                0.01,
                "Jurnal {$j->no_transaksi} tidak balance"
            );
        }
    }

    public function test_cashier_sale_cash_with_multi_discount_four_sales_stock_journal_points_and_receipt(): void
    {
        $this->actingAs($this->kasir)->get('/penjualan/kasir/terminal')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Penjualan/Kasir/Terminal')->has('customers')->has('banks')->has('eMoneys')->has('salespeople'));

        // Pencarian cepat / scan barcode: item + harga otomatis pelanggan + stok + poin_tukar
        $found = $this->actingAs($this->kasir)->getJson("/penjualan/lookup/item?q=899000000002&customer_id={$this->member->id}&warehouse_id={$this->wh->id}")
            ->assertOk()->json();
        $this->assertCount(1, $found);
        $this->assertEquals(45000, $found[0]['resolved_price']);
        $this->assertEquals('10+5', $found[0]['resolved_discount']);
        $this->assertEquals(20, $found[0]['stok']);

        $res = $this->actingAs($this->kasir)->post('/penjualan/kasir', $this->payload([
            'diskon_nota' => '5',
            'sales' => [
                ['salesperson_id' => $this->sp[1]->id, 'porsi_persen' => 40],
                ['salesperson_id' => $this->sp[2]->id, 'porsi_persen' => 30],
                ['salesperson_id' => $this->sp[3]->id, 'porsi_persen' => 20],
                ['salesperson_id' => $this->sp[4]->id, 'porsi_persen' => 10],
            ],
            'payments' => [['metode' => 'TUNAI', 'jumlah' => 200000]],
        ]));
        $res->assertSessionHasNoErrors();

        $sale = Sale::with('items', 'salesTeam', 'payments')->where('channel', 'KASIR')->firstOrFail();
        $res->assertRedirect(route('penjualan.kasir.receipt', ['sale' => $sale, 'auto' => 1]));

        // subtotal 184.950, diskon nota 5% = 9.247,50 -> total 175.702,50
        $this->assertEquals(184950, (float) $sale->subtotal);
        $this->assertEquals(9247.5, (float) $sale->potongan);
        $this->assertEquals(175702.5, (float) $sale->total);
        $this->assertEquals(200000, (float) $sale->bayar);
        $this->assertEquals(24297.5, (float) $sale->kembalian);
        $this->assertSame('TUNAI', $sale->cara_bayar);
        $this->assertSame('Lunas', $sale->status_bayar);
        $this->assertEquals(0, (float) $sale->sisa_piutang);
        $this->assertCount(4, $sale->salesTeam);
        $this->assertEquals(100.0, (float) $sale->salesTeam->sum('porsi_persen'));
        $this->assertSame($this->sp[1]->id, $sale->salesperson_id);

        // stok berkurang
        $this->assertEquals(88, $this->onHand('A'));
        $this->assertEquals(18, $this->onHand('B'));

        // point: (108.000 + 76.950) / 10.000 = 18 point
        $this->assertEquals(18, (float) $sale->point_earned);
        $this->assertEquals(18, (float) $this->member->fresh()->total_poin);

        // jurnal: kas masuk senilai tagihan (bukan uang yang diserahkan), piutang nol
        $this->assertEquals(175702.5, $this->saldo('1-1101'));
        $this->assertEquals(0.0, $this->saldo('1-1601'));
        $this->assertJournalsBalanced();

        // struk
        $this->actingAs($this->kasir)->get("/penjualan/kasir/{$sale->id}/struk?auto=1")->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Penjualan/Kasir/Receipt')->where('auto', true)
                ->where('doc.no_transaksi', $sale->no_transaksi)->has('doc.items', 2)->has('doc.payments', 1)
                ->where('doc.customer.total_poin', 18));

        // hapus transaksi mengembalikan stok & point
        app(SalesService::class)->deleteSale($sale);
        $this->assertEquals(100, $this->onHand('A'));
        $this->assertEquals(0, (float) $this->member->fresh()->total_poin);
    }

    public function test_split_payment_debit_emoney_and_cash_with_change(): void
    {
        // total 184.950 -> Debit 80.000 (bank) + E-Money 50.000 + Tunai 60.000 (butuh 54.950, kembalian 5.050)
        $this->actingAs($this->kasir)->post('/penjualan/kasir', $this->payload([
            'payments' => [
                ['metode' => 'DEBIT', 'jumlah' => 80000, 'bank_id' => $this->bank->id, 'no_ref' => '1234'],
                ['metode' => 'EMONEY', 'jumlah' => 50000, 'e_money_id' => $this->emoney->id],
                ['metode' => 'TUNAI', 'jumlah' => 60000],
            ],
        ]))->assertSessionHasNoErrors();

        $sale = Sale::with('payments')->where('channel', 'KASIR')->firstOrFail();
        $this->assertSame('SPLIT', $sale->cara_bayar);
        $this->assertEquals(190000, (float) $sale->bayar);
        $this->assertEquals(5050, (float) $sale->kembalian);
        $this->assertSame('Lunas', $sale->status_bayar);
        $this->assertEquals(184950, (float) $sale->terbayar);

        $this->assertCount(3, $sale->payments);
        $cash = $sale->payments->firstWhere('metode', 'TUNAI');
        $this->assertEquals(60000, (float) $cash->diterima);
        $this->assertEquals(54950, (float) $cash->jumlah);
        $this->assertEquals($this->bank->id, $sale->payments->firstWhere('metode', 'DEBIT')->bank_id);

        $this->assertEquals(54950, $this->saldo('1-1101'));  // kas
        $this->assertEquals(80000, $this->saldo('1-1201'));  // bank
        $this->assertEquals(50000, $this->saldo('1-1250'));  // e-money
        $this->assertEquals(0.0, $this->saldo('1-1601'));    // piutang lunas
        $this->assertJournalsBalanced();

        // hapus faktur -> semua pembayaran & jurnalnya hilang
        app(SalesService::class)->deleteSale($sale);
        $this->assertEquals(0.0, $this->saldo('1-1101'));
        $this->assertEquals(0.0, $this->saldo('1-1201'));
        $this->assertEquals(0.0, $this->saldo('1-1250'));
        $this->assertDatabaseCount('sale_payments', 0);
    }

    public function test_kasir_kredit_sebagian_menjadi_piutang_dan_ditolak_untuk_umum(): void
    {
        // total 184.950 -> tunai 100.000 + kredit 84.950 (piutang member)
        $this->actingAs($this->kasir)->post('/penjualan/kasir', $this->payload([
            'payments' => [['metode' => 'TUNAI', 'jumlah' => 100000]],
            'kredit' => 84950,
        ]))->assertSessionHasNoErrors();

        $sale = Sale::where('channel', 'KASIR')->firstOrFail();
        $this->assertEquals(84950, (float) $sale->sisa_piutang);
        $this->assertSame('Piutang', $sale->status_bayar);
        $this->assertEquals(84950, $this->saldo('1-1601'));
        $this->assertJournalsBalanced();

        // kredit tanpa tunai cukup tetap ditolak, dan pelanggan UMUM tidak boleh kredit
        $this->actingAs($this->kasir)->from('/penjualan/kasir/terminal')
            ->post('/penjualan/kasir', $this->payload(['customer_id' => $this->umum->id, 'payments' => [['metode' => 'TUNAI', 'jumlah' => 100000]], 'kredit' => 84950]))
            ->assertSessionHasErrors('payments');
        $this->actingAs($this->kasir)->from('/penjualan/kasir/terminal')
            ->post('/penjualan/kasir', $this->payload(['payments' => [['metode' => 'TUNAI', 'jumlah' => 50000]], 'kredit' => 84950]))
            ->assertSessionHasErrors('payments');
        $this->assertDatabaseCount('sales', 1);
    }

    public function test_split_payment_validation(): void
    {
        $post = fn (array $payments) => $this->actingAs($this->kasir)->from('/penjualan/kasir/terminal')
            ->post('/penjualan/kasir', $this->payload(['payments' => $payments]));

        $post([['metode' => 'TUNAI', 'jumlah' => 100000]])->assertSessionHasErrors('payments');                       // kurang
        $post([['metode' => 'DEBIT', 'jumlah' => 200000, 'bank_id' => $this->bank->id]])->assertSessionHasErrors('payments'); // non-tunai berlebih
        $post([['metode' => 'KREDIT', 'jumlah' => 184950]])->assertSessionHasErrors('payments');                       // tanpa bank
        $post([['metode' => 'EMONEY', 'jumlah' => 184950]])->assertSessionHasErrors('payments');                       // tanpa e-money
        $post([['metode' => 'BITCOIN', 'jumlah' => 184950]])->assertSessionHasErrors('payments.0.metode');
        $this->assertDatabaseCount('sales', 0);
        $this->assertEquals(100, $this->onHand('A'));
    }

    public function test_redeem_points_as_discount_at_payment(): void
    {
        $this->member->update(['total_poin' => 500]);
        $info = $this->actingAs($this->kasir)->getJson("/penjualan/kasir/point/{$this->member->id}")->assertOk()->json();
        $this->assertSame('discount', $info['mode']);
        $this->assertTrue($info['bisa_tukar']);
        $this->assertEquals(500, $info['saldo']);
        $this->assertEquals(100, $info['nilai_tukar']);

        // tukar 200 point x Rp100 = Rp20.000 diskon; total 184.950 -> 164.950
        $this->actingAs($this->kasir)->post('/penjualan/kasir', $this->payload([
            'tukar_poin' => 200,
            'payments' => [['metode' => 'TUNAI', 'jumlah' => 170000]],
        ]))->assertSessionHasNoErrors();

        $sale = Sale::where('channel', 'KASIR')->firstOrFail();
        $this->assertEquals(20000, (float) $sale->potongan);
        $this->assertEquals(164950, (float) $sale->total);
        $this->assertEquals(200, (float) $sale->point_redeemed);
        $this->assertEquals(20000, (float) $sale->point_redeem_value);
        $this->assertEquals(5050, (float) $sale->kembalian);
        // bagian yang dibayar point tidak ikut dapat point: (184.950 - 20.000) / 10.000 = 16
        $this->assertEquals(16, (float) $sale->point_earned);
        $this->assertEquals(500 - 200 + 16, (float) $this->member->fresh()->total_poin);

        $redeem = CustomerPointTransaction::where('sale_id', $sale->id)->where('tipe', 'REDEEM')->firstOrFail();
        $this->assertEquals(-200, (float) $redeem->points);

        // potongan tampil sebagai Potongan Penjualan di jurnal, kas = total setelah diskon
        $this->assertEquals(164950, $this->saldo('1-1101'));
        $this->assertEquals(20000, $this->saldo('4-1300'));
        $this->assertJournalsBalanced();

        // hapus -> point dikembalikan, point earn dicabut
        app(SalesService::class)->deleteSale($sale);
        $this->assertEquals(500, (float) $this->member->fresh()->total_poin);
        $this->assertDatabaseMissing('customer_point_transactions', ['sale_id' => $sale->id]);
    }

    public function test_redeem_points_validation_rules(): void
    {
        $pay = [['metode' => 'TUNAI', 'jumlah' => 200000]];
        $try = fn (array $over) => $this->actingAs($this->kasir)->from('/penjualan/kasir/terminal')
            ->post('/penjualan/kasir', $this->payload($over + ['payments' => $pay]));

        // saldo tidak cukup
        $this->member->update(['total_poin' => 50]);
        $try(['tukar_poin' => 100])->assertSessionHasErrors('tukar_poin');

        // melebihi nilai belanja (1.900 point x 100 = 190.000 > 184.950)
        $this->member->update(['total_poin' => 5000]);
        $try(['tukar_poin' => 1900])->assertSessionHasErrors('tukar_poin');

        // mode nonaktif
        PointSetting::query()->update(['mode' => 'none']);
        $try(['tukar_poin' => 10])->assertSessionHasErrors('tukar_poin');

        // mode gift tidak boleh tukar diskon
        PointSetting::query()->update(['mode' => 'gift']);
        $try(['tukar_poin' => 10])->assertSessionHasErrors('tukar_poin');

        // masa tukar berakhir
        PointSetting::query()->update(['mode' => 'discount', 'tukar_dari' => '2026-01-01', 'tukar_sampai' => '2026-06-30']);
        $try(['tukar_poin' => 10])->assertSessionHasErrors('tukar_poin');

        // non-member (UMUM) tidak boleh menukar
        PointSetting::query()->update(['tukar_dari' => null, 'tukar_sampai' => null]);
        $this->umum->update(['total_poin' => 1000]);
        $try(['tukar_poin' => 10, 'customer_id' => $this->umum->id])->assertSessionHasErrors('tukar_poin');

        $this->assertDatabaseCount('sales', 0);
        $this->assertEquals(5000, (float) $this->member->fresh()->total_poin);
    }

    public function test_redeem_points_for_gift_item(): void
    {
        PointSetting::query()->update(['mode' => 'gift']);
        $this->member->update(['total_poin' => 60]);

        // 2 gantungan kunci x 25 point = 50 point, harga 0; belanja A 10 pcs (harga grosir 9.000) = 90.000
        $this->actingAs($this->kasir)->post('/penjualan/kasir', $this->payload([
            'lines' => [
                ['item_id' => $this->it['A']->id, 'unit_id' => $this->pcs->id, 'qty' => 10],
                ['item_id' => $this->it['G']->id, 'unit_id' => $this->pcs->id, 'qty' => 2, 'tukar_poin' => true, 'harga' => 5000],
            ],
            'payments' => [['metode' => 'TUNAI', 'jumlah' => 90000]],
        ]))->assertSessionHasNoErrors();

        $sale = Sale::with('items')->where('channel', 'KASIR')->firstOrFail();
        $gift = $sale->items->firstWhere('item_id', $this->it['G']->id);
        $this->assertTrue((bool) $gift->tukar_poin);
        $this->assertEquals(0, (float) $gift->harga);          // harga dipaksa 0 meski klien kirim 5.000
        $this->assertEquals(50, (float) $gift->poin_dipakai);
        $this->assertEquals(90000, (float) $sale->total);
        $this->assertEquals(50, (float) $sale->point_redeemed);
        $this->assertEquals(8, $this->onHand('G'));            // stok hadiah tetap keluar
        // point: 60 - 50 + earn(90.000/10.000 = 9; hadiah tidak dapat point)
        $this->assertEquals(60 - 50 + 9, (float) $this->member->fresh()->total_poin);
        $this->assertJournalsBalanced();

        // saldo tidak cukup untuk hadiah berikutnya (19 point < 25)
        $this->actingAs($this->kasir)->from('/penjualan/kasir/terminal')->post('/penjualan/kasir', $this->payload([
            'lines' => [['item_id' => $this->it['G']->id, 'unit_id' => $this->pcs->id, 'qty' => 1, 'tukar_poin' => true]],
            'payments' => [],
        ]))->assertSessionHasErrors('tukar_poin');

        // item tanpa poin_tukar tidak bisa ditukar
        $this->member->update(['total_poin' => 1000]);
        $this->actingAs($this->kasir)->from('/penjualan/kasir/terminal')->post('/penjualan/kasir', $this->payload([
            'lines' => [['item_id' => $this->it['A']->id, 'unit_id' => $this->pcs->id, 'qty' => 1, 'tukar_poin' => true]],
            'payments' => [],
        ]))->assertSessionHasErrors('lines');
    }

    public function test_hold_and_recall_pending_cart(): void
    {
        $payload = ['cart' => [['item_id' => $this->it['A']->id, 'qty' => 3, 'harga' => 10000]], 'customer_id' => $this->member->id];

        $id = $this->actingAs($this->kasir)->postJson('/penjualan/kasir/hold', [
            'label' => 'Ibu Ani', 'customer_id' => $this->member->id, 'warehouse_id' => $this->wh->id, 'total' => 30000, 'payload' => $payload,
        ])->assertOk()->json('id');
        $this->actingAs($this->kasir)->postJson('/penjualan/kasir/hold', ['payload' => ['cart' => []]])->assertStatus(422);

        $list = $this->actingAs($this->kasir)->getJson('/penjualan/kasir/hold')->assertOk()->json();
        $this->assertCount(1, $list);
        $this->assertSame('Ibu Ani', $list[0]['label']);
        $this->assertEquals(1, $list[0]['jumlah_item']);

        $recalled = $this->actingAs($this->kasir)->postJson("/penjualan/kasir/hold/{$id}/recall")->assertOk()->json();
        $this->assertSame($payload, $recalled['payload']);
        $this->assertDatabaseCount('pos_holds', 0);
        $this->actingAs($this->kasir)->postJson("/penjualan/kasir/hold/{$id}/recall")->assertNotFound(); // sudah dipanggil

        // hapus pending & hold tidak mengubah stok/jurnal
        $id2 = $this->actingAs($this->kasir)->postJson('/penjualan/kasir/hold', ['payload' => $payload])->json('id');
        $this->actingAs($this->kasir)->deleteJson("/penjualan/kasir/hold/{$id2}")->assertOk();
        $this->assertSame(0, PosHold::count());
        $this->assertEquals(100, $this->onHand('A'));
        $this->assertDatabaseCount('sales', 0);

        // transaksi dari hold menghapus hold-nya saat dibayar
        $hid = $this->actingAs($this->kasir)->postJson('/penjualan/kasir/hold', ['payload' => $payload])->json('id');
        $this->actingAs($this->kasir)->post('/penjualan/kasir', $this->payload([
            'hold_id' => $hid, 'payments' => [['metode' => 'TUNAI', 'jumlah' => 200000]],
        ]))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('pos_holds', ['id' => $hid]);
    }

    public function test_customer_display_page_and_state_sync(): void
    {
        $this->actingAs($this->kasir)->get('/pos/customer-display?terminal=KASIR1')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Penjualan/Kasir/CustomerDisplay')->where('terminal', 'KASIR1'));

        $this->actingAs($this->kasir)->getJson('/pos/customer-display/state?terminal=KASIR1')->assertOk()->assertJsonPath('stage', 'idle');

        $state = ['stage' => 'scan', 'last' => ['nama' => 'Pulpen', 'qty' => 1, 'harga' => 10000], 'total' => 10000, 'items' => []];
        $this->actingAs($this->kasir)->postJson('/pos/customer-display/state', ['terminal' => 'KASIR1', 'state' => $state])->assertOk();

        $got = $this->actingAs($this->kasir)->getJson('/pos/customer-display/state?terminal=KASIR1')->assertOk()->json();
        $this->assertSame('scan', $got['stage']);
        $this->assertSame(10000, $got['total']);
        $this->assertGreaterThan(0, $got['ts']);

        // terminal lain terpisah
        $this->actingAs($this->kasir)->getJson('/pos/customer-display/state?terminal=KASIR2')->assertJsonPath('stage', 'idle');
    }

    public function test_tutup_point_mengambil_semua_point_pelanggan(): void
    {
        $this->member->update(['total_poin' => 75]);

        $this->actingAs($this->admin)->post('/master/point-pelanggan/tutup')->assertSessionHasNoErrors();

        $this->assertEquals(0, (float) $this->member->fresh()->total_poin);
        $trx = CustomerPointTransaction::where('tipe', 'AMBIL')->where('customer_id', $this->member->id)->firstOrFail();
        $this->assertEquals(-75, (float) $trx->points);
        $this->assertSame('Tutup Point', $trx->keterangan);
    }

    public function test_take_points_manually_and_delete_restores_balance(): void
    {
        $this->member->update(['total_poin' => 120]);

        $this->actingAs($this->admin)->post('/penjualan/point/ambil', [
            'customer_id' => $this->member->id, 'points' => 100, 'keterangan' => 'Payung cantik', 'tanggal' => '2026-12-11',
        ])->assertSessionHasNoErrors();
        $this->assertEquals(20, (float) $this->member->fresh()->total_poin);

        $trx = CustomerPointTransaction::where('tipe', 'AMBIL')->firstOrFail();
        $this->assertEquals(-100, (float) $trx->points);

        $this->actingAs($this->admin)->get("/penjualan/point?customer_id={$this->member->id}&dari=2026-12-01&sampai=2026-12-31")->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Penjualan/PointTransaksi')->where('sisaPoint', 20)->has('rows', 1));

        // saldo tidak cukup
        $this->actingAs($this->admin)->post('/penjualan/point/ambil', ['customer_id' => $this->member->id, 'points' => 999])
            ->assertSessionHasErrors('tukar_poin');
        // non-member
        $this->umum->update(['total_poin' => 50]);
        $this->actingAs($this->admin)->post('/penjualan/point/ambil', ['customer_id' => $this->umum->id, 'points' => 10])
            ->assertSessionHasErrors('customer_id');

        $this->actingAs($this->admin)->delete("/penjualan/point/{$trx->id}")->assertSessionHasNoErrors();
        $this->assertEquals(120, (float) $this->member->fresh()->total_poin);
        $this->assertDatabaseCount('customer_point_transactions', 0);

        // transaksi redeem dari kasir tidak boleh dihapus lewat "Hapus Ambil Point"
        $this->member->update(['total_poin' => 500]);
        $this->actingAs($this->kasir)->post('/penjualan/kasir', $this->payload([
            'tukar_poin' => 100, 'payments' => [['metode' => 'TUNAI', 'jumlah' => 200000]],
        ]))->assertSessionHasNoErrors();
        $redeem = CustomerPointTransaction::where('tipe', 'REDEEM')->firstOrFail();
        $this->actingAs($this->admin)->delete("/penjualan/point/{$redeem->id}")->assertSessionHasErrors('id');
    }

    public function test_kasir_list_and_delete_transaction(): void
    {
        $this->actingAs($this->kasir)->post('/penjualan/kasir', $this->payload([
            'payments' => [['metode' => 'TUNAI', 'jumlah' => 200000]],
        ]))->assertSessionHasNoErrors();
        $sale = Sale::where('channel', 'KASIR')->firstOrFail();

        $this->actingAs($this->kasir)->get('/penjualan/kasir')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Penjualan/Kasir/Index')->has('rows', 1));

        // hak delete hanya untuk admin
        $this->actingAs($this->kasir)->delete("/penjualan/kasir/{$sale->id}")->assertForbidden();
        $this->actingAs($this->admin)->delete("/penjualan/kasir/{$sale->id}")->assertSessionHasNoErrors();

        $this->assertDatabaseCount('sales', 0);
        $this->assertEquals(100, $this->onHand('A'));
        $this->assertEquals(0.0, $this->saldo('1-1101'));
        $this->assertEquals(0, (float) $this->member->fresh()->total_poin);
    }

    public function test_kasir_permissions_on_new_endpoints(): void
    {
        $this->actingAs($this->kasir)->get('/pos/customer-display')->assertOk();
        // kasir tidak boleh hapus ambil point (hak delete)
        $this->member->update(['total_poin' => 100]);
        $trx = app(\App\Services\PointService::class)->takeManual(['customer_id' => $this->member->id, 'points' => 10, 'keterangan' => 'x'], null);
        $this->actingAs($this->kasir)->delete("/penjualan/point/{$trx->id}")->assertForbidden();
    }
}
