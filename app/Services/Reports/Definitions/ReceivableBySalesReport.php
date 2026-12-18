<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\Ledger;
use App\Services\Reports\ReportDefinition;
use App\Services\Reports\ReportResult;
use Illuminate\Support\Facades\DB;

/** Piutang per Sales (Laporan/36): sisa piutang dikelompokkan menurut Sales No. 1 pada faktur. */
class ReceivableBySalesReport extends ReportDefinition
{
    public function key(): string { return 'piutang-sales'; }
    public function title(): string { return 'Piutang per Sales'; }
    public function permission(): string { return 'laporan.hutang_piutang'; }

    public function variants(): array
    {
        return ['beredar' => 'Laporan Piutang Beredar per Sales', 'jatuh_tempo' => 'Laporan Piutang Beredar Sudah Jatuh Tempo per Sales'];
    }

    public function fields(): array
    {
        return [
            ['name' => 'sampai', 'label' => 'Sampai Tgl', 'type' => 'date', 'default' => now()->toDateString()],
            ['name' => 'sales_dari', 'label' => 'Sales', 'type' => 'select', 'source' => 'salespeople', 'blank' => '(Semua)'],
            ['name' => 'sales_sampai', 'label' => 's/d', 'type' => 'select', 'source' => 'salespeople', 'blank' => '(Semua)', 'hidden_label' => true],
            ['name' => 'info', 'label' => '', 'type' => 'info', 'text' => 'Laporan ini berdasarkan Sales No 1 pada form transaksi.'],
        ];
    }

    public function build(array $f, string $variant): ReportResult
    {
        $asOf = Ledger::iso($f['sampai'] ?? null, now()->toDateString());
        $sales = DB::table('sale_salespeople as ss')->join('salespeople as sp', 'sp.id', '=', 'ss.salesperson_id')
            ->where('ss.urutan', 1)->get(['ss.sale_id', 'sp.kode', 'sp.nama'])->keyBy('sale_id');

        $rows = [];
        foreach ((new Ledger(Ledger::PIUTANG))->outstanding($asOf) as $r) {
            if ($variant === 'jatuh_tempo' && $r['hari_lewat'] <= 0) {
                continue;
            }
            $s = $sales[$r['id']] ?? null;
            $kode = $s->kode ?? '';
            if (($f['sales_dari'] ?? '') !== '' && $kode < $f['sales_dari']) {
                continue;
            }
            if (($f['sales_sampai'] ?? '') !== '' && $kode > $f['sales_sampai']) {
                continue;
            }
            $rows[] = $r + ['sales' => $s ? $s->kode.' - '.$s->nama : '(Tanpa Sales)', 'hari' => max(0, $r['hari_lewat'])];
        }
        usort($rows, fn ($a, $b) => [$a['sales'], $a['pihak_nama'], $a['tanggal'], $a['no_transaksi']] <=> [$b['sales'], $b['pihak_nama'], $b['tanggal'], $b['no_transaksi']]);

        return ReportResult::table([
            ['key' => 'no_transaksi', 'label' => 'No Transaksi', 'type' => 'text'], ['key' => 'tanggal', 'label' => 'Tanggal', 'type' => 'date'],
            ['key' => 'pihak_nama', 'label' => 'Pelanggan', 'type' => 'text'], ['key' => 'jatuh_tempo', 'label' => 'Jatuh Tempo', 'type' => 'date'],
            ['key' => 'hari', 'label' => 'Lewat (Hari)', 'type' => 'int'], ['key' => 'sisa', 'label' => 'Sisa Piutang', 'type' => 'money', 'sum' => true],
        ], $rows, 'sales');
    }
}
