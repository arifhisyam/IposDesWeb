<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Reports\ReportRegistry;
use Database\Seeders\AccountSeeder;
use Database\Seeders\MasterPendukungSeeder;
use Database\Seeders\MasterRelasiSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Smoke test: setiap halaman GET (tanpa parameter) dan setiap laporan (semua varian, tampil/cetak/CSV)
 * harus bisa dibuka admin tanpa error server (5xx).
 */
class SmokeAllPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->seed([RbacSeeder::class, MasterPendukungSeeder::class, MasterRelasiSeeder::class, AccountSeeder::class]);
        $this->admin = User::query()->where('username', 'admin')->firstOrFail();
    }

    public function test_semua_halaman_get_tanpa_parameter_tidak_error_server(): void
    {
        $failures = [];
        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (! in_array('GET', $route->methods(), true) || str_contains($uri, '{') || str_starts_with($uri, '_') || in_array($uri, ['logout', 'up'], true)) {
                continue;
            }
            $res = $this->actingAs($this->admin)->get('/'.ltrim($uri, '/'));
            if ($res->getStatusCode() >= 500) {
                $failures[] = "$uri => {$res->getStatusCode()} ".mb_substr((string) ($res->exception?->getMessage() ?? ''), 0, 300);
            }
        }
        $this->assertSame([], $failures, implode("\n", $failures));
    }

    public function test_semua_laporan_semua_varian_tampil_cetak_csv_tidak_error_server(): void
    {
        $failures = [];
        $period = ['dari' => '2026-01-01', 'sampai' => '2026-12-31', 'tanggal' => '2026-12-15', 'tahun' => 2026, 'bulan' => 12];
        foreach (app(ReportRegistry::class)->all() as $key => $def) {
            foreach (array_keys($def->variants()) as $variant) {
                $q = $period + ['jenis_laporan' => $variant];
                foreach (["/laporan/$key", "/laporan/$key/cetak", "/laporan/$key/csv"] as $i => $url) {
                    $res = $this->actingAs($this->admin)->get($url.'?'.http_build_query($i === 0 ? $q + ['tampil' => 1] : $q));
                    if ($res->getStatusCode() >= 400) {
                        $failures[] = "$url [$variant] => {$res->getStatusCode()} ".mb_substr((string) ($res->exception?->getMessage() ?? ''), 0, 300);
                    }
                    if ($i === 2 && $res->getStatusCode() === 200) {
                        $res->streamedContent();
                    }
                }
            }
        }
        $this->assertSame([], $failures, implode("\n", $failures));
    }

    /** Isi data transaksi lengkap lalu buka semua halaman ber-parameter (edit/cetak/struk) dan laporan. */
    public function test_halaman_berparameter_dan_laporan_dengan_data_tidak_error_server(): void
    {
        $a = $this->admin;
        $wh = \App\Models\Warehouse::query()->where('kode', 'UTM')->firstOrFail();
        $wh2 = \App\Models\Warehouse::query()->create(['kode' => 'GD2', 'keterangan' => 'Gudang 2', 'is_active' => true]);
        $pcs = \App\Models\Unit::query()->where('kode', 'PCS')->firstOrFail();
        $sup = \App\Models\Supplier::query()->create(['kode' => 'S-01', 'nama' => 'Supplier Satu', 'is_active' => true]);
        $cust = \App\Models\Customer::query()->create(['kode' => 'C-01', 'nama' => 'Pelanggan Satu', 'is_active' => true]);
        $sp = \App\Models\Salesperson::query()->create(['kode' => 'SL-1', 'nama' => 'Sales Satu', 'komisi_persen' => 2, 'is_active' => true]);
        $item = \App\Models\Item::query()->create(['tipe' => 'barang', 'kode' => 'A-001', 'nama' => 'Pulpen', 'base_unit_id' => $pcs->id, 'warehouse_id' => $wh->id,
            'supplier_id' => $sup->id, 'is_active' => true, 'price_mode' => 'single', 'stok_awal' => 0, 'harga_pokok' => 5000, 'harga_jual_default' => 10000]);
        $line = fn (int $qty, int $harga) => [['item_id' => $item->id, 'unit_id' => $pcs->id, 'qty' => $qty, 'harga' => $harga]];

        $inv = app(\App\Services\InventoryService::class);
        $docs['saldo-awal'] = $inv->save('SALDO_AWAL', ['tanggal' => '2026-12-01', 'akun_kode' => '5-2200',
            'lines' => [['item_id' => $item->id, 'warehouse_id' => $wh->id, 'unit_id' => $pcs->id, 'qty' => 50, 'harga' => 5000]]], $a);
        $docs['item-masuk'] = $inv->save('MASUK', ['tanggal' => '2026-12-03', 'warehouse_id' => $wh->id, 'lines' => $line(5, 5000)], $a);
        $docs['item-keluar'] = $inv->save('KELUAR', ['tanggal' => '2026-12-04', 'warehouse_id' => $wh->id, 'lines' => $line(2, 5000)], $a);
        $docs['transfer'] = $inv->save('TRANSFER', ['tanggal' => '2026-12-05', 'warehouse_id' => $wh->id, 'warehouse_to_id' => $wh2->id, 'lines' => $line(3, 5000)], $a);
        $docs['opname'] = $inv->save('OPNAME', ['tanggal' => '2026-12-06', 'warehouse_id' => $wh->id, 'lines' => [['item_id' => $item->id, 'unit_id' => $pcs->id, 'fisik' => 49]]], $a);

        $buy = app(\App\Services\PurchasingService::class);
        $po = $buy->savePO(['tanggal' => '2026-12-02', 'supplier_id' => $sup->id, 'warehouse_id' => $wh->id, 'lines' => $line(20, 5000)], $a->id);
        $purchase = $buy->createPurchase(['tanggal' => '2026-12-07', 'supplier_id' => $sup->id, 'warehouse_id' => $wh->id, 'cara_bayar' => 'KREDIT', 'tempo_hari' => 30, 'lines' => $line(10, 5000)], $a->id);
        $pret = $buy->createReturn(['tanggal' => '2026-12-08', 'supplier_id' => $sup->id, 'warehouse_id' => $wh->id, 'purchase_id' => $purchase->id,
            'lines' => [['item_id' => $item->id, 'unit_id' => $pcs->id, 'qty' => 1, 'harga' => 5000, 'ref_id' => $purchase->items()->first()->id]]], $a->id);
        $debtPay = $buy->makePayment(['tanggal' => '2026-12-09', 'supplier_id' => $sup->id, 'cara_bayar' => 'TUNAI', 'allocations' => [['purchase_id' => $purchase->id, 'jumlah' => 10000]]], $a->id);

        $sales = app(\App\Services\SalesService::class);
        $so = $sales->saveSO(['tanggal' => '2026-12-09', 'customer_id' => $cust->id, 'warehouse_id' => $wh->id, 'salesperson_id' => $sp->id, 'lines' => $line(3, 10000)], $a->id);
        $sale = $sales->createSale(['tanggal' => '2026-12-10', 'customer_id' => $cust->id, 'warehouse_id' => $wh->id, 'cara_bayar' => 'KREDIT', 'tempo_hari' => 30,
            'salesperson_id' => $sp->id, 'lines' => $line(5, 10000)], $a->id);
        $kasir = $sales->createSale(['tanggal' => '2026-12-10', 'channel' => 'KASIR', 'customer_id' => $cust->id, 'warehouse_id' => $wh->id,
            'lines' => $line(2, 10000), 'payments' => [['metode' => 'TUNAI', 'jumlah' => 20000]]], $a->id);
        $sret = $sales->createReturn(['tanggal' => '2026-12-11', 'customer_id' => $cust->id, 'warehouse_id' => $wh->id, 'sale_id' => $sale->id,
            'lines' => [['item_id' => $item->id, 'unit_id' => $pcs->id, 'qty' => 1, 'harga' => 10000, 'ref_id' => $sale->items()->first()->id]]], $a->id);
        $recPay = $sales->makePayment(['tanggal' => '2026-12-12', 'customer_id' => $cust->id, 'cara_bayar' => 'TUNAI', 'allocations' => [['sale_id' => $sale->id, 'jumlah' => 10000]]], $a->id);

        $kas = \App\Models\Account::query()->detail()->where('kelompok', 'ASET')->orderBy('kode')->first();
        $lain = \App\Models\Account::query()->detail()->where('kelompok', 'ASET')->where('kode', '!=', $kas->kode)->orderBy('kode')->first();
        $biaya = \App\Models\Account::query()->detail()->where('kelompok', 'BEBAN')->orderBy('kode')->first();
        $pend = \App\Models\Account::query()->detail()->where('kelompok', 'PENDAPATAN')->orderBy('kode')->first() ?? $biaya;
        $cash = app(\App\Services\CashTransactionService::class);
        $kasMasuk = $cash->save('MASUK', ['tanggal' => '2026-12-13', 'account_kode' => $kas->kode, 'lines' => [['account_kode' => $pend->kode, 'jumlah' => 1000]]], $a);
        $kasKeluar = $cash->save('KELUAR', ['tanggal' => '2026-12-13', 'account_kode' => $kas->kode, 'lines' => [['account_kode' => $biaya->kode, 'jumlah' => 500]]], $a);
        [$kasA, $kasB] = $cash->cashAccountCodes();
        $kasTransfer = $cash->save('TRANSFER', ['tanggal' => '2026-12-13', 'account_kode' => $kasA, 'account_tujuan' => $kasB, 'jumlah' => 200], $a);
        $jurnal = app(\App\Services\ManualJournalService::class)->create(['tanggal' => '2026-12-14', 'keterangan' => 'Penyesuaian', 'lines' => [
            ['account_kode' => $biaya->kode, 'debit' => 300], ['account_kode' => $lain->kode, 'kredit' => 300]]], $a);

        $urls = [
            "/akuntansi/jurnal/{$jurnal->id}/edit", "/akuntansi/kas-masuk/{$kasMasuk->id}/edit",
            "/akuntansi/kas-keluar/{$kasKeluar->id}/edit", "/akuntansi/kas-transfer/{$kasTransfer->id}/edit",
            "/master/item/{$item->id}/edit",
            "/pembelian/po/{$po->id}/edit", "/pembelian/po/{$po->id}/cetak",
            "/pembelian/beli/{$purchase->id}/edit", "/pembelian/beli/{$purchase->id}/cetak",
            "/pembelian/retur/{$pret->id}/edit", "/pembelian/retur/{$pret->id}/cetak",
            "/pembelian/hutang/{$debtPay->id}/edit", "/pembelian/hutang/{$debtPay->id}/cetak",
            "/pembelian/lookup/faktur/{$purchase->id}", "/pembelian/lookup/item/{$item->id}/detail", "/pembelian/lookup/po/{$po->id}",
            "/penjualan/so/{$so->id}/edit", "/penjualan/so/{$so->id}/cetak",
            "/penjualan/jual/{$sale->id}/edit", "/penjualan/jual/{$sale->id}/cetak",
            "/penjualan/retur/{$sret->id}/edit", "/penjualan/retur/{$sret->id}/cetak",
            "/penjualan/piutang/{$recPay->id}/edit", "/penjualan/piutang/{$recPay->id}/cetak",
            "/penjualan/kasir/{$kasir->id}/struk", "/penjualan/kasir/point/{$cust->id}",
            "/penjualan/lookup/faktur/{$sale->id}", "/penjualan/lookup/so/{$so->id}",
        ];
        foreach ($docs as $slug => $doc) {
            $urls[] = "/persediaan/$slug/{$doc->id}/edit";
            $urls[] = "/persediaan/$slug/{$doc->id}/cetak";
        }
        foreach (['item', 'supplier', 'pelanggan'] as $e) {
            $urls[] = "/pengaturan/import/$e";
        }
        foreach (['item', 'supplier', 'pelanggan', 'saldo_hutang', 'saldo_piutang'] as $e) {
            $urls[] = "/pengaturan/import/$e/contoh";
        }
        foreach (Route::getRoutes() as $route) {   // halaman daftar juga dibuka ulang dengan data
            if (in_array('GET', $route->methods(), true) && ! str_contains($route->uri(), '{') && ! str_starts_with($route->uri(), '_') && ! in_array($route->uri(), ['logout', 'up'], true)) {
                $urls[] = '/'.ltrim($route->uri(), '/');
            }
        }

        $failures = [];
        foreach ($urls as $url) {
            $res = $this->actingAs($a)->get($url);
            // 422 = endpoint lookup yang wajib diberi parameter (validasi berjalan normal).
            if ($res->getStatusCode() >= 400 && $res->getStatusCode() !== 422) {
                $failures[] = "$url => {$res->getStatusCode()} ".mb_substr((string) ($res->exception?->getMessage() ?? ''), 0, 300);
            }
        }

        $period = ['dari' => '2026-12-01', 'sampai' => '2026-12-31', 'tanggal' => '2026-12-31', 'tahun' => 2026, 'bulan' => 12];
        foreach (app(ReportRegistry::class)->all() as $key => $def) {
            foreach (array_keys($def->variants()) as $variant) {
                $q = $period + ['jenis_laporan' => $variant];
                foreach (["/laporan/$key?".http_build_query($q + ['tampil' => 1]), "/laporan/$key/cetak?".http_build_query($q), "/laporan/$key/csv?".http_build_query($q)] as $url) {
                    $res = $this->actingAs($a)->get($url);
                    if ($res->getStatusCode() >= 400) {
                        $failures[] = "$url => {$res->getStatusCode()} ".mb_substr((string) ($res->exception?->getMessage() ?? ''), 0, 300);
                    } elseif (str_contains($url, '/csv?')) {
                        $res->streamedContent();
                    }
                }
            }
        }
        $this->assertSame([], $failures, implode("\n", $failures));
    }
}
