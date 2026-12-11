<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\ReportDefinition;
use App\Services\Reports\ReportResult;
use App\Services\StockMovementService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Mutasi Item (Laporan/51, 58): stok awal + masuk - keluar = stok akhir untuk satu bulan. */
class ItemMutationReport extends ReportDefinition
{
    public function key(): string { return 'mutasi-item'; }
    public function title(): string { return 'Mutasi Item'; }
    public function permission(): string { return 'laporan.hutang_piutang'; }

    public function variants(): array
    {
        return ['mutasi' => 'Laporan Mutasi Item', 'konversi' => 'Laporan Mutasi Konversi Item (Nilai Persediaan dalam Satuan Dasar)'];
    }

    public function fields(): array
    {
        return [
            ['name' => 'gudang', 'label' => 'Gudang', 'type' => 'select', 'source' => 'warehouses', 'blank' => '(Semua)'],
            ['name' => 'jenis', 'label' => 'Jenis', 'type' => 'select', 'source' => 'item_types', 'blank' => '(Semua)'],
            ['name' => 'merek', 'label' => 'Merek', 'type' => 'select', 'source' => 'brands', 'blank' => '(Semua)'],
            ['name' => 'supplier', 'label' => 'Supplier', 'type' => 'select', 'source' => 'suppliers', 'blank' => '(Semua)'],
            ['name' => 'bulan', 'label' => 'Periode', 'type' => 'select', 'options' => self::bulanOptions(), 'default' => (string) now()->month],
            ['name' => 'tahun', 'label' => 'Tahun', 'type' => 'number', 'default' => (string) now()->year, 'hidden_label' => true],
            ['name' => 'tampil_nol', 'label' => 'Tampil Stok Nol', 'type' => 'check', 'default' => false],
        ];
    }

    public function build(array $f, string $variant): ReportResult
    {
        $bulan = max(1, min(12, (int) ($f['bulan'] ?? now()->month)));
        $tahun = (int) ($f['tahun'] ?? now()->year) ?: now()->year;
        $from = Carbon::create($tahun, $bulan, 1)->startOfDay();
        $to = (clone $from)->endOfMonth();

        $attr = DB::table('items as i')->leftJoin('suppliers as sp', 'sp.id', '=', 'i.supplier_id')
            ->when(($f['jenis'] ?? '') !== '', fn ($q) => $q->where('i.item_type_id', (int) $f['jenis']))
            ->when(($f['merek'] ?? '') !== '', fn ($q) => $q->where('i.brand_id', (int) $f['merek']))
            ->when(($f['supplier'] ?? '') !== '', fn ($q) => $q->where('sp.kode', $f['supplier']))
            ->pluck('i.id')->flip();

        $gudang = ($f['gudang'] ?? '') !== '' ? (int) $f['gudang'] : null;
        $rows = [];
        foreach (app(StockMovementService::class)->mutationSummary($from, $to, $gudang) as $r) {
            if (! isset($attr[$r['item_id']])) {
                continue;
            }
            if (empty($f['tampil_nol']) && $r['stok_awal'] == 0 && $r['masuk'] == 0 && $r['keluar'] == 0 && $r['stok_akhir'] == 0) {
                continue;
            }
            $rows[] = $r + ['nilai_awal' => round($r['stok_awal'] * $r['hpp'], 2)];
        }

        $cols = [
            ['key' => 'kode', 'label' => 'Kode Item', 'type' => 'text'], ['key' => 'nama', 'label' => 'Nama Item', 'type' => 'text'], ['key' => 'satuan', 'label' => 'Satuan', 'type' => 'text'],
            ['key' => 'stok_awal', 'label' => 'Stok Awal', 'type' => 'qty', 'sum' => true], ['key' => 'masuk', 'label' => 'Masuk', 'type' => 'qty', 'sum' => true],
            ['key' => 'keluar', 'label' => 'Keluar', 'type' => 'qty', 'sum' => true], ['key' => 'stok_akhir', 'label' => 'Stok Akhir', 'type' => 'qty', 'sum' => true],
        ];
        if ($variant === 'konversi') {
            $cols[] = ['key' => 'hpp', 'label' => 'HPP / Sat. Dasar', 'type' => 'money'];
            $cols[] = ['key' => 'nilai_awal', 'label' => 'Nilai Awal', 'type' => 'money', 'sum' => true];
        }
        $cols[] = ['key' => 'nilai_akhir', 'label' => 'Nilai Persediaan', 'type' => 'money', 'sum' => true];

        return ReportResult::table($cols, $rows);
    }
}
