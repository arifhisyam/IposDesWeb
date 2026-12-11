<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\Ledger;
use App\Services\Reports\ReportDefinition;
use App\Services\Reports\ReportResult;
use Illuminate\Support\Facades\DB;

/** Piutang Wilayah (Laporan/37): piutang beredar per wilayah / sub wilayah pelanggan. Wilayah transaksi = wilayah pelanggan. */
class ReceivableRegionReport extends ReportDefinition
{
    public function key(): string { return 'piutang-wilayah'; }
    public function title(): string { return 'Piutang Wilayah'; }
    public function permission(): string { return 'laporan.hutang_piutang'; }

    public function variants(): array
    {
        return [
            'wilayah' => 'Piutang per Wilayah', 'wilayah_pelanggan' => 'Piutang per Wilayah Pelanggan', 'wilayah_transaksi' => 'Piutang per Wilayah Transaksi',
            'sub' => 'Piutang per Sub Wilayah', 'sub_pelanggan' => 'Piutang per Sub Wilayah Pelanggan', 'sub_transaksi' => 'Piutang per Sub Wilayah Transaksi',
        ];
    }

    public function fields(): array
    {
        return [
            ['name' => 'sampai', 'label' => 'Sampai Tgl', 'type' => 'date', 'default' => now()->toDateString()],
            ['name' => 'pihak_dari', 'label' => 'Pelanggan', 'type' => 'select', 'source' => 'customers', 'blank' => '(Semua)'],
            ['name' => 'pihak_sampai', 'label' => 's/d', 'type' => 'select', 'source' => 'customers', 'blank' => '(Semua)', 'hidden_label' => true],
            ['name' => 'wilayah', 'label' => 'Wilayah', 'type' => 'select', 'source' => 'regions', 'blank' => '(Semua)'],
            ['name' => 'subwilayah', 'label' => 'Sub Wil', 'type' => 'select', 'source' => 'subregions', 'blank' => '(Semua)'],
        ];
    }

    public function build(array $f, string $variant): ReportResult
    {
        $asOf = Ledger::iso($f['sampai'] ?? null, now()->toDateString());
        $sub = str_starts_with($variant, 'sub');
        $cust = DB::table('customers as c')->leftJoin('regions as r', 'r.id', '=', 'c.region_id')->leftJoin('regions as sr', 'sr.id', '=', 'c.sub_region_id')
            ->get(['c.id', 'c.region_id', 'c.sub_region_id', 'r.nama as wilayah', 'sr.nama as subwilayah'])->keyBy('id');

        $rows = [];
        foreach ((new Ledger(Ledger::PIUTANG))->outstanding($asOf, $f['pihak_dari'] ?? null, $f['pihak_sampai'] ?? null) as $r) {
            $c = $cust[$r['pihak_id']] ?? null;
            if (($f['wilayah'] ?? '') !== '' && (int) ($c->region_id ?? 0) !== (int) $f['wilayah']) {
                continue;
            }
            if (($f['subwilayah'] ?? '') !== '' && (int) ($c->sub_region_id ?? 0) !== (int) $f['subwilayah']) {
                continue;
            }
            $r['region'] = $sub ? ($c->subwilayah ?? '(Tanpa Sub Wilayah)') : ($c->wilayah ?? '(Tanpa Wilayah)');
            $rows[] = $r;
        }
        usort($rows, fn ($a, $b) => [$a['region'], $a['pihak_nama'], $a['tanggal'], $a['no_transaksi']] <=> [$b['region'], $b['pihak_nama'], $b['tanggal'], $b['no_transaksi']]);

        if (in_array($variant, ['wilayah', 'sub'], true)) {
            $agg = [];
            foreach ($rows as $r) {
                $agg[$r['region']] ??= ['region' => $r['region'], 'pelanggan' => [], 'faktur' => 0, 'sisa' => 0.0];
                $agg[$r['region']]['pelanggan'][$r['pihak_id']] = true;
                $agg[$r['region']]['faktur']++;
                $agg[$r['region']]['sisa'] = round($agg[$r['region']]['sisa'] + $r['sisa'], 2);
            }
            $out = array_map(fn ($a) => ['region' => $a['region'], 'pelanggan' => count($a['pelanggan']), 'faktur' => $a['faktur'], 'sisa' => $a['sisa']], array_values($agg));

            return ReportResult::table([
                ['key' => 'region', 'label' => $sub ? 'Sub Wilayah' : 'Wilayah', 'type' => 'text'],
                ['key' => 'pelanggan', 'label' => 'Jumlah Pelanggan', 'type' => 'int', 'sum' => true],
                ['key' => 'faktur', 'label' => 'Jumlah Faktur', 'type' => 'int', 'sum' => true],
                ['key' => 'sisa', 'label' => 'Sisa Piutang', 'type' => 'money', 'sum' => true],
            ], $out);
        }

        if (str_ends_with($variant, 'pelanggan')) {
            $agg = [];
            foreach ($rows as $r) {
                $k = $r['region'].'|'.$r['pihak_id'];
                $agg[$k] ??= ['region' => $r['region'], 'pihak_kode' => $r['pihak_kode'], 'pihak_nama' => $r['pihak_nama'], 'sisa' => 0.0];
                $agg[$k]['sisa'] = round($agg[$k]['sisa'] + $r['sisa'], 2);
            }

            return ReportResult::table([
                ['key' => 'pihak_kode', 'label' => 'Kode Pelanggan', 'type' => 'text'], ['key' => 'pihak_nama', 'label' => 'Pelanggan', 'type' => 'text'],
                ['key' => 'sisa', 'label' => 'Sisa Piutang', 'type' => 'money', 'sum' => true],
            ], array_values($agg), 'region');
        }

        return ReportResult::table([
            ['key' => 'no_transaksi', 'label' => 'No Transaksi', 'type' => 'text'], ['key' => 'tanggal', 'label' => 'Tanggal', 'type' => 'date'],
            ['key' => 'pihak_nama', 'label' => 'Pelanggan', 'type' => 'text'], ['key' => 'jatuh_tempo', 'label' => 'Jatuh Tempo', 'type' => 'date'],
            ['key' => 'sisa', 'label' => 'Sisa Piutang', 'type' => 'money', 'sum' => true],
        ], $rows, 'region');
    }
}
