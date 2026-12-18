<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\ReportDefinition;
use App\Services\Reports\ReportResult;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Grafik Analisa (Laporan/22-25): Item Terbaik, Penjualan Harian, Penjualan Bulanan, Kedatangan Pelanggan.
 * Setiap grafik juga membawa tabel data yang sama, sehingga cetak dan CSV memakai hasil yang sama.
 */
class SalesChartReport extends ReportDefinition
{
    public const ITEM = 'item';
    public const HARIAN = 'harian';
    public const BULANAN = 'bulanan';
    public const KEDATANGAN = 'kedatangan';

    public function __construct(private readonly string $kind) {}

    public function key(): string
    {
        return ['item' => 'grafik-penjualan-item', 'harian' => 'grafik-penjualan-harian', 'bulanan' => 'grafik-penjualan-bulanan', 'kedatangan' => 'grafik-kedatangan-pelanggan'][$this->kind];
    }

    public function title(): string
    {
        return ['item' => 'Grafik Penjualan Per Item', 'harian' => 'Grafik Penjualan Harian', 'bulanan' => 'Grafik Penjualan Bulanan', 'kedatangan' => 'Grafik Kedatangan Pelanggan'][$this->kind];
    }

    public function isChart(): bool { return true; }

    public function variants(): array
    {
        return [$this->kind => ['item' => 'Laporan Grafik Item Terbaik', 'harian' => 'Laporan Grafik Penjualan Harian',
            'bulanan' => 'Laporan Grafik Penjualan Bulanan', 'kedatangan' => 'Laporan Grafik Kedatangan Pelanggan'][$this->kind]];
    }

    private function bulanTahun(): array
    {
        return [
            ['name' => 'bulan', 'label' => 'Bulan', 'type' => 'select', 'default' => (string) now()->month, 'options' => self::bulanOptions()],
            ['name' => 'tahun', 'label' => 'Tahun', 'type' => 'number', 'default' => (string) now()->year],
        ];
    }

    public function fields(): array
    {
        return match ($this->kind) {
            self::ITEM => array_merge(self::periodeFields(), [
                ['name' => 'jenis', 'label' => 'Jenis Item', 'type' => 'checks', 'source' => 'item_types', 'default' => []],
                ['name' => 'jumlah', 'label' => 'Jumlah', 'type' => 'number', 'default' => '10', 'suffix' => 'terbaik'],
                ['name' => 'modul', 'label' => 'Modul', 'type' => 'select', 'default' => 'semua',
                    'options' => [['semua', 'Penjualan dan Kasir'], ['BACKOFFICE', 'Penjualan'], ['KASIR', 'Kasir']]],
                ['name' => 'kurangi_retur', 'label' => 'Kurangi Retur', 'type' => 'check', 'default' => true],
            ]),
            self::HARIAN => array_merge($this->bulanTahun(), [['name' => 'kurangi_retur', 'label' => 'Kurangi Retur', 'type' => 'check', 'default' => false]]),
            self::BULANAN => [
                ['name' => 'tahun', 'label' => 'Tahun', 'type' => 'number', 'default' => (string) now()->year],
                ['name' => 'kurangi_retur', 'label' => 'Kurangi Retur', 'type' => 'check', 'default' => false],
            ],
            default => array_merge($this->bulanTahun(), [
                ['name' => 'rentang', 'label' => 'Tanggal', 'type' => 'select', 'default' => 'bulan',
                    'options' => array_merge([['bulan', '1 Bulan'], ['jam', 'Per Jam (1 Bulan)']], array_map(fn ($d) => [(string) $d, (string) $d], range(1, 31)))],
            ]),
        };
    }

    public function build(array $f, string $variant): ReportResult
    {
        return match ($this->kind) {
            self::ITEM => $this->itemTerbaik($f),
            self::HARIAN => $this->harian($f),
            self::BULANAN => $this->bulanan($f),
            default => $this->kedatangan($f),
        };
    }

    private function salesBase(): Builder
    {
        return DB::table('sales as d');
    }

