<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Item;
use App\Models\Region;
use App\Models\Salesperson;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserGroup;
use App\Models\Warehouse;
use App\Services\InventoryService;
use App\Services\PurchasingService;
use App\Services\Reports\ReportRegistry;
use App\Services\SalesService;
use Database\Seeders\MasterPendukungSeeder;
use Database\Seeders\MasterRelasiSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Fase 7B - Hutang, Piutang & Persediaan: aging, mutasi (awal + masuk - keluar = akhir), tracking serial, dan hak akses.
 */
class PhaseSevenBReportsTest extends TestCase
{
    use RefreshDatabase;

    private ReportRegistry $reg;
    private User $admin;
    private Warehouse $wh;
    private Unit $pcs;
    private Item $pen;
    private Item $hp;
    private Supplier $sup;
    private Customer $c1;
    private Customer $c2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RbacSeeder::class, MasterPendukungSeeder::class, MasterRelasiSeeder::class]);
        $this->reg = app(ReportRegistry::class);
        $this->admin = User::where('username', 'admin')->firstOrFail();
        $this->wh = Warehouse::where('kode', 'UTM')->firstOrFail();
        $this->pcs = Unit::where('kode', 'PCS')->firstOrFail();

        $this->sup = Supplier::create(['kode' => 'S-01', 'nama' => 'Supplier Satu', 'is_active' => true]);
        $jawa = Region::create(['kode' => 'JW', 'nama' => 'Jawa']);
        $bali = Region::create(['kode' => 'BL', 'nama' => 'Bali']);
        $this->c1 = Customer::create(['kode' => 'C-01', 'nama' => 'Pelanggan Satu', 'region_id' => $jawa->id, 'is_active' => true]);
        $this->c2 = Customer::create(['kode' => 'C-02', 'nama' => 'Pelanggan Dua', 'region_id' => $bali->id, 'is_active' => true]);
        $s1 = Salesperson::create(['kode' => 'SL-1', 'nama' => 'Sales Satu', 'komisi_persen' => 0, 'is_active' => true]);
        $s2 = Salesperson::create(['kode' => 'SL-2', 'nama' => 'Sales Dua', 'komisi_persen' => 0, 'is_active' => true]);

        $base = ['tipe' => 'barang', 'base_unit_id' => $this->pcs->id, 'warehouse_id' => $this->wh->id, 'is_active' => true, 'price_mode' => 'single'];
        $this->pen = Item::create($base + ['kode' => 'A-001', 'nama' => 'Pulpen', 'stok_awal' => 100, 'harga_pokok' => 5000, 'harga_jual_default' => 10000]);
        $this->hp = Item::create($base + ['kode' => 'H-001', 'nama' => 'Ponsel', 'stok_awal' => 0, 'harga_pokok' => 1000000, 'harga_jual_default' => 1200000, 'is_serial' => true]);

        // Hutang: P1 50.000 (jt 11-11), retur 10.000 pada 12-08; P2 20.000 (jt 2027-01-04); P3 40.000 (jt 12-06), bayar 15.000 pada 12-10
        $p = app(PurchasingService::class);
        $buy = fn (string $tgl, int $qty, int $tempo) => $p->createPurchase([
            'tanggal' => $tgl, 'supplier_id' => $this->sup->id, 'warehouse_id' => $this->wh->id, 'cara_bayar' => 'KREDIT', 'tempo_hari' => $tempo,
            'lines' => [['item_id' => $this->pen->id, 'unit_id' => $this->pcs->id, 'qty' => $qty, 'harga' => 5000]],
        ], $this->admin->id);
        $p1 = $buy('2026-11-01', 10, 10);
        $buy('2026-12-05', 4, 30);
        $p3 = $buy('2026-12-01', 8, 5);
        $p->createReturn(['tanggal' => '2026-12-08', 'supplier_id' => $this->sup->id, 'purchase_id' => $p1->id, 'warehouse_id' => $this->wh->id, 'cara_pengembalian' => 'HUTANG',
            'lines' => [['item_id' => $this->pen->id, 'unit_id' => $this->pcs->id, 'qty' => 2, 'harga' => 5000]]], $this->admin->id);
        $p->makePayment(['tanggal' => '2026-12-10', 'supplier_id' => $this->sup->id, 'cara_bayar' => 'TUNAI',
            'allocations' => [['purchase_id' => $p3->id, 'jumlah' => 15000]]], $this->admin->id);

        // Piutang: J1 50.000 (C-01, sales 1, jt 11-27) dibayar 20.000 pada 12-05; J2 30.000 (C-02, sales 2, jt 2027-01-09)
        $s = app(SalesService::class);
        $j1 = $s->createSale(['tanggal' => '2026-11-20', 'customer_id' => $this->c1->id, 'warehouse_id' => $this->wh->id, 'cara_bayar' => 'KREDIT', 'tempo_hari' => 7,
            'salesperson_id' => $s1->id, 'lines' => [['item_id' => $this->pen->id, 'unit_id' => $this->pcs->id, 'qty' => 5, 'harga' => 10000]]], $this->admin->id);
        $s->createSale(['tanggal' => '2026-12-10', 'customer_id' => $this->c2->id, 'warehouse_id' => $this->wh->id, 'cara_bayar' => 'KREDIT', 'tempo_hari' => 30,
            'salesperson_id' => $s2->id, 'lines' => [['item_id' => $this->pen->id, 'unit_id' => $this->pcs->id, 'qty' => 3, 'harga' => 10000]]], $this->admin->id);
        $s->makePayment(['tanggal' => '2026-12-05', 'customer_id' => $this->c1->id, 'cara_bayar' => 'TUNAI',
            'allocations' => [['sale_id' => $j1->id, 'jumlah' => 20000]]], $this->admin->id);

        // Persediaan
        $inv = app(InventoryService::class);
        $inv->save('MASUK', ['tanggal' => '2026-12-03 10:00', 'warehouse_id' => $this->wh->id,
            'lines' => [['item_id' => $this->hp->id, 'unit_id' => $this->pcs->id, 'qty' => 2, 'harga' => 1000000, 'serials' => ['SN-1', 'SN-2']]]], $this->admin);
        $inv->save('KELUAR', ['tanggal' => '2026-12-06 10:00', 'warehouse_id' => $this->wh->id,
            'lines' => [['item_id' => $this->hp->id, 'unit_id' => $this->pcs->id, 'qty' => 1, 'serials' => ['SN-1']]]], $this->admin);
    }

    private function run7(string $key, string $variant, array $f = []): array
    {
        $def = $this->reg->find($key);
        $this->assertNotNull($def, $key);

        return $def->build($def->normalize($f), $variant)->toArray();
    }

    /** @return array<int,array> */
    private function rows(array $res): array
    {
        return array_merge(...array_map(fn ($s) => $s['rows'], $res['sections'] ?: [['rows' => []]]));
    }

    public function test_hutang_outstanding_and_aging_buckets(): void
    {
        $r = $this->run7('beredar-hutang', 'beredar', ['sampai' => '2026-12-12']);
        $this->assertEqualsWithDelta(85000, $r['grand']['sisa'], 0.01);

        $due = $this->run7('beredar-hutang', 'jatuh_tempo', ['sampai' => '2026-12-12']);
        $this->assertEqualsWithDelta(65000, $due['grand']['sisa'], 0.01); // P2 belum jatuh tempo

        $a = $this->rows($this->run7('umur-hutang', 'umur', ['sampai' => '2026-12-12']))[0];
        $this->assertEqualsWithDelta(20000, $a['belum'], 0.01);
        $this->assertEqualsWithDelta(25000, $a['b1'], 0.01);  // P3: 6 hari
        $this->assertEqualsWithDelta(40000, $a['b2'], 0.01);  // P1: 31 hari
        $this->assertEqualsWithDelta(0, $a['b3'] + $a['b4'], 0.01);
        $this->assertEqualsWithDelta(85000, $a['total'], 0.01);

        // Per tanggal acuan lebih awal: bayar 12-10 belum terjadi, retur 12-08 sudah
        $early = $this->rows($this->run7('umur-hutang', 'umur', ['sampai' => '2026-12-09']))[0];
        $this->assertEqualsWithDelta(80000, $early['b1'], 0.01);
        $this->assertEqualsWithDelta(20000, $early['belum'], 0.01);

        // Sisa jauh ke depan: seluruhnya > 90 hari
        $late = $this->rows($this->run7('umur-hutang', 'umur', ['sampai' => '2027-06-01']))[0];
        $this->assertEqualsWithDelta(85000, $late['b4'], 0.01);
    }

    public function test_piutang_aging_by_sales_and_region(): void
    {
        $a = $this->rows($this->run7('umur-piutang', 'umur', ['sampai' => '2026-12-12']));
        $by = collect($a)->keyBy('pihak_kode');
        $this->assertEqualsWithDelta(30000, $by['C-01']['b1'], 0.01); // 50.000 - 20.000, 15 hari lewat
        $this->assertEqualsWithDelta(30000, $by['C-02']['belum'], 0.01);

        $sales = $this->run7('piutang-sales', 'beredar', ['sampai' => '2026-12-12']);
        $this->assertEqualsWithDelta(60000, $sales['grand']['sisa'], 0.01);
        $titles = collect($sales['sections'])->pluck('title')->all();
        $this->assertContains('SL-1 - Sales Satu', $titles);
        $this->assertContains('SL-2 - Sales Dua', $titles);
        $overdue = $this->run7('piutang-sales', 'jatuh_tempo', ['sampai' => '2026-12-12']);
        $this->assertEqualsWithDelta(30000, $overdue['grand']['sisa'], 0.01);

        $reg = $this->rows($this->run7('piutang-wilayah', 'wilayah', ['sampai' => '2026-12-12']));
        $this->assertEqualsWithDelta(30000, collect($reg)->firstWhere('region', 'Jawa')['sisa'], 0.01);
        $this->assertEqualsWithDelta(30000, collect($reg)->firstWhere('region', 'Bali')['sisa'], 0.01);
        $only = $this->run7('piutang-wilayah', 'wilayah_transaksi', ['sampai' => '2026-12-12', 'wilayah' => (string) Region::where('kode', 'BL')->value('id')]);
        $this->assertEqualsWithDelta(30000, $only['grand']['sisa'], 0.01);
    }

    public function test_hutang_mutation_balances_and_subledger_running_saldo(): void
    {
        $f = ['dari' => '2026-12-01', 'sampai' => '2026-12-31'];
        $m = $this->rows($this->run7('mutasi-hutang', 'mutasi', $f))[0];
        $this->assertEqualsWithDelta(50000, $m['saldo_awal'], 0.01);
        $this->assertEqualsWithDelta(60000, $m['tambah'], 0.01);
        $this->assertEqualsWithDelta(10000, $m['retur'], 0.01);
        $this->assertEqualsWithDelta(15000, $m['bayar'], 0.01);
        $this->assertEqualsWithDelta(85000, $m['saldo_akhir'], 0.01);
        $this->assertEqualsWithDelta($m['saldo_awal'] + $m['tambah'] - $m['retur'] - $m['bayar'], $m['saldo_akhir'], 0.01);

        $b = $this->rows($this->run7('buku-bantu-hutang', 'buku', $f));
        $this->assertSame('Saldo Awal', $b[0]['ket']);
        $this->assertEqualsWithDelta(50000, $b[0]['saldo'], 0.01);
        $this->assertEqualsWithDelta(85000, end($b)['saldo'], 0.01);
    }

    public function test_piutang_mutation_and_document_ledger_status(): void
    {
        $m = $this->rows($this->run7('mutasi-piutang', 'mutasi', ['dari' => '2026-12-01', 'sampai' => '2026-12-31']));
        $c1 = collect($m)->firstWhere('pihak_kode', 'C-01');
        $this->assertEqualsWithDelta(50000, $c1['saldo_awal'], 0.01);
        $this->assertEqualsWithDelta(20000, $c1['bayar'], 0.01);
        $this->assertEqualsWithDelta(30000, $c1['saldo_akhir'], 0.01);

        $open = $this->run7('buku-transaksi-piutang', 'transaksi', ['dari' => '2026-01-01', 'sampai' => '2026-12-31', 'status' => 'belum']);
        $this->assertEqualsWithDelta(60000, $open['grand']['sisa'], 0.01);
        $done = $this->run7('buku-transaksi-hutang', 'transaksi', ['dari' => '2026-01-01', 'sampai' => '2026-12-31', 'status' => 'lunas']);
        $this->assertSame([], $this->rows($done));

        $pay = $this->run7('pembayaran-piutang', 'pembayaran', ['dari' => '2026-12-01', 'sampai' => '2026-12-31']);
        $this->assertEqualsWithDelta(20000, $pay['grand']['total'], 0.01);
        $payH = $this->run7('pembayaran-hutang', 'pembayaran', ['dari' => '2026-12-01', 'sampai' => '2026-12-31']);
        $this->assertEqualsWithDelta(15000, $payH['grand']['total'], 0.01);
    }

    public function test_item_mutation_balances_stock(): void
    {
        $inv = app(InventoryService::class);
        $inv->save('MASUK', ['tanggal' => '2026-12-15 09:00', 'warehouse_id' => $this->wh->id,
            'lines' => [['item_id' => $this->pen->id, 'unit_id' => $this->pcs->id, 'qty' => 20, 'harga' => 5000]]], $this->admin);

        $rows = collect($this->rows($this->run7('mutasi-item', 'mutasi', ['bulan' => '12', 'tahun' => '2026'])))->keyBy('kode');
        $pen = $rows['A-001'];
        // stok awal 100 + pembelian 10+4+8-2(retur) - penjualan 5+3 + masuk 20
        $this->assertEqualsWithDelta($pen['stok_awal'] + $pen['masuk'] - $pen['keluar'], $pen['stok_akhir'], 0.001);

        $nov = collect($this->rows($this->run7('mutasi-item', 'mutasi', ['bulan' => '11', 'tahun' => '2026'])))->keyBy('kode');
        // November: pembelian 10 (11-01), penjualan 5 (11-20)
        $this->assertEqualsWithDelta(100, $nov['A-001']['stok_awal'], 0.001);
        $this->assertEqualsWithDelta(10, $nov['A-001']['masuk'], 0.001);
        $this->assertEqualsWithDelta(5, $nov['A-001']['keluar'], 0.001);
        $this->assertEqualsWithDelta(105, $nov['A-001']['stok_akhir'], 0.001);
        // Desember dimulai dari akhir November
        $this->assertEqualsWithDelta(105, $pen['stok_awal'], 0.001);

        $this->assertArrayHasKey('hpp', $this->rows($this->run7('mutasi-item', 'konversi', ['bulan' => '12', 'tahun' => '2026']))[0]);
        $only = $this->run7('mutasi-item', 'mutasi', ['bulan' => '12', 'tahun' => '2026', 'jenis' => '999999']);
        $this->assertSame([], $this->rows($only));
    }

    public function test_stock_documents_and_opname(): void
    {
        $inv = app(InventoryService::class);
        $inv->save('OPNAME', ['tanggal' => '2026-12-20 09:00', 'warehouse_id' => $this->wh->id,
            'lines' => [['item_id' => $this->pen->id, 'fisik' => 100]]], $this->admin);
        $f = ['dari' => '2026-12-01', 'sampai' => '2026-12-31'];

        $masuk = $this->run7('item-masuk', 'dokumen', $f);
        $this->assertEqualsWithDelta(2, $masuk['grand']['qty'], 0.001);
        $keluar = $this->run7('item-keluar', 'dokumen', $f);
        $this->assertEqualsWithDelta(1, $keluar['grand']['qty'], 0.001);

        $op = $this->rows($this->run7('item-opname', 'opname', $f))[0];
        $this->assertEqualsWithDelta($op['fisik'] - $op['buku'], $op['selisih'], 0.001);
        $this->assertEqualsWithDelta(100, $op['fisik'], 0.001);
        $hp = $this->rows($this->run7('item-opname', 'harga_pokok', $f))[0];
        $this->assertEqualsWithDelta($op['selisih'] * 5000, $hp['nilai_selisih'], 0.01);
        $this->assertCount(1, $this->rows($this->run7('item-opname', 'harian', $f)));
        $this->assertSame([], $this->rows($this->run7('item-transfer', 'dokumen', $f)));
    }

    public function test_serial_tracking_and_history(): void
    {
        $list = collect($this->rows($this->run7('item-serial', 'serial')))->keyBy('serial_number');
        $this->assertCount(2, $list);
        $this->assertSame('Tersedia', $list['SN-2']['status']);
        $this->assertSame('Terjual', $list['SN-1']['status']);
        $this->assertSame(['SN-2'], array_column($this->rows($this->run7('item-serial', 'serial', ['status' => 'available'])), 'serial_number'));

        $hist = $this->rows($this->run7('history-serial', 'history', ['dari' => '2026-12-01', 'sampai' => '2026-12-31', 'serial_dari' => 'SN-1', 'serial_sampai' => 'SN-1']));
        $this->assertSame(['Masuk', 'Keluar'], array_column($hist, 'arah'));
        $this->assertSame(['Item Masuk', 'Item Keluar'], array_column($hist, 'jenis'));
        $this->assertSame([], $this->rows($this->run7('history-serial', 'history', ['dari' => '2026-12-01', 'sampai' => '2026-12-31', 'serial_dari' => 'SN-9'])));
    }

    public function test_permission_and_endpoints(): void
    {
        $this->actingAs($this->admin)->get('/laporan/umur-hutang?tampil=1&sampai=2026-12-12')->assertOk();
        $this->actingAs($this->admin)->get('/laporan/umur-hutang/cetak?sampai=2026-12-12')->assertOk();
        $this->actingAs($this->admin)->get('/laporan/mutasi-item/csv?bulan=12&tahun=2026')->assertOk();

        $group = UserGroup::create(['code' => 'OPS', 'name' => 'Operasional', 'is_super_admin' => false]);
        $user = User::factory()->create(['user_group_id' => $group->id, 'is_active' => true]);
        $this->actingAs($user)->get('/laporan/umur-hutang')->assertForbidden();
    }
}
