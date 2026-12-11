<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\ReportDefinition;
use App\Services\Reports\ReportResult;
use Illuminate\Support\Facades\DB;

/** Item Serial (Laporan/56): daftar nomor serial beserta status dan lokasinya. */
class ItemSerialReport extends ReportDefinition
{
    public function key(): string { return 'item-serial'; }
    public function title(): string { return 'Item Serial'; }
    public function permission(): string { return 'laporan.hutang_piutang'; }
    public function variants(): array { return ['serial' => 'Laporan Item Serial']; }

    public function fields(): array
    {
        return [
            ['name' => 'item_dari', 'label' => 'Dari Item', 'type' => 'text'],
            ['name' => 'item_sampai', 'label' => 's/d', 'type' => 'text', 'hidden_label' => true],
            ['name' => 'supplier', 'label' => 'Supplier', 'type' => 'select', 'source' => 'suppliers', 'blank' => '(Semua)'],
            ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'default' => '',
                'options' => [['', 'Semua'], ['available', 'Tersedia'], ['sold', 'Terjual'], ['returned', 'Retur']]],
        ];
    }

    public function build(array $f, string $variant): ReportResult
    {
        $q = DB::table('item_serials as s')->join('items as i', 'i.id', '=', 's.item_id')
            ->leftJoin('warehouses as w', 'w.id', '=', 's.warehouse_id')->leftJoin('suppliers as sp', 'sp.id', '=', 'i.supplier_id');
        $this->rentang($q, 'i.kode', $f['item_dari'] ?? null, $f['item_sampai'] ?? null);
        if (($f['supplier'] ?? '') !== '') {
            $q->where('sp.kode', $f['supplier']);
        }
        if (($f['status'] ?? '') !== '') {
            $q->where('s.status', $f['status']);
        }
        $label = ['available' => 'Tersedia', 'sold' => 'Terjual', 'returned' => 'Retur'];
        $rows = $q->orderBy('i.kode')->orderBy('s.serial_number')
            ->get(['i.kode as item_kode', 'i.nama as item_nama', 's.serial_number', 's.status', 'w.kode as gudang', 'sp.nama as supplier', 's.notes'])
            ->map(function ($r) use ($label) {
                $a = $this->castRow($r);
                $a['status'] = $label[$r->status] ?? $r->status;
                $a['jumlah'] = 1;

                return $a;
            })->all();

        return ReportResult::table([
            ['key' => 'serial_number', 'label' => 'No Serial', 'type' => 'text'], ['key' => 'status', 'label' => 'Status', 'type' => 'text'],
            ['key' => 'gudang', 'label' => 'Gudang', 'type' => 'text'], ['key' => 'supplier', 'label' => 'Supplier', 'type' => 'text'],
            ['key' => 'jumlah', 'label' => 'Jumlah', 'type' => 'int', 'sum' => true],
        ], $rows, 'item_kode', fn ($r) => $r['item_kode'].' - '.$r['item_nama']);
    }
}