    private function itemTerbaik(array $f): ReportResult
    {
        $q = DB::table('sale_items as l')->join('sales as d', 'd.id', '=', 'l.sale_id')->join('items as i', 'i.id', '=', 'l.item_id')
            ->leftJoin('units as bu', 'bu.id', '=', 'i.base_unit_id');
        $this->periode($q, 'd.tanggal', $f);
        if (($f['modul'] ?? 'semua') !== 'semua') {
            $q->where('d.channel', $f['modul']);
        }
        if (! empty($f['jenis'])) {
            $q->whereIn('i.item_type_id', array_map('intval', $f['jenis']));
        }
        $agg = $q->groupBy('i.id', 'i.kode', 'i.nama', 'bu.kode')
            ->get(['i.id', 'i.kode', 'i.nama', 'bu.kode as satuan', DB::raw('SUM(l.qty_base) as qty'), DB::raw('SUM(l.subtotal) as nilai')]);

        $retur = collect();
        if (! empty($f['kurangi_retur'])) {
            $rq = DB::table('sale_return_items as r')->join('sale_returns as rd', 'rd.id', '=', 'r.sale_return_id');
            $this->periode($rq, 'rd.tanggal', $f);
            $retur = $rq->groupBy('r.item_id')->get(['r.item_id', DB::raw('SUM(r.qty_base) as qty'), DB::raw('SUM(r.subtotal) as nilai')])->keyBy('item_id');
        }

        $rows = $agg->map(function ($r) use ($retur) {
            $x = $retur[$r->id] ?? null;

            return ['kode' => $r->kode, 'nama' => $r->nama, 'satuan' => $r->satuan,
                'qty' => round((float) $r->qty - (float) ($x->qty ?? 0), 2), 'nilai' => round((float) $r->nilai - (float) ($x->nilai ?? 0), 2)];
        })->sortByDesc('qty')->values()->take(max(1, (int) ($f['jumlah'] ?: 10)))->map(fn ($r, $i) => ['no' => $i + 1] + $r)->all();

        $res = ReportResult::table([
            ['key' => 'no', 'label' => 'No', 'type' => 'int'], ['key' => 'kode', 'label' => 'Kode Item', 'type' => 'text'], ['key' => 'nama', 'label' => 'Nama Item', 'type' => 'text'],
            ['key' => 'satuan', 'label' => 'Satuan', 'type' => 'text'], ['key' => 'qty', 'label' => 'Jumlah Terjual', 'type' => 'qty', 'sum' => true],
            ['key' => 'nilai', 'label' => 'Nilai Penjualan', 'type' => 'money', 'sum' => true],
        ], $rows);

        return $res->withChart(['type' => 'hbar', 'title' => 'Item Terbaik', 'labels' => array_column($rows, 'nama'), 'series' => [['name' => 'Jumlah Terjual', 'data' => array_column($rows, 'qty')]]]);
    }

    private function monthRange(array $f): array
    {
        $start = Carbon::create((int) ($f['tahun'] ?: now()->year), max(1, min(12, (int) ($f['bulan'] ?: now()->month))), 1);

        return [$start->copy()->startOfMonth(), $start->copy()->endOfMonth()];
    }

    private function harian(array $f): ReportResult
    {
        [$from, $to] = $this->monthRange($f);
        $sales = $this->salesBase()->whereDate('d.tanggal', '>=', $from->toDateString())->whereDate('d.tanggal', '<=', $to->toDateString())
            ->groupBy('d.tanggal')->get(['d.tanggal', DB::raw('COUNT(*) as jumlah'), DB::raw('SUM(d.total) as total')])
            ->mapWithKeys(fn ($r) => [substr((string) $r->tanggal, 0, 10) => $r]);
        $retur = ! empty($f['kurangi_retur'])
            ? DB::table('sale_returns')->whereDate('tanggal', '>=', $from->toDateString())->whereDate('tanggal', '<=', $to->toDateString())
                ->groupBy('tanggal')->get(['tanggal', DB::raw('SUM(total) as total')])->mapWithKeys(fn ($r) => [substr((string) $r->tanggal, 0, 10) => (float) $r->total])
            : collect();

        $rows = [];
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $k = $d->toDateString();
            $rows[] = ['tanggal' => $k, 'jumlah' => (int) ($sales[$k]->jumlah ?? 0), 'total' => round((float) ($sales[$k]->total ?? 0) - (float) ($retur[$k] ?? 0), 2)];
        }

