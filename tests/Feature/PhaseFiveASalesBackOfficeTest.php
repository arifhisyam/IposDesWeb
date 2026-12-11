<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Item;
use App\Models\ItemAssembly;
use App\Models\ItemDiscount;
use App\Models\ItemPrice;
use App\Models\ItemSerial;
use App\Models\ItemUnit;
use App\Models\Journal;
use App\Models\JournalLine;
use App\Models\Sale;
use App\Models\SaleSalesperson;
use App\Models\SalesOrder;
use App\Models\Salesperson;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\JournalPostingService;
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
 * Fase 5A - Penjualan Back Office:
 * Pesanan (SO) + DP -> Faktur Penjualan (tarik SO, potong DP, Multi Harga Jual, multi satuan,
 * diskon bertingkat item + diskon nota, 4 sales + porsi komisi, multi serial, rakitan) -> Jurnal & Stok.
 */
class PhaseFiveASalesBackOfficeTest extends TestCase
{
    use RefreshDatabase;

    private SalesService $svc;
    private StockMovementService $stock;
    private User $admin;
    private Warehouse $wh;
    private Unit $pcs;
    private Unit $dus;
    private Customer $cust;
    /** @var array<string, Item> */
    private array $it = [];
    /** @var array<int, Salesperson> */
    private array $sp = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RbacSeeder::class, MasterPendukungSeeder::class, MasterRelasiSeeder::class]);
        $this->svc = app(SalesService::class);
        $this->stock = app(StockMovementService::class);
        $this->admin = User::where('username', 'admin')->firstOrFail();
        $this->wh = Warehouse::where('kode', 'UTM')->firstOrFail();
        $this->pcs = Unit::where('kode', 'PCS')->firstOrFail();
        $this->dus = Unit::where('kode', 'DUS')->firstOrFail();

        $silver = CustomerGroup::where('kode', 'Silver')->firstOrFail(); // level harga 2
        $this->cust = Customer::create(['kode' => 'C-SLV', 'nama' => 'Toko Perak', 'customer_group_id' => $silver->id, 'is_active' => true]);

        $base = ['tipe' => 'barang', 'base_unit_id' => $this->pcs->id, 'warehouse_id' => $this->wh->id, 'is_active' => true];

        // A: harga grosir per qty (>= 10 pcs = 9.000), komisi item 100/pcs
        $this->it['A'] = Item::create($base + ['kode' => 'A-001', 'nama' => 'Pulpen', 'stok_awal' => 50, 'harga_pokok' => 6000,
            'harga_jual_default' => 10000, 'price_mode' => 'qty', 'komisi_sales' => 100]);
        ItemPrice::create(['item_id' => $this->it['A']->id, 'mode' => 'qty', 'min_qty' => 10, 'max_qty' => 0, 'harga_jual' => 9000]);

        // B: harga per level pelanggan (level 2 = 45.000) + diskon bertingkat grup Silver 10+5
        $this->it['B'] = Item::create($base + ['kode' => 'B-001', 'nama' => 'Kalkulator', 'stok_awal' => 20, 'harga_pokok' => 30000,
            'harga_jual_default' => 50000, 'price_mode' => 'level']);
        ItemPrice::create(['item_id' => $this->it['B']->id, 'mode' => 'level', 'level_harga' => '2', 'harga_jual' => 45000]);
        ItemDiscount::create(['item_id' => $this->it['B']->id, 'customer_group_id' => $silver->id, 'pot_1' => 10, 'pot_2' => 5]);

        // C: multi satuan PCS / DUS(12) dengan harga per satuan, komisi satuan DUS 500
        $this->it['C'] = Item::create($base + ['kode' => 'C-001', 'nama' => 'Buku Tulis', 'stok_awal' => 100, 'harga_pokok' => 1200,
            'harga_jual_default' => 2000, 'price_mode' => 'unit']);
        ItemUnit::create(['item_id' => $this->it['C']->id, 'unit_id' => $this->dus->id, 'konversi' => 12, 'komisi_sales' => 500]);
        ItemPrice::create(['item_id' => $this->it['C']->id, 'mode' => 'unit', 'unit_id' => $this->dus->id, 'harga_jual' => 22000]);

        // D: item serial
        $this->it['D'] = Item::create($base + ['kode' => 'D-001', 'nama' => 'Printer', 'stok_awal' => 3, 'harga_pokok' => 700000,
            'harga_jual_default' => 1000000, 'price_mode' => 'single', 'is_serial' => true]);
        foreach (['SN-1', 'SN-2', 'SN-3'] as $sn) {
            ItemSerial::create(['item_id' => $this->it['D']->id, 'warehouse_id' => $this->wh->id, 'serial_number' => $sn, 'status' => 'available']);
        }

        // E: rakitan = 3 x F
        $this->it['F'] = Item::create($base + ['kode' => 'F-001', 'nama' => 'Baterai', 'stok_awal' => 10, 'harga_pokok' => 5000,
            'harga_jual_default' => 8000, 'price_mode' => 'single']);
        $this->it['E'] = Item::create(['tipe' => 'rakitan'] + $base + ['kode' => 'E-001', 'nama' => 'Paket Baterai', 'harga_pokok' => 0,
            'harga_jual_default' => 80000, 'price_mode' => 'single']);
        ItemAssembly::create(['parent_item_id' => $this->it['E']->id, 'component_item_id' => $this->it['F']->id, 'unit_id' => $this->pcs->id, 'qty' => 3]);

        foreach ([[1, 'Sales Satu', 1], [2, 'Sales Dua', 0.5], [3, 'Sales Tiga', 0], [4, 'Sales Empat', 2], [5, 'Sales Lima', 0]] as [$n, $nama, $pct]) {
            $this->sp[$n] = Salesperson::create(['kode' => "SL-{$n}", 'nama' => $nama, 'komisi_persen' => $pct, 'is_active' => true]);
        }
    }

    private function saldo(string $kode): float
    {
        return round((float) JournalLine::where('account_kode', $kode)->sum('debit') - (float) JournalLine::where('account_kode', $kode)->sum('kredit'), 2);
    }

    private function onHand(string $k): float
    {
        return $this->stock->onHand($this->it[$k]->id, $this->wh->id);
    }

    private function makeSO(): SalesOrder
    {
        return $this->svc->saveSO([
            'tanggal' => '2026-12-10', 'tgl_kirim' => '2026-12-12', 'berlaku_sampai' => '2026-12-31',
            'customer_id' => $this->cust->id, 'warehouse_id' => $this->wh->id, 'salesperson_id' => $this->sp[1]->id,
            'diskon_nota' => '5', 'dp' => 100000, 'dp_cara_bayar' => 'TUNAI',
            'lines' => [ // harga kosong => Multi Harga Jual otomatis
                ['item_id' => $this->it['A']->id, 'unit_id' => $this->pcs->id, 'qty' => 12],
                ['item_id' => $this->it['B']->id, 'unit_id' => $this->pcs->id, 'qty' => 2],
            ],
        ], $this->admin->id);
    }

    private function salePayload(SalesOrder $so, array $over = []): array
    {
        $soLines = $so->items()->get()->keyBy('item_id');

        return $over + [
            'tanggal' => '2026-12-11', 'customer_id' => $this->cust->id, 'warehouse_id' => $this->wh->id,
            'sales_order_id' => $so->id, 'cara_bayar' => 'KREDIT', 'tempo_hari' => 30, 'diskon_nota' => '5',
            'sales' => [
                ['salesperson_id' => $this->sp[1]->id, 'porsi_persen' => 40],
                ['salesperson_id' => $this->sp[2]->id, 'porsi_persen' => 30],
                ['salesperson_id' => $this->sp[3]->id, 'porsi_persen' => 20],
                ['salesperson_id' => $this->sp[4]->id, 'porsi_persen' => 10],
            ],
            'lines' => [
                ['item_id' => $this->it['A']->id, 'unit_id' => $this->pcs->id, 'qty' => 12, 'harga' => 9000, 'ref_id' => $soLines[$this->it['A']->id]->id],
                ['item_id' => $this->it['B']->id, 'unit_id' => $this->pcs->id, 'qty' => 2, 'harga' => 45000, 'diskon' => '10+5', 'ref_id' => $soLines[$this->it['B']->id]->id],
                ['item_id' => $this->it['C']->id, 'unit_id' => $this->dus->id, 'qty' => 1, 'diskon' => '10+5'], // harga DUS otomatis
                ['item_id' => $this->it['D']->id, 'unit_id' => $this->pcs->id, 'qty' => 2, 'serials' => ['SN-1', 'SN-3']],
                ['item_id' => $this->it['E']->id, 'unit_id' => $this->pcs->id, 'qty' => 2, 'harga' => 80000],
            ],
        ];
    }

    public function test_multi_price_lookup_resolves_qty_level_and_unit_prices(): void
    {
        $get = fn (string $k, Unit $u, float $qty) => $this->actingAs($this->admin)
            ->getJson("/penjualan/lookup/harga?item_id={$this->it[$k]->id}&unit_id={$u->id}&qty={$qty}&customer_id={$this->cust->id}")
            ->assertOk()->json();

        $this->assertEquals(['harga' => 10000, 'diskon' => null, 'sumber' => 'DEFAULT'], $get('A', $this->pcs, 5));
        $this->assertEquals(['harga' => 9000, 'diskon' => null, 'sumber' => 'QTY'], $get('A', $this->pcs, 10));
        $this->assertEquals(['harga' => 45000, 'diskon' => '10+5', 'sumber' => 'LEVEL'], $get('B', $this->pcs, 1));
        $this->assertEquals(['harga' => 22000, 'diskon' => null, 'sumber' => 'SATUAN'], $get('C', $this->dus, 1));
        $this->assertEquals(2000, $get('C', $this->pcs, 1)['harga']);

        // pelanggan umum (level 1) tidak mendapat harga level 2
        $umum = Customer::where('kode', 'UMUM')->first();
        $this->assertEquals(50000, $this->actingAs($this->admin)
            ->getJson("/penjualan/lookup/harga?item_id={$this->it['B']->id}&unit_id={$this->pcs->id}&qty=1&customer_id={$umum->id}")->json('harga'));

        $serials = $this->actingAs($this->admin)->getJson("/penjualan/lookup/serial?item_id={$this->it['D']->id}&warehouse_id={$this->wh->id}")->json();
        $this->assertEquals(['SN-1', 'SN-2', 'SN-3'], $serials);
    }

    public function test_so_with_dp_to_sale_multi_discount_four_sales_multi_price_journal_and_stock(): void
    {
        // ---------------------------------------------------------------- 1. SO + DP
        $so = $this->makeSO();
        $lines = $so->items->keyBy('item_id');
        $this->assertEquals(9000, (float) $lines[$this->it['A']->id]->harga);     // harga grosir qty >= 10
        $this->assertEquals(45000, (float) $lines[$this->it['B']->id]->harga);    // harga level 2
        $this->assertEquals('10+5', $lines[$this->it['B']->id]->diskon);          // diskon bertingkat grup
        $this->assertEquals(76950, (float) $lines[$this->it['B']->id]->subtotal); // 90.000 x 90% x 95%
        $this->assertEquals(184950, (float) $so->subtotal);
        $this->assertEquals(9247.5, (float) $so->potongan);                        // diskon nota 5%
        $this->assertEquals(175702.5, (float) $so->total);
        $this->assertEquals(100000, (float) $so->dp);

        $dpJournal = Journal::where('source_type', JournalPostingService::SRC_SALES_ORDER)->where('source_id', $so->id)->firstOrFail();
        $this->assertSame('DP_SO', $dpJournal->jenis);
        $this->assertEquals(100000, $this->saldo('1-1101'));   // kas bertambah
        $this->assertEquals(-100000, $this->saldo('2-1401'));  // uang muka penjualan (kewajiban)

        // cetak sebagai Pesanan maupun Penawaran Harga
        $this->actingAs($this->admin)->get("/penjualan/so/{$so->id}/cetak")->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Penjualan/Print')->where('title', 'PESANAN PENJUALAN'));
        $this->actingAs($this->admin)->get("/penjualan/so/{$so->id}/cetak?jenis=penawaran")->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Penjualan/Print')->where('title', 'PENAWARAN HARGA')
                ->where('jenis', 'penawaran')->where('doc.berlaku_sampai', '2026-12-31'));

        // DP melebihi total ditolak
        try {
            $this->svc->saveSO(['dp' => 999999] + $so->only('tanggal', 'customer_id', 'warehouse_id') + [
                'lines' => [['item_id' => $this->it['A']->id, 'unit_id' => $this->pcs->id, 'qty' => 1]],
            ], null, $so);
            $this->fail('DP > total seharusnya ditolak');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('dp', $e->errors());
        }

        // ---------------------------------------------------------------- 2. Faktur penjualan (HTTP) dari SO
        $this->actingAs($this->admin)->post('/penjualan/jual', $this->salePayload($so))
            ->assertSessionHasNoErrors()->assertRedirect();

        $sale = Sale::with('items', 'salesTeam')->where('sales_order_id', $so->id)->firstOrFail();
        $byItem = $sale->items->keyBy('item_id');

        // multi harga & multi satuan & diskon item
        $this->assertEquals(22000, (float) $byItem[$this->it['C']->id]->harga);
        $this->assertSame('SATUAN', $byItem[$this->it['C']->id]->sumber_harga);
        $this->assertEquals(12, (float) $byItem[$this->it['C']->id]->qty_base);
        $this->assertEquals(18810, (float) $byItem[$this->it['C']->id]->subtotal); // 22.000 x 90% x 95%
        $this->assertEquals(1000000, (float) $byItem[$this->it['D']->id]->harga);
        $this->assertSame('SO', $byItem[$this->it['A']->id]->sumber_harga);

        // total: 108.000 + 76.950 + 18.810 + 2.000.000 + 160.000 = 2.363.760, diskon nota 5%
        $this->assertEquals(2363760, (float) $sale->subtotal);
        $this->assertSame('5', $sale->diskon_nota);
        $this->assertEquals(118188, (float) $sale->potongan);
        $this->assertEquals(2245572, (float) $sale->total);

        // DP SO dipotong otomatis
        $this->assertEquals(100000, (float) $sale->dp_so);
        $this->assertEquals(2145572, (float) $sale->sisa_piutang);
        $this->assertSame('Piutang', $sale->status_bayar);
        $so->refresh();
        $this->assertEquals(100000, (float) $so->dp_terpakai);
        $this->assertSame('Selesai', $so->status);
        $this->assertEquals(2145572, (float) $this->cust->fresh()->saldo_piutang);

        // 4 sales + porsi komisi: porsi x (komisi item + DPP x komisi% sales)
        $this->assertCount(4, $sale->salesTeam);
        $this->assertEquals($this->sp[1]->id, $sale->salesperson_id);
        $komisiItem = 12 * 100 + 1 * 500; // A per pcs + C per DUS
        $dpp = 2245572;
        $expected = [
            1 => round(0.4 * ($komisiItem + $dpp * 0.01), 2),
            2 => round(0.3 * ($komisiItem + $dpp * 0.005), 2),
            3 => round(0.2 * $komisiItem, 2),
            4 => round(0.1 * ($komisiItem + $dpp * 0.02), 2),
        ];
        foreach ($sale->salesTeam as $t) {
            $this->assertEquals($expected[$t->urutan], (float) $t->komisi, "komisi sales {$t->urutan}");
        }
        $this->assertEquals(round(array_sum($expected), 2), (float) $sale->total_komisi);
        $this->assertEquals(100, $sale->salesTeam->sum('porsi_persen'));

        // stok: barang, multi satuan (1 DUS = 12), serial, komponen rakitan
        $this->assertEquals(38, $this->onHand('A'));
        $this->assertEquals(18, $this->onHand('B'));
        $this->assertEquals(88, $this->onHand('C'));
        $this->assertEquals(1, $this->onHand('D'));
        $this->assertEquals(4, $this->onHand('F'));   // 10 - 2 x 3
        $this->assertEquals(['SN-2'], ItemSerial::where('item_id', $this->it['D']->id)->where('status', 'available')->pluck('serial_number')->all());

        // HPP: 72.000 + 60.000 + 14.400 + 1.400.000 + 30.000
        $this->assertEquals(1576400, (float) $sale->total_hpp);
        $this->assertEquals(30000, (float) $byItem[$this->it['E']->id]->hpp_total);

        // jurnal penjualan
        $j = Journal::with('lines')->where('source_type', JournalPostingService::SRC_SALE)->where('source_id', $sale->id)->firstOrFail();
        $this->assertEquals(round($j->lines->sum('debit'), 2), round($j->lines->sum('kredit'), 2));
        $this->assertEquals(2145572, $this->saldo('1-1601'));     // piutang = total - DP
        $this->assertEquals(0, $this->saldo('2-1401'));           // DP SO habis terpakai
        $this->assertEquals(118188, $this->saldo('4-1300'));      // potongan penjualan
        $this->assertEquals(-2363760, $this->saldo('4-1100'));    // penjualan
        $this->assertEquals(1576400, $this->saldo('5-1100'));     // HPP
        $this->assertEquals(-1576400, $this->saldo('1-1301'));    // persediaan keluar
        $this->assertEquals(100000, $this->saldo('1-1101'));      // kas hanya dari DP

        // ---------------------------------------------------------------- 3. History Harga Jual (filter sales ke-4)
        $this->actingAs($this->admin)->get("/penjualan/history-harga?proses=1&dari=2026-12-01&sampai=2026-12-31&salesperson_id={$this->sp[4]->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Penjualan/HistoryHarga')
                ->has('rows', 5)
                ->where('rows.0.pelanggan', 'Toko Perak')
                ->where('rows.0.kode_item', 'A-001')
                ->where('rows.0.sales_1', 'Sales Satu')
                ->where('rows.0.sales_4', 'Sales Empat'));
        $this->actingAs($this->admin)->get("/penjualan/history-harga?proses=1&dari=2026-12-01&sampai=2026-12-31&salesperson_id={$this->sp[5]->id}")
            ->assertInertia(fn (Assert $p) => $p->has('rows', 0));

        // ---------------------------------------------------------------- 4. Hapus faktur: DP, stok, serial, SO kembali
        $this->actingAs($this->admin)->delete("/penjualan/jual/{$sale->id}")->assertSessionHasNoErrors();
        $so->refresh();
        $this->assertEquals(0, (float) $so->dp_terpakai);
        $this->assertSame('Open', $so->status);
        $this->assertEquals(50, $this->onHand('A'));
        $this->assertEquals(10, $this->onHand('F'));
        $this->assertEquals(3, ItemSerial::where('item_id', $this->it['D']->id)->where('status', 'available')->count());
        $this->assertSame(0, SaleSalesperson::count());
        $this->assertEquals(-100000, $this->saldo('2-1401'));

        // ---------------------------------------------------------------- 5. Batal SO: DP dikembalikan
        $this->svc->cancelSO($so);
        $this->assertEquals(0, $this->saldo('2-1401'));
        $this->assertEquals(0, $this->saldo('1-1101'));
        $this->assertSame('BATAL_DP_SO', Journal::where('source_type', JournalPostingService::SRC_SALES_ORDER)->where('tahap', 'BATAL')->value('jenis'));
    }

    public function test_sale_cash_payment_uses_remaining_bill_after_dp(): void
    {
        $so = $this->makeSO();
        $sale = $this->svc->createSale([
            'tanggal' => '2026-12-11', 'customer_id' => $this->cust->id, 'warehouse_id' => $this->wh->id,
            'sales_order_id' => $so->id, 'cara_bayar' => 'TUNAI', 'diskon_nota' => '5', 'dp_so' => 50000,
            'lines' => [
                ['item_id' => $this->it['A']->id, 'unit_id' => $this->pcs->id, 'qty' => 12, 'harga' => 9000, 'ref_id' => $so->items->firstWhere('item_id', $this->it['A']->id)->id],
            ],
        ], $this->admin->id);

        // 108.000 - 5% = 102.600; DP dipotong 50.000 (manual, < sisa DP) => bayar tunai 52.600, lunas
        $this->assertEquals(102600, (float) $sale->total);
        $this->assertEquals(50000, (float) $sale->dp_so);
        $this->assertEquals(52600, (float) $sale->bayar);
        $this->assertEquals(0, (float) $sale->sisa_piutang);
        $this->assertSame('Lunas', $sale->status_bayar);
        $this->assertSame('Sebagian', $so->fresh()->status);
        $this->assertEquals(50000, $so->fresh()->dp_sisa);
        $this->assertEquals(0, $this->saldo('1-1601'));
        $this->assertEquals(-50000, $this->saldo('2-1401'));
        $this->assertEquals(152600, $this->saldo('1-1101'));

        // potong DP melebihi sisa ditolak
        $this->expectException(ValidationException::class);
        $this->svc->createSale([
            'tanggal' => '2026-12-11', 'customer_id' => $this->cust->id, 'warehouse_id' => $this->wh->id,
            'sales_order_id' => $so->id, 'cara_bayar' => 'KREDIT', 'dp_so' => 60000,
            'lines' => [['item_id' => $this->it['B']->id, 'unit_id' => $this->pcs->id, 'qty' => 2, 'harga' => 45000, 'ref_id' => $so->items->firstWhere('item_id', $this->it['B']->id)->id]],
        ]);
    }

    public function test_sales_team_stock_and_serial_validations(): void
    {
        $base = ['tanggal' => '2026-12-11', 'customer_id' => $this->cust->id, 'warehouse_id' => $this->wh->id, 'cara_bayar' => 'KREDIT'];
        $lineA = [['item_id' => $this->it['A']->id, 'unit_id' => $this->pcs->id, 'qty' => 1]];
        $expectFail = function (array $d, string $field) {
            try {
                $this->svc->createSale($d);
                $this->fail("Seharusnya gagal pada {$field}");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($field, $e->errors());
            }
        };

        // > 4 sales
        $expectFail($base + ['lines' => $lineA, 'sales' => array_map(fn ($n) => ['salesperson_id' => $this->sp[$n]->id, 'porsi_persen' => 20], [1, 2, 3, 4, 5])], 'sales');
        // porsi tidak 100%
        $expectFail($base + ['lines' => $lineA, 'sales' => [['salesperson_id' => $this->sp[1]->id, 'porsi_persen' => 50], ['salesperson_id' => $this->sp[2]->id, 'porsi_persen' => 40]]], 'sales');
        // sales ganda
        $expectFail($base + ['lines' => $lineA, 'sales' => [['salesperson_id' => $this->sp[1]->id, 'porsi_persen' => 50], ['salesperson_id' => $this->sp[1]->id, 'porsi_persen' => 50]]], 'sales');
        // komponen rakitan kurang: 4 paket x 3 = 12 > stok 10
        $expectFail($base + ['lines' => [['item_id' => $this->it['E']->id, 'unit_id' => $this->pcs->id, 'qty' => 4, 'harga' => 80000]]], 'lines');
        // stok barang kurang (multi satuan: 9 DUS = 108 pcs > 100)
        $expectFail($base + ['lines' => [['item_id' => $this->it['C']->id, 'unit_id' => $this->dus->id, 'qty' => 9]]], 'lines');
        // jumlah serial tidak sesuai qty
        $expectFail($base + ['lines' => [['item_id' => $this->it['D']->id, 'unit_id' => $this->pcs->id, 'qty' => 2, 'serials' => ['SN-1']]]], 'lines');
        // serial tidak tersedia
        ItemSerial::where('serial_number', 'SN-2')->update(['status' => 'sold']);
        $expectFail($base + ['lines' => [['item_id' => $this->it['D']->id, 'unit_id' => $this->pcs->id, 'qty' => 1, 'serials' => ['SN-2']]]], 'lines');

        // tanpa porsi => dibagi rata
        $sale = $this->svc->createSale($base + ['lines' => $lineA, 'sales' => [
            ['salesperson_id' => $this->sp[1]->id], ['salesperson_id' => $this->sp[2]->id], ['salesperson_id' => $this->sp[3]->id],
        ]]);
        $this->assertEquals([33.33, 33.33, 33.34], $sale->salesTeam->pluck('porsi_persen')->map(fn ($v) => (float) $v)->all());
        $this->assertSame(0, Sale::where('id', '!=', $sale->id)->count()); // transaksi gagal tidak tersimpan sebagian
    }
}
