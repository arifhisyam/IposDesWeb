<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Item;
use App\Models\Sale;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserGroup;
use App\Models\Warehouse;
use App\Services\CashTransactionService;
use App\Services\ManualJournalService;
use App\Services\MonthlyClosingService;
use App\Services\Reports\Definitions\FinancialStatementReport;
use App\Services\Reports\ReportRegistry;
use App\Services\SalesService;
use App\Services\YearEndClosingService;
use Database\Seeders\MasterPendukungSeeder;
use Database\Seeders\MasterRelasiSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Fase 7C - Laporan akuntansi & keuangan: Neraca Saldo (debit = kredit), Neraca (Aktiva = Kewajiban + Modal + Laba Berjalan),
 * Laba Rugi periode dan YTD, Buku Besar, Kas, Laba Jual, dan analisa jurnal tidak seimbang.
 */
class PhaseSevenCReportsTest extends TestCase
{
    use RefreshDatabase;

    private ReportRegistry $reg;
    private User $admin;
    private Sale $sale;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RbacSeeder::class, MasterPendukungSeeder::class, MasterRelasiSeeder::class]);
        $this->reg = app(ReportRegistry::class);
        $this->admin = User::where('username', 'admin')->firstOrFail();
        $wh = Warehouse::where('kode', 'UTM')->firstOrFail();
        $pcs = Unit::where('kode', 'PCS')->firstOrFail();
        $cust = Customer::create(['kode' => 'C-01', 'nama' => 'Pelanggan Satu', 'is_active' => true]);
        $pen = Item::create(['tipe' => 'barang', 'base_unit_id' => $pcs->id, 'warehouse_id' => $wh->id, 'is_active' => true, 'price_mode' => 'single',
            'kode' => 'A-001', 'nama' => 'Pulpen', 'stok_awal' => 100, 'harga_pokok' => 6000, 'harga_jual_default' => 10000]);

        $manual = app(ManualJournalService::class);
        $manual->create(['tanggal' => '2026-12-02', 'keterangan' => 'Setoran modal', 'lines' => [
            ['account_kode' => '1-1101', 'debit' => 1000000], ['account_kode' => '3-1101', 'kredit' => 1000000]]], $this->admin);

        $cash = app(CashTransactionService::class);
        $cash->save('MASUK', ['tanggal' => '2026-12-03', 'account_kode' => '1-1101', 'keterangan' => 'Bunga', 'lines' => [['account_kode' => '4-3100', 'jumlah' => 300000]]], $this->admin);
        $cash->save('KELUAR', ['tanggal' => '2026-12-04', 'account_kode' => '1-1101', 'keterangan' => 'Admin bank', 'lines' => [['account_kode' => '6-9101', 'jumlah' => 50000]]], $this->admin);
        $cash->save('TRANSFER', ['tanggal' => '2026-12-05', 'account_kode' => '1-1101', 'account_tujuan' => '1-1201', 'jumlah' => 100000], $this->admin);

        $this->sale = app(SalesService::class)->createSale(['tanggal' => '2026-12-06', 'customer_id' => $cust->id, 'warehouse_id' => $wh->id, 'cara_bayar' => 'TUNAI',
            'lines' => [['item_id' => $pen->id, 'unit_id' => $pcs->id, 'qty' => 10, 'harga' => 10000]]], $this->admin->id);
    }

    private function run7(string $key, string $variant, array $f = []): array
    {
        $def = $this->reg->find($key);
        $this->assertNotNull($def, $key);

        return $def->build($def->normalize($f), $variant)->toArray();
    }

    private function rows(array $res): array
    {
        return array_merge(...array_map(fn ($s) => $s['rows'], $res['sections'] ?: [['rows' => []]]));
    }

    private function row(array $res, string $nama): array
    {
        foreach ($this->rows($res) as $r) {
            if (($r['nama'] ?? null) === $nama) {
                return $r;
            }
        }
        $this->fail("Baris {$nama} tidak ditemukan");
    }

    public function test_trial_balance_and_worksheet_balance(): void
    {
        $f = ['dari' => '2026-12-01', 'sampai' => '2026-12-31'];
        $ns = $this->run7('neraca-saldo', 'saldo', $f)['grand'];
        $this->assertEqualsWithDelta($ns['awal_d'], $ns['awal_k'], 0.01);
        $this->assertEqualsWithDelta($ns['mut_d'], $ns['mut_k'], 0.01);
        $this->assertEqualsWithDelta($ns['akhir_d'], $ns['akhir_k'], 0.01);
        $this->assertGreaterThan(0, $ns['mut_d']);

        $ws = $this->run7('neraca-lajur', 'lajur', $f)['grand'];
        foreach (['ns', 'lr', 'nr'] as $p) {
            $this->assertEqualsWithDelta($ws["{$p}_d"], $ws["{$p}_k"], 0.01, "kolom {$p}");
        }

        // Periode berikutnya: saldo awal = saldo akhir sebelumnya
        $jan = $this->run7('neraca-saldo', 'saldo', ['dari' => '2027-01-01', 'sampai' => '2027-01-31'])['grand'];
        $this->assertEqualsWithDelta($ns['akhir_d'], $jan['awal_d'], 0.01);
        $this->assertEqualsWithDelta(0, $jan['mut_d'], 0.01);
    }

    public function test_balance_sheet_equation_and_income_statement(): void
    {
        $hpp = (float) DB::table('sales')->where('id', $this->sale->id)->value('total_hpp');
        $laba = 300000 + 100000 - $hpp - 50000;

        $lr = $this->run7('laba-rugi', 'laba-rugi', ['dari' => '2026-12-01', 'sampai' => '2026-12-31']);
        $this->assertEqualsWithDelta($laba, $this->row($lr, 'LABA (RUGI) BERSIH')['p0'], 0.01);
        $this->assertEqualsWithDelta(400000 - $hpp, $this->row($lr, 'LABA KOTOR')['p0'], 0.01);
        $this->assertEqualsWithDelta(50000, $this->row($lr, 'TOTAL BIAYA OPERASIONAL')['p0'], 0.01);

        $ytd = $this->run7('laba-rugi-ytd', 'laba-rugi-ytd', ['sampai' => '2026-12-31']);
        $r = $this->row($ytd, 'LABA (RUGI) BERSIH');
        $this->assertEqualsWithDelta($laba, $r['p0'], 0.01);
        $this->assertEqualsWithDelta($laba, $r['p1'], 0.01);
        $this->assertEqualsWithDelta(0, $this->row($this->run7('laba-rugi-ytd', 'laba-rugi-ytd', ['sampai' => '2026-11-30']), 'LABA (RUGI) BERSIH')['p1'], 0.01);

        $t = (new FinancialStatementReport(FinancialStatementReport::NERACA))->neracaTotals('2026-12-31');
        $this->assertEqualsWithDelta($laba, $t['laba'], 0.01);
        $this->assertEqualsWithDelta($t['aktiva'], $t['kewajiban'] + $t['modal'] + $t['laba'], 0.01);

        $nr = $this->run7('neraca', 'neraca', ['sampai' => '2026-12-31']);
        $this->assertEqualsWithDelta(0, $this->row($nr, 'SELISIH')['jumlah'], 0.01);
        $this->assertEqualsWithDelta($t['aktiva'], $this->row($nr, 'TOTAL AKTIVA')['jumlah'], 0.01);
        $this->assertEqualsWithDelta($laba, $this->row($nr, 'Laba Berjalan')['jumlah'], 0.01);
    }

    public function test_balance_sheet_stays_balanced_after_year_end_closing(): void
    {
        $manual = app(ManualJournalService::class);
        $manual->create(['tanggal' => '2025-03-01', 'lines' => [['account_kode' => '1-1101', 'debit' => 800000], ['account_kode' => '3-1101', 'kredit' => 500000], ['account_kode' => '4-3100', 'kredit' => 300000]]], $this->admin);
        $manual->create(['tanggal' => '2025-04-01', 'lines' => [['account_kode' => '6-9101', 'debit' => 120000], ['account_kode' => '1-1101', 'kredit' => 120000]]], $this->admin);

        $monthly = app(MonthlyClosingService::class);
        foreach (range(1, 12) as $m) {
            $monthly->process(sprintf('2025-%02d', $m), $this->admin->id);
        }
        app(YearEndClosingService::class)->close(2025, $this->admin->id);

        // Laba Rugi 2025 tetap menampilkan laba meski nominal sudah ditutup
        $lr = $this->run7('laba-rugi', 'laba-rugi', ['dari' => '2025-01-01', 'sampai' => '2025-12-31']);
        $this->assertEqualsWithDelta(180000, $this->row($lr, 'LABA (RUGI) BERSIH')['p0'], 0.01);

        $svc = new FinancialStatementReport(FinancialStatementReport::NERACA);
        $t = $svc->neracaTotals('2025-12-31');
        $this->assertEqualsWithDelta(0, $t['laba'], 0.01);   // nominal sudah nol setelah closing
        $this->assertEqualsWithDelta(500000 + 180000, $t['modal'], 0.01); // modal + laba ditahan
        $this->assertEqualsWithDelta($t['aktiva'], $t['kewajiban'] + $t['modal'] + $t['laba'], 0.01);
    }

    public function test_general_ledger_running_balance_and_daily_recap(): void
    {
        $f = ['dari' => '2026-12-01', 'sampai' => '2026-12-31', 'akun' => '1-1101'];
        $res = $this->run7('buku-besar', 'buku', $f);
        $rows = $this->rows($res);
        $this->assertSame('Saldo Awal', $rows[0]['ket']);
        $tb = collect($this->rows($this->run7('neraca-saldo', 'saldo', $f)))->firstWhere('kode', '1-1101');
        $this->assertEqualsWithDelta($tb['akhir_d'], end($rows)['saldo'], 0.01);
        // 1.000.000 + 300.000 - 50.000 - 100.000 + 100.000 (penjualan tunai)
        $this->assertEqualsWithDelta(1250000, end($rows)['saldo'], 0.01);

        $harian = $this->rows($this->run7('buku-besar', 'buku', $f + ['harian' => '1']));
        $this->assertLessThanOrEqual(count($rows), count($harian));
        $this->assertEqualsWithDelta(end($rows)['saldo'], end($harian)['saldo'], 0.01);

        // Saldo awal periode berikutnya = saldo akhir
        $jan = $this->rows($this->run7('buku-besar', 'buku', ['dari' => '2027-01-01', 'sampai' => '2027-01-31', 'akun' => '1-1101']));
        $this->assertEqualsWithDelta(1250000, $jan[0]['saldo'], 0.01);
    }

    public function test_cash_reports_and_gross_profit(): void
    {
        $f = ['dari' => '2026-12-01', 'sampai' => '2026-12-31'];
        $this->assertEqualsWithDelta(300000, $this->run7('laporan-kas-masuk', 'kas', $f)['grand']['jumlah'], 0.01);
        $this->assertEqualsWithDelta(50000, $this->run7('laporan-kas-keluar', 'kas', $f)['grand']['jumlah'], 0.01);
        $this->assertEqualsWithDelta(100000, $this->run7('laporan-kas-transfer', 'kas', $f)['grand']['total'], 0.01);
        $this->assertSame([], $this->rows($this->run7('laporan-kas-masuk', 'kas', ['dari' => '2026-11-01', 'sampai' => '2026-11-30'])));

        $hpp = (float) DB::table('sales')->where('id', $this->sale->id)->value('total_hpp');
        $jual = $this->run7('laba-per-penjualan', 'rekap', $f)['grand'];
        $this->assertEqualsWithDelta(100000, $jual['penjualan'], 0.01);
        $this->assertEqualsWithDelta($hpp, $jual['pokok'], 0.01);
        $this->assertEqualsWithDelta(100000 - $hpp, $jual['laba'], 0.01);
        $item = $this->run7('laba-per-item', 'item', $f)['grand'];
        $this->assertEqualsWithDelta(100000 - $hpp, $item['laba'], 0.01);
        $this->assertSame([], $this->rows($this->run7('laba-per-item', 'item', $f + ['item_dari' => 'Z'])));
    }

    public function test_journal_list_and_unbalanced_analysis(): void
    {
        $f = ['dari' => '2026-12-01', 'sampai' => '2026-12-31'];
        $list = $this->run7('daftar-jurnal', 'daftar', $f);
        $this->assertEqualsWithDelta($list['grand']['debit'], $list['grand']['kredit'], 0.01);
        foreach ($list['sections'] as $s) {
            $this->assertEqualsWithDelta($s['subtotal']['debit'], $s['subtotal']['kredit'], 0.01);
        }
        $this->assertSame([], $this->rows($this->run7('jurnal-tidak-seimbang', 'selisih', $f)));

        $id = DB::table('journals')->insertGetId(['no_transaksi' => 'JU-RUSAK', 'tanggal' => '2026-12-09', 'jenis' => 'MANUAL', 'source_type' => 'manual',
            'source_id' => 999, 'total' => 100, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('journal_lines')->insert(['journal_id' => $id, 'account_kode' => '1-1101', 'debit' => 100, 'kredit' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $bad = $this->rows($this->run7('jurnal-tidak-seimbang', 'selisih', $f));
        $this->assertCount(1, $bad);
        $this->assertSame('JU-RUSAK', $bad[0]['no_transaksi']);
        $this->assertEqualsWithDelta(100, $bad[0]['selisih'], 0.01);
    }

    public function test_account_list_filter_permission_and_endpoints(): void
    {
        $all = $this->rows($this->run7('daftar-perkiraan', 'daftar'));
        $one = $this->rows($this->run7('daftar-perkiraan', 'daftar', ['akun' => '1-1000']));
        $this->assertGreaterThan(count($one), count($all));
        $this->assertContains('1-1101', array_column($one, 'kode'));
        $this->assertNotContains('2-1101', array_column($one, 'kode'));

        $this->actingAs($this->admin)->get('/laporan/neraca?tampil=1&sampai=2026-12-31')->assertOk();
        $this->actingAs($this->admin)->get('/laporan/neraca-saldo/cetak?dari=2026-12-01&sampai=2026-12-31')->assertOk();
        $this->actingAs($this->admin)->get('/laporan/laba-rugi/csv?dari=2026-12-01&sampai=2026-12-31')->assertOk();

        $group = UserGroup::create(['code' => 'OPS', 'name' => 'Operasional', 'is_super_admin' => false]);
        $user = User::factory()->create(['user_group_id' => $group->id, 'is_active' => true]);
        $this->actingAs($user)->get('/laporan/neraca')->assertForbidden();
    }
}