        return ReportResult::table([
            ['key' => 'tanggal', 'label' => 'Tanggal', 'type' => 'date'], ['key' => 'jumlah', 'label' => 'Jumlah Transaksi', 'type' => 'int', 'sum' => true],
            ['key' => 'total', 'label' => 'Total Penjualan', 'type' => 'money', 'sum' => true],
        ], $rows)->withChart(['type' => 'bar', 'title' => 'Penjualan Harian '.$from->translatedFormat('F Y'),
            'labels' => array_map(fn ($r) => (string) (int) substr($r['tanggal'], 8, 2), $rows), 'series' => [['name' => 'Total Penjualan', 'data' => array_column($rows, 'total')]]]);
    }

    private function bulanan(array $f): ReportResult
    {
        $tahun = (int) ($f['tahun'] ?: now()->year);
        $bulan = 'SUBSTR(d.tanggal, 1, 7)';
        $sales = $this->salesBase()->whereDate('d.tanggal', '>=', "{$tahun}-01-01")->whereDate('d.tanggal', '<=', "{$tahun}-12-31")
            ->groupBy(DB::raw($bulan))->get([DB::raw("{$bulan} as bulan"), DB::raw('COUNT(*) as jumlah'), DB::raw('SUM(d.total) as total')])->keyBy('bulan');
        $retur = ! empty($f['kurangi_retur'])
            ? DB::table('sale_returns as d')->whereDate('d.tanggal', '>=', "{$tahun}-01-01")->whereDate('d.tanggal', '<=', "{$tahun}-12-31")
                ->groupBy(DB::raw($bulan))->get([DB::raw("{$bulan} as bulan"), DB::raw('SUM(d.total) as total')])->mapWithKeys(fn ($r) => [$r->bulan => (float) $r->total])
            : collect();

        $names = array_column(self::bulanOptions(), 1);
        $rows = [];
        foreach (range(1, 12) as $m) {
            $k = sprintf('%d-%02d', $tahun, $m);
            $rows[] = ['bulan' => $names[$m - 1], 'jumlah' => (int) ($sales[$k]->jumlah ?? 0), 'total' => round((float) ($sales[$k]->total ?? 0) - (float) ($retur[$k] ?? 0), 2)];
        }

        return ReportResult::table([
            ['key' => 'bulan', 'label' => 'Bulan', 'type' => 'text'], ['key' => 'jumlah', 'label' => 'Jumlah Transaksi', 'type' => 'int', 'sum' => true],
            ['key' => 'total', 'label' => 'Total Penjualan', 'type' => 'money', 'sum' => true],
        ], $rows)->withChart(['type' => 'bar', 'title' => "Penjualan Bulanan {$tahun}",
            'labels' => array_map(fn ($n) => substr($n, 0, 3), array_column($rows, 'bulan')), 'series' => [['name' => 'Total Penjualan', 'data' => array_column($rows, 'total')]]]);
    }

    private function kedatangan(array $f): ReportResult
    {
        [$from, $to] = $this->monthRange($f);
        $rentang = (string) ($f['rentang'] ?? 'bulan');
        $hari = ctype_digit($rentang) ? max(1, min((int) $rentang, $from->daysInMonth)) : null;
        if ($hari !== null) {
            $from = $from->copy()->day($hari);
            $to = $from->copy();
        }
        $base = $this->salesBase()->whereDate('d.tanggal', '>=', $from->toDateString())->whereDate('d.tanggal', '<=', $to->toDateString());

        if ($rentang === 'jam' || $hari !== null) {
            $buckets = array_fill(0, 24, ['transaksi' => 0, 'pelanggan' => []]);
            foreach ($base->get(['d.created_at', 'd.customer_id']) as $r) {
                $h = (int) Carbon::parse($r->created_at)->format('G');
                $buckets[$h]['transaksi']++;
                $buckets[$h]['pelanggan'][$r->customer_id] = true;
            }
            $rows = [];
            foreach ($buckets as $h => $b) {
                $rows[] = ['label' => sprintf('%02d:00', $h), 'transaksi' => $b['transaksi'], 'pelanggan' => count($b['pelanggan'])];
            }
            $title = 'Kedatangan Pelanggan per Jam, '.($hari !== null ? $from->format('d/m/Y') : $from->translatedFormat('F Y'));
        } else {
            $data = $base->groupBy('d.tanggal')->get(['d.tanggal', DB::raw('COUNT(*) as transaksi'), DB::raw('COUNT(DISTINCT d.customer_id) as pelanggan')])
                ->mapWithKeys(fn ($r) => [substr((string) $r->tanggal, 0, 10) => $r]);
            $rows = [];
            for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
                $k = $d->toDateString();
                $rows[] = ['label' => $d->format('d/m/Y'), 'transaksi' => (int) ($data[$k]->transaksi ?? 0), 'pelanggan' => (int) ($data[$k]->pelanggan ?? 0)];
            }
            $title = 'Kedatangan Pelanggan '.$from->translatedFormat('F Y');
        }

        return ReportResult::table([
            ['key' => 'label', 'label' => ($rentang === 'jam' || $hari !== null) ? 'Jam' : 'Tanggal', 'type' => 'text'],
            ['key' => 'transaksi', 'label' => 'Jumlah Transaksi', 'type' => 'int', 'sum' => true],
            ['key' => 'pelanggan', 'label' => 'Jumlah Pelanggan', 'type' => 'int', 'sum' => true],
        ], $rows)->withChart(['type' => 'bar', 'title' => $title, 'labels' => array_column($rows, 'label'), 'series' => [['name' => 'Jumlah Transaksi', 'data' => array_column($rows, 'transaksi')]]]);
    }
}
