<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Brand;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\CustomerPointTransaction;
use App\Models\EMoney;
use App\Models\Item;
use App\Models\ItemPrice;
use App\Models\ItemType;
use App\Models\Region;
use App\Models\Salesperson;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserGroup;
use App\Models\Warehouse;
use App\Services\PurchasingService;
use App\Services\Reports\ReportRegistry;
use App\Services\SalesService;
use Database\Seeders\MasterPendukungSeeder;
use Database\Seeders\MasterRelasiSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Fase 7A - Layanan laporan: akurasi query dan filter laporan Master, Pembelian, Penjualan, Komisi,
 * Pembayaran, Point, dan Grafik Analisa, serta preview / cetak / CSV dan hak akses.
 */
class PhaseSevenAReportsTest extends TestCase
{
    use RefreshDatabase;

    private ReportRegistry $reg;
    private User $admin;
    private Warehouse $wh;
    private Unit $pcs;
    private Item $pen;
    private Item $buku;
    private Item $jasa;
    private Customer $c1;
    private Customer $c2;
    private Supplier $sup;
    private Salesperson $s1;
    private Salesperson $s2;
    private Region $jawa;
    private Region $bali;
    private Bank $bank;
    private EMoney $emoney;
    private Sale $sale1;
    private Sale $sale2;
    private Sale $sale3;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RbacSeeder::class, MasterPendukungSeeder::class, MasterRelasiSeeder::class]);
        $this->reg = app(ReportRegistry::class);
        $this->admin = User::where('username', 'admin')->firstOrFail();
        $this->wh = Warehouse::where('kode', 'UTM')->firstOrFail();
        $this->pcs = Unit::where('kode', 'PCS')->firstOrFail();

        $atk = ItemType::create(['kode' => 'ATK', 'nama' => 'Alat Tulis']);
        $brand = Brand::create(['kode' => 'MRK', 'nama' => 'Merek Satu']);
        $this->sup = Supplier::create(['kode' => 'S-01', 'nama' => 'Supplier Satu', 'is_active' => true]);
        $this->jawa = Region::create(['kode' => 'JW', 'nama' => 'Jawa']);
        $this->bali = Region::create(['kode' => 'BL', 'nama' => 'Bali']);
        $this->c1 = Customer::create(['kode' => 'C-01', 'nama' => 'Pelanggan Satu', 'region_id' => $this->jawa->id, 'is_active' => true]);
        $this->c2 = Customer::create(['kode' => 'C-02', 'nama' => 'Pelanggan Dua', 'region_id' => $this->bali->id, 'is_active' => true]);
        $this->s1 = Salesperson::create(['kode' => 'SL-1', 'nama' => 'Sales Satu', 'komisi_persen' => 0, 'is_active' => true]);
        $this->s2 = Salesperson::create(['kode' => 'SL-2', 'nama' => 'Sales Dua', 'komisi_persen' => 0, 'is_active' => true]);
        $this->bank = Bank::query()->firstOrFail();
        $this->emoney = EMoney::query()->firstOrFail();

        $base = ['tipe' => 'barang', 'base_unit_id' => $this->pcs->id, 'warehouse_id' => $this->wh->id, 'is_active' => true, 'price_mode' => 'single'];
        $this->pen = Item::create($base + ['kode' => 'A-001', 'nama' => 'Pulpen', 'item_type_id' => $atk->id, 'brand_id' => $brand->id, 'supplier_id' => $this->sup->id,
            'stok_awal' => 100, 'harga_pokok' => 6000, 'harga_jual_default' => 10000]);
        $this->buku = Item::create($base + ['kode' => 'B-001', 'nama' => 'Buku', 'stok_awal' => 0, 'harga_pokok' => 0, 'harga_jual_default' => 0]);
        $this->jasa = Item::create(['tipe' => 'jasa', 'kode' => 'J-001', 'nama' => 'Jasa Antar', 'base_unit_id' => $this->pcs->id, 'is_active' => true,
            'harga_jual_default' => 5000, 'price_mode' => 'single']);

        $purchasing = app(PurchasingService::class);
        $purchasing->createPurchase([
            'tanggal' => '2026-12-02', 'supplier_id' => $this->sup->id, 'warehouse_id' => $this->wh->id, 'cara_bayar' => 'KREDIT', 'tempo_hari' => 10,
            'lines' => [['item_id' => $this->pen->id, 'unit_id' => $this->pcs->id, 'qty' => 10, 'harga' => 5000]],
        ], $this->admin->id);
        $purchasing->createPurchase([
            'tanggal' => '2026-12-20', 'supplier_id' => $this->sup->id, 'warehouse_id' => $this->wh->id, 'cara_bayar' => 'TUNAI',
            'lines' => [['item_id' => $this->pen->id, 'unit_id' => $this->pcs->id, 'qty' => 4, 'harga' => 5000]],
        ], $this->admin->id);
        $purchasing->savePO([
            'tanggal' => '2026-12-01', 'supplier_id' => $this->sup->id, 'warehouse_id' => $this->wh->id,
            'lines' => [['item_id' => $this->pen->id, 'unit_id' => $this->pcs->id, 'qty' => 20, 'harga' => 5000]],
        ], $this->admin->id);

        $svc = app(SalesService::class);
        $line = fn (int $qty) => [['item_id' => $this->pen->id, 'unit_id' => $this->pcs->id, 'qty' => $qty, 'harga' => 10000]];
        // Sale 1 (BO, kena PPN, dua sales 60/40): 10 x 10.000 + 11% = 111.000
        $this->sale1 = $svc->createSale(['tanggal' => '2026-12-05', 'customer_id' => $this->c1->id, 'warehouse_id' => $this->wh->id, 'cara_bayar' => 'TUNAI',
            'pajak_persen' => 11, 'lines' => $line(10), 'sales' => [['salesperson_id' => $this->s1->id, 'porsi_persen' => 60], ['salesperson_id' => $this->s2->id, 'porsi_persen' => 40]],
        ], $this->admin->id);
        // Sale 2 (BO, c2, sales 1): 5 x 10.000 = 50.000
        $this->sale2 = $svc->createSale(['tanggal' => '2026-12-12', 'customer_id' => $this->c2->id, 'warehouse_id' => $this->wh->id, 'cara_bayar' => 'TUNAI',
            'lines' => $line(5), 'salesperson_id' => $this->s1->id], $this->admin->id);
        // Sale 3 (Kasir, c1, split Debit 30.000 + E-Money 20.000 + tunai 20.000): 7 x 10.000 = 70.000
        $this->sale3 = $svc->createSale(['tanggal' => '2026-12-12', 'channel' => 'KASIR', 'customer_id' => $this->c1->id, 'warehouse_id' => $this->wh->id,
            'lines' => $line(7), 'payments' => [
                ['metode' => 'DEBIT', 'jumlah' => 30000, 'bank_id' => $this->bank->id, 'no_ref' => '1234'],
                ['metode' => 'EMONEY', 'jumlah' => 20000, 'e_money_id' => $this->emoney->id],
                ['metode' => 'TUNAI', 'jumlah' => 20000],
            ]], $this->admin->id);
        // Retur 2 pcs dari sale 2 (20.000)
        $si = $this->sale2->items()->first();
        $svc->createReturn(['tanggal' => '2026-12-14', 'customer_id' => $this->c2->id, 'warehouse_id' => $this->wh->id, 'sale_id' => $this->sale2->id,
            'lines' => [['item_id' => $this->pen->id, 'unit_id' => $this->pcs->id, 'qty' => 2, 'harga' => 10000, 'ref_id' => $si->id]]], $this->admin->id);

        CustomerPointTransaction::create(['customer_id' => $this->c1->id, 'no_transaksi' => 'P-1', 'tipe' => 'EARN', 'tanggal' => '2026-12-05', 'total_transaksi' => 100000, 'points' => 10]);
        CustomerPointTransaction::create(['customer_id' => $this->c1->id, 'no_transaksi' => 'P-2', 'tipe' => 'REDEEM', 'tanggal' => '2026-12-15', 'total_transaksi' => 0, 'points' => -4]);
    }

    private function run7(string $key, string $variant, array $f = []): array
    {
        $def = $this->reg->find($key);
        $f += ['dari' => '2026-12-01', 'sampai' => '2026-12-31'];

        return $def->build($def->normalize($f), $variant)->toArray();
    }

    private function rows(array $res): array
    {
        return collect($res['sections'])->flatMap(fn ($s) => $s['rows'])->values()->all();
    }

    // ------------------------------------------------------------------ Master

    public function test_item_report_stock_price_and_filters(): void
    {
        $res = $this->run7('data-item', 'harga_pokok');
        $pen = collect($this->rows($res))->firstWhere('kode', 'A-001');
        // stok awal 100 + beli 14 - jual 22 + retur 2 = 94
        $this->assertEquals(94, $pen['stok']);
        $this->assertEqualsWithDelta(94 * $pen['harga_pokok'], $pen['nilai'], 0.01); // HPP rata-rata mengikuti pembelian

        // tanpa stok kosong: Buku (stok 0) tidak tampil
        $kode = collect($this->rows($this->run7('data-item', 'harga_pokok', ['tampil_kosong' => '0'])))->pluck('kode');
        $this->assertFalse($kode->contains('B-001'));
        $this->assertTrue($kode->contains('A-001'));

        // tanpa harga: Buku saja; rentang kode
        $this->assertEquals(['B-001'], collect($this->rows($this->run7('data-item', 'tanpa_harga')))->pluck('kode')->all());
        $this->assertEquals(['B-001'], collect($this->rows($this->run7('data-item', 'lengkap', ['item_dari' => 'B-001', 'item_sampai' => 'B-999', 'tampil_kosong' => '1'])))->pluck('kode')->all());
        // urut kode menurun
        $this->assertEquals('J-001', $this->rows($this->run7('data-item', 'lengkap', ['arah' => 'desc']))[0]['kode']);
    }

    public function test_multi_price_and_partner_lists(): void
    {
        $tier = Item::create(['tipe' => 'barang', 'base_unit_id' => $this->pcs->id, 'kode' => 'M-001', 'nama' => 'Multi', 'price_mode' => 'qty', 'is_active' => true]);
        ItemPrice::create(['item_id' => $tier->id, 'mode' => 'qty', 'min_qty' => 1, 'max_qty' => 9, 'harga_jual' => 1000]);
        ItemPrice::create(['item_id' => $tier->id, 'mode' => 'qty', 'min_qty' => 10, 'max_qty' => 99, 'harga_jual' => 900]);
        $rows = $this->rows($this->run7('data-item-multi-harga', 'qty'));
        $this->assertCount(2, $rows);
        $this->assertEquals([1000, 900], collect($rows)->pluck('harga_jual')->all());
        $this->assertEmpty($this->rows($this->run7('data-item-multi-harga', 'level')));

        $this->assertEquals(['C-02'], collect($this->rows($this->run7('data-pelanggan', 'customer', ['kode_dari' => 'C-02', 'kode_sampai' => 'C-02'])))->pluck('kode')->all());
        $this->assertEquals(['SL-2', 'SL-1'], collect($this->rows($this->run7('data-sales', 'sales', ['arah' => 'desc'])))->pluck('kode')->all());
        $this->assertContains('S-01', collect($this->rows($this->run7('data-supplier', 'supplier')))->pluck('kode')->all());
    }

    // ------------------------------------------------------------------ Pembelian

    public function test_purchase_reports_filter_totals_and_detail_grouping(): void
    {
        $rekap = $this->run7('pembelian', 'rekap');
        $this->assertEquals(2, $rekap['row_count']);
        $this->assertEquals(70000, $rekap['grand']['total']); // 50.000 + 20.000

        $this->assertEquals(1, $this->run7('pembelian', 'rekap', ['dari' => '2026-12-15'])['row_count']); // hanya 20 Des
        $this->assertEquals(0, $this->run7('pembelian', 'rekap', ['pihak_dari' => 'S-99'])['row_count']);
        $this->assertEquals(2, $this->run7('pembelian', 'rekap', ['gudang' => (string) $this->wh->id, 'user' => (string) $this->admin->id])['row_count']);

        $detail = $this->run7('pembelian', 'detail');
        $this->assertCount(2, $detail['sections']);              // satu seksi per dokumen
        $this->assertEquals(50000, $detail['sections'][0]['subtotal']['subtotal']);
        $this->assertEquals(70000, $detail['grand']['subtotal']);

        $harian = $this->run7('pembelian', 'harian');
        $this->assertEquals(['2026-12-02', '2026-12-20'], collect($harian['sections'][0]['rows'])->pluck('tanggal')->map(fn ($d) => substr($d, 0, 10))->all());

        $perItem = $this->run7('pembelian-per-item', 'item');
        $this->assertEquals(14, $perItem['grand']['qty']);
        $this->assertEquals(70000, $perItem['grand']['nilai']);
        $this->assertEquals(0, $this->run7('pembelian-per-item', 'item', ['tipe' => ['jasa']])['row_count']);

        $po = $this->run7('pesanan-pembelian', 'rekap');
        $this->assertEquals(1, $po['row_count']);
        $this->assertEquals(0, $this->run7('pesanan-pembelian', 'rekap', ['diterima' => 'selesai'])['row_count']);
    }

    // ------------------------------------------------------------------ Penjualan

    public function test_sales_report_variants_are_consistent(): void
    {
        $rekap = $this->run7('penjualan', 'rekap');
        $this->assertEquals(3, $rekap['row_count']);
        $this->assertEquals(111000 + 50000 + 70000, $rekap['grand']['total']);
        $this->assertEquals(2, $this->run7('penjualan', 'rekap', ['modul' => 'BACKOFFICE'])['row_count']);
        $this->assertEquals(1, $this->run7('penjualan', 'rekap', ['modul' => 'KASIR'])['row_count']);
        $this->assertEquals(1, $this->run7('penjualan', 'rekap', ['pajak' => '1'])['row_count']);
        $this->assertEquals(2, $this->run7('penjualan', 'rekap', ['sales_1' => (string) $this->s1->id])['row_count']);
        $this->assertEquals(1, $this->run7('penjualan', 'rekap', ['sales_2' => (string) $this->s2->id])['row_count']);
        $this->assertEquals(0, $this->run7('penjualan', 'rekap', ['sales_2' => (string) $this->s1->id])['row_count']); // s1 hanya urutan 1

        // Per pelanggan: rekap & detail sama totalnya
        $pr = $this->run7('penjualan', 'pelanggan_rekap');
        $this->assertEquals($rekap['grand']['total'], $pr['grand']['total']);
        $this->assertEquals(111000 + 70000, collect($pr['sections'][0]['rows'])->firstWhere('pihak_kode', 'C-01')['total']);
        $pd = $this->run7('penjualan', 'pelanggan_detail');
        $this->assertCount(2, $pd['sections']);
        $this->assertEquals($rekap['grand']['total'], $pd['grand']['total']);

        // Per sales: porsi 60/40 membagi sale 1; total seluruh sales = total penjualan
        $sr = $this->run7('penjualan', 'sales_rekap');
        $this->assertEquals($rekap['grand']['total'], $sr['grand']['total']);
        $byName = collect($this->rows($sr))->keyBy('sales_nama');
        $this->assertEquals(111000 * 0.6 + 50000, $byName['Sales Satu']['total']);
        $this->assertEquals(111000 * 0.4, $byName['Sales Dua']['total']);
        $this->assertEquals(70000, $byName['(Tanpa Sales)']['total']);
        $this->assertEquals($rekap['grand']['total'], $this->run7('penjualan', 'sales_detail')['grand']['total']);
        $this->assertEquals($rekap['grand']['total'], $this->run7('penjualan', 'sales_pelanggan')['grand']['total']);

        $harian = $this->rows($this->run7('penjualan', 'harian'));
        $this->assertEquals(2, collect($harian)->firstWhere('jumlah', 2)['jumlah']);

        $so = $this->run7('pesanan-penjualan', 'rekap');
        $this->assertEquals(0, $so['row_count']);
    }

    public function test_sale_per_supplier_report_matches_item_totals(): void
    {
        $det = $this->run7('penjualan-per-supplier', 'detail');
        $glo = $this->run7('penjualan-per-supplier', 'global');
        $this->assertEquals(22, $det['grand']['qty']);
        $this->assertEquals(220000, $det['grand']['nilai']);
        $this->assertEquals(22, $glo['grand']['qty']);
        $this->assertEquals(220000, $glo['grand']['nilai']);
        $this->assertEquals(0, $this->run7('penjualan-per-supplier', 'global', ['dari' => '2025-01-01', 'sampai' => '2025-01-31'])['row_count']);
    }

    public function test_sale_item_and_return_item_reports(): void
    {
        $per = $this->run7('penjualan-per-item', 'item');
        $this->assertEquals(22, $per['grand']['qty']);
        $this->assertEquals(220000, $per['grand']['nilai']);

        $jenis = $this->run7('penjualan-per-item', 'jenis');
        $this->assertEquals('Alat Tulis', $jenis['sections'][0]['title']);
        $merek = $this->run7('penjualan-per-item', 'merek');
        $this->assertEquals('Merek Satu', $merek['sections'][0]['title']);
        $pel = $this->run7('penjualan-per-item', 'pelanggan');
        $this->assertEquals(['Pelanggan Dua', 'Pelanggan Satu'], collect($pel['sections'])->pluck('title')->all());
        $sales = $this->run7('penjualan-per-item', 'sales');
        $this->assertEquals(22, $sales['grand']['qty']); // porsi membagi qty, total tetap
        $this->assertEquals(22, $this->run7('penjualan-per-item', 'sales_supplier')['grand']['qty']);
        $this->assertEquals(220000, $this->run7('penjualan-per-item', 'sales_pelanggan')['grand']['nilai']);
        $this->assertEquals(0, $this->run7('penjualan-per-item', 'item', ['sales' => (string) $this->s2->id, 'pihak_dari' => 'C-02'])['row_count']);
        $this->assertEquals(10, $this->run7('penjualan-per-item', 'item', ['sales' => (string) $this->s2->id])['grand']['qty']);

        $ret = $this->run7('retur-penjualan-per-item', 'item');
        $this->assertEquals(2, $ret['grand']['qty']);
        $this->assertEquals(20000, $ret['grand']['nilai']);
        $this->assertEquals(2, $this->run7('retur-penjualan-per-item', 'sales', ['sales' => (string) $this->s1->id])['grand']['qty']);

        $retur = $this->run7('retur-penjualan', 'rekap');
        $this->assertEquals(20000, $retur['grand']['total']);
        $this->assertEquals(1, $this->run7('retur-penjualan', 'detail')['row_count']);
        $this->assertEquals(0, $this->run7('retur-penjualan', 'rekap', ['sales_1' => (string) $this->s2->id])['row_count']);
    }

    public function test_region_commission_payment_and_point_reports(): void
    {
        $wil = collect($this->rows($this->run7('penjualan-wilayah', 'rekap_wilayah')))->keyBy('wilayah');
        $this->assertEquals(181000, $wil['Jawa']['total']);
        $this->assertEquals(50000, $wil['Bali']['total']);
        $this->assertEquals(1, $this->run7('penjualan-wilayah', 'detail_wilayah', ['wilayah' => (string) $this->bali->id])['row_count']);
        $this->assertEquals(3, $this->run7('penjualan-wilayah', 'rekap_sub')['grand']['jumlah']);
        $jm = $this->run7('penjualan-wilayah-jenis-merek', 'rekap_wilayah');
        $this->assertEquals(22, $jm['grand']['qty']);
        $this->assertEquals(220000, $this->run7('penjualan-wilayah-jenis-merek', 'detail_sub')['grand']['nilai']);

        // Komisi: item tanpa komisi => 0; struktur rekap per sales
        $kom = $this->run7('komisi-sales', 'rekap');
        $this->assertEquals(2, $kom['row_count']);
        $this->assertEquals(3, $this->run7('komisi-sales', 'detail')['row_count']); // sale 1 (2 sales) + sale 2
        $this->assertEquals(1, $this->run7('komisi-sales', 'rekap', ['sales_1' => (string) $this->s2->id])['row_count']);

        $kartu = $this->run7('pembayaran-kartu', 'rekap');
        $this->assertEquals(30000, $kartu['grand']['nilai']);
        $this->assertEquals(1, $this->run7('pembayaran-kartu', 'detail')['row_count']);
        $em = $this->run7('pembayaran-emoney', 'rekap');
        $this->assertEquals(20000, $em['grand']['nilai']);
        $this->assertEquals(0, $this->run7('pembayaran-emoney', 'detail', ['dari' => '2026-11-01', 'sampai' => '2026-11-30'])['row_count']);

        // Point otomatis dari penjualan ikut terhitung selain dua transaksi point manual di setUp.
        $pt = collect($this->rows($this->run7('point-pelanggan', 'akumulasi')))->keyBy('kode');
        $this->assertGreaterThanOrEqual(10, $pt['C-01']['perolehan']);
        $this->assertEquals(4, $pt['C-01']['pemakaian']);
        $this->assertEqualsWithDelta($pt['C-01']['perolehan'] - 4, $pt['C-01']['saldo'], 0.001);
        $this->assertEquals(0, $pt['C-02']['pemakaian']);
        $this->assertEquals(0, $this->run7('point-pelanggan', 'bulan', ['pelanggan_dari' => 'C-02', 'pelanggan_sampai' => 'C-02'])['grand']['pemakaian']);
    }

    // ------------------------------------------------------------------ Grafik

    public function test_chart_reports(): void
    {
        $top = $this->run7('grafik-penjualan-item', 'grafik-penjualan-item', ['jumlah' => '5']);
        $this->assertEquals('hbar', $top['chart']['type']);
        $this->assertEquals(20, $top['grand']['qty']);       // 22 terjual - 2 retur (Kurangi Retur aktif)
        $this->assertEquals(22, $this->run7('grafik-penjualan-item', 'grafik-penjualan-item', ['kurangi_retur' => '0'])['grand']['qty']);
        $this->assertEquals(7, $this->run7('grafik-penjualan-item', 'grafik-penjualan-item', ['modul' => 'KASIR', 'kurangi_retur' => '0'])['grand']['qty']);

        $harian = $this->run7('grafik-penjualan-harian', 'grafik-penjualan-harian', ['bulan' => '12', 'tahun' => '2026']);
        $this->assertCount(31, $harian['chart']['labels']);
        $this->assertEquals(231000, $harian['grand']['total']);
        $this->assertEquals(211000, $this->run7('grafik-penjualan-harian', 'grafik-penjualan-harian', ['bulan' => '12', 'tahun' => '2026', 'kurangi_retur' => '1'])['grand']['total']);

        $bulanan = $this->run7('grafik-penjualan-bulanan', 'grafik-penjualan-bulanan', ['tahun' => '2026']);
        $this->assertCount(12, $bulanan['chart']['labels']);
        $this->assertEquals(231000, $bulanan['chart']['series'][0]['data'][11]);

        $dtg = $this->run7('grafik-kedatangan-pelanggan', 'grafik-kedatangan-pelanggan', ['bulan' => '12', 'tahun' => '2026']);
        $this->assertEquals(3, $dtg['grand']['transaksi']);
        $this->assertEquals(24, count($this->run7('grafik-kedatangan-pelanggan', 'grafik-kedatangan-pelanggan', ['bulan' => '12', 'tahun' => '2026', 'rentang' => 'jam'])['chart']['labels']));
    }

    public function test_every_report_variant_builds_with_default_filters(): void
    {
        foreach ($this->reg->all() as $key => $def) {
            foreach (array_keys($def->variants()) as $variant) {
                $res = $def->build($def->normalize([]), $variant)->toArray();
                $this->assertArrayHasKey('columns', $res, "{$key}/{$variant}");
                $this->assertNotEmpty($res['columns'], "{$key}/{$variant}");
            }
        }
        $this->assertCount(60, $this->reg->all()); // 59 + Penjualan per Supplier (iPos)
    }

    // ------------------------------------------------------------------ HTTP: preview, cetak, CSV, hak akses

    public function test_preview_print_and_csv_endpoints(): void
    {
        $q = '?tampil=1&dari=2026-12-01&sampai=2026-12-31&jenis_laporan=rekap';
        $this->actingAs($this->admin)->get('/laporan/penjualan'.$q)->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Laporan/Halaman')->where('report.key', 'penjualan')
                ->where('result.row_count', 3)->where('result.grand.total', 231000));
        $this->actingAs($this->admin)->get('/laporan/penjualan')->assertInertia(fn (Assert $p) => $p->where('result', null));
        $this->actingAs($this->admin)->get('/laporan/penjualan/cetak'.$q)->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Laporan/Cetak')->where('result.row_count', 3));

        $csv = $this->actingAs($this->admin)->get('/laporan/penjualan/csv'.$q);
        $csv->assertOk();
        $body = $csv->streamedContent();
        $this->assertStringContainsString('"No Transaksi";Tanggal', $body);
        $this->assertStringContainsString('Grand Total', $body);
        $this->assertStringContainsString('231000', $body);

        $this->actingAs($this->admin)->get('/laporan/tidak-ada')->assertNotFound();
    }

    public function test_report_requires_permission(): void
    {
        $group = UserGroup::create(['code' => 'TL', 'name' => 'Tanpa Laporan', 'is_super_admin' => false]);
        $user = User::factory()->create(['user_group_id' => $group->id, 'is_active' => true]);
        $this->actingAs($user)->get('/laporan/penjualan')->assertForbidden();
        $this->actingAs($user)->get('/laporan/penjualan/csv')->assertForbidden();
    }
}
