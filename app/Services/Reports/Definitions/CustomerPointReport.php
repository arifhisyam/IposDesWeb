<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\ReportDefinition;
use App\Services\Reports\ReportResult;
use Illuminate\Support\Facades\DB;

/** Laporan Point Pelanggan (Laporan/21): Akumulasi (per pelanggan) dan Per Bulan. */
class CustomerPointReport extends ReportDefinition
{
    public function key(): string { return 'point-pelanggan'; }
    public function title(): string { return 'Laporan Point Pelanggan'; }

    public function variants(): array
    {
        return ['akumulasi' => 'Laporan Point Akumulasi', 'bulan' => 'Laporan Point Per Bulan'];
    }

    public function fields(): array
    {
        return array_merge(self::periodeFields(), [
            ['name' => 'pelanggan_dari', 'label' => 'Pelanggan', 'type' => 'select', 'source' => 'customers', 'blank' => '(Semua)'],
            ['name' => 'pelanggan_sampai', 'label' => 's/d', 'type' => 'select', 'source' => 'customers', 'blank' => '(Semua)', 'hidden_label' => true],
        ]);
    }

    public function build(array $f, string $variant): ReportResult
    {
        $q = DB::table('customer_point_transactions as t')->join('customers as c', 'c.id', '=', 't.customer_id');
        $this->periode($q, 't.tanggal', $f);
        $this->rentang($q, 'c.kode', $f['pelanggan_dari'] ?? null, $f['pelanggan_sampai'] ?? null);

        $perolehan = 'SUM(CASE WHEN t.points > 0 THEN t.points ELSE 0 END)';
        $pakai = 'SUM(CASE WHEN t.points < 0 THEN -t.points ELSE 0 END)';
        $sel = [DB::raw("{$perolehan} as perolehan"), DB::raw("{$pakai} as pemakaian"), DB::raw('SUM(t.points) as saldo')];

        if ($variant === 'bulan') {
            $bulan = 'SUBSTR(t.tanggal, 1, 7)';
            $rows = $q->groupBy(DB::raw($bulan), 'c.id', 'c.kode', 'c.nama')->orderBy(DB::raw($bulan))->orderBy('c.nama')
                ->get(array_merge([DB::raw("{$bulan} as bulan"), 'c.kode', 'c.nama'], $sel))->map(fn ($r) => $this->castRow($r))->all();

            return ReportResult::table([
                ['key' => 'kode', 'label' => 'Kode', 'type' => 'text'], ['key' => 'nama', 'label' => 'Pelanggan', 'type' => 'text'],
                ['key' => 'perolehan', 'label' => 'Perolehan', 'type' => 'qty', 'sum' => true], ['key' => 'pemakaian', 'label' => 'Pemakaian', 'type' => 'qty', 'sum' => true],
                ['key' => 'saldo', 'label' => 'Mutasi Point', 'type' => 'qty', 'sum' => true],
            ], $rows, 'bulan');
        }

        $rows = $q->groupBy('c.id', 'c.kode', 'c.nama', 'c.total_poin')->orderBy('c.nama')
            ->get(array_merge(['c.kode', 'c.nama', 'c.total_poin as saldo_akhir'], $sel))->map(fn ($r) => $this->castRow($r))->all();

        return ReportResult::table([
            ['key' => 'kode', 'label' => 'Kode', 'type' => 'text'], ['key' => 'nama', 'label' => 'Pelanggan', 'type' => 'text'],
            ['key' => 'perolehan', 'label' => 'Perolehan', 'type' => 'qty', 'sum' => true], ['key' => 'pemakaian', 'label' => 'Pemakaian', 'type' => 'qty', 'sum' => true],
            ['key' => 'saldo', 'label' => 'Mutasi Periode', 'type' => 'qty', 'sum' => true], ['key' => 'saldo_akhir', 'label' => 'Saldo Point Saat Ini', 'type' => 'qty', 'sum' => true],
        ], $rows);
    }
}
