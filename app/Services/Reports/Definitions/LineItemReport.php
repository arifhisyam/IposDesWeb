<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\ReportDefinition;
use App\Services\Reports\ReportResult;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Dasar laporan "per item": agregasi baris dokumen (pembelian, penjualan, retur) per item,
 * opsional dikelompokkan per jenis / merek / pelanggan / hari / sales.
 */
abstract class LineItemReport extends ReportDefinition
{
    protected string $docTable;
    protected string $lineTable;
    protected string $fk;
    protected string $partyTable;
    protected string $partyFk;
    protected string $partyLabel;
    protected string $partySource;
    protected bool $hasSales = false;
    protected bool $hasBrand = false;
    /** Kolom di dokumen yang menunjuk faktur penjualan untuk lookup tim sales. */
    protected string $saleKey = 'd.id';
    protected string $valueLabel = 'Nilai';

    /** @return array<string,array{group:?string,row:string}> */
    abstract protected function variantConfig(): array;

    public function fields(): array
    {
        $f = [
            ['name' => 'item_dari', 'label' => 'Dari Item', 'type' => 'text'],
            ['name' => 'item_sampai', 'label' => 's/d', 'type' => 'text', 'hidden_label' => true],
        ];
        $f = array_merge($f, self::periodeFields());
        $f[] = ['name' => 'pihak_dari', 'label' => $this->partyLabel, 'type' => 'select', 'source' => $this->partySource, 'blank' => '(Semua)'];
        $f[] = ['name' => 'pihak_sampai', 'label' => 's/d', 'type' => 'select', 'source' => $this->partySource, 'blank' => '(Semua)', 'hidden_label' => true];
        if ($this->hasSales) {
            $f[] = ['name' => 'sales', 'label' => 'Sales', 'type' => 'select', 'source' => 'salespeople_id', 'blank' => '(Semua)'];
        }
        $f[] = ['name' => 'jenis', 'label' => 'Jenis', 'type' => 'select', 'source' => 'item_types', 'blank' => '(Semua)'];
        if ($this->hasBrand) {
            $f[] = ['name' => 'merek', 'label' => 'Merek', 'type' => 'select', 'source' => 'brands', 'blank' => '(Semua)'];
        }
        $f[] = self::tipeItemField();
        $f[] = ['name' => 'urut', 'label' => 'Urut Berdasar', 'type' => 'select', 'default' => 'jumlah',
            'options' => [['jumlah', 'Jumlah'], ['nilai', $this->valueLabel], ['kode', 'Kode Item'], ['nama', 'Nama Item']]];
        $f[] = ['name' => 'arah', 'label' => 'Arah', 'type' => 'select', 'default' => 'desc', 'options' => [['asc', 'Naik'], ['desc', 'Turun']]];

        return $f;
    }

    public function build(array $f, string $variant): ReportResult
    {
        $cfg = $this->variantConfig()[$variant];
        $group = $cfg['group'];
        $row = $cfg['row'];
        $perSales = $group === 'sales';

        $q = DB::table("{$this->lineTable} as l")
            ->join("{$this->docTable} as d", 'd.id', '=', "l.{$this->fk}")
            ->join("{$this->partyTable} as p", 'p.id', '=', "d.{$this->partyFk}")
            ->join('items as i', 'i.id', '=', 'l.item_id')
            ->leftJoin('item_types as t', 't.id', '=', 'i.item_type_id')
            ->leftJoin('brands as b', 'b.id', '=', 'i.brand_id')
            ->leftJoin('units as bu', 'bu.id', '=', 'i.base_unit_id');

        $this->periode($q, 'd.tanggal', $f);
        $this->rentang($q, 'i.kode', $f['item_dari'] ?? null, $f['item_sampai'] ?? null);
        $this->rentang($q, 'p.kode', $f['pihak_dari'] ?? null, $f['pihak_sampai'] ?? null);
        if (! empty($f['jenis'])) {
            $q->where('i.item_type_id', (int) $f['jenis']);
        }
        if (! empty($f['merek'])) {
            $q->where('i.brand_id', (int) $f['merek']);
        }
        $tipe = $f['tipe'] ?? [];
        $q->whereIn('i.tipe', $tipe ?: ['__none__']);

        if ($this->hasSales && ! empty($f['sales'])) {
            $q->whereExists(fn ($s) => $s->selectRaw('1')->from('sale_salespeople as fs')
                ->whereRaw("fs.sale_id = {$this->saleKey}")->where('fs.salesperson_id', (int) $f['sales']));
        }

        $porsi = '1';
        if ($perSales) {
            $q->leftJoin('sale_salespeople as ssp', DB::raw('ssp.sale_id'), '=', DB::raw($this->saleKey))
                ->leftJoin('salespeople as sp', 'sp.id', '=', 'ssp.salesperson_id');
            $porsi = 'COALESCE(ssp.porsi_persen, 100) / 100.0';
        }
        if ($row === 'supplier') {
            $q->leftJoin('suppliers as sup', 'sup.id', '=', 'i.supplier_id');
        }

        $groupExpr = match ($group) {
            'jenis' => "COALESCE(t.nama, '(Tanpa Jenis)')",
            'merek' => "COALESCE(b.nama, '(Tanpa Merek)')",
            'pihak' => 'p.nama',
            'hari' => 'd.tanggal',
            'sales' => "COALESCE(sp.nama, '(Tanpa Sales)')",
            default => null,
        };

        [$rowSel, $rowGroup, $cols] = match ($row) {
            'supplier' => [
                ["COALESCE(sup.kode, '-') as kode", "COALESCE(sup.nama, '(Tanpa Supplier)') as nama"],
                ['sup.id', 'sup.kode', 'sup.nama'],
                [['key' => 'kode', 'label' => 'Kode Supplier', 'type' => 'text'], ['key' => 'nama', 'label' => 'Nama Supplier', 'type' => 'text']],
            ],
            'pihak' => [
                ['p.kode as kode', 'p.nama as nama'],
                ['p.id', 'p.kode', 'p.nama'],
                [['key' => 'kode', 'label' => $this->partyLabel, 'type' => 'text'], ['key' => 'nama', 'label' => 'Nama', 'type' => 'text']],
            ],
            default => [
                ['i.kode as kode', 'i.nama as nama', 'bu.kode as satuan'],
                ['i.id', 'i.kode', 'i.nama', 'bu.kode'],
                [['key' => 'kode', 'label' => 'Kode Item', 'type' => 'text'], ['key' => 'nama', 'label' => 'Nama Item', 'type' => 'text'], ['key' => 'satuan', 'label' => 'Satuan', 'type' => 'text']],
            ],
        };

        $select = array_map(fn ($s) => DB::raw($s), $rowSel);
        $select[] = DB::raw("SUM(l.qty_base * {$porsi}) as qty");
        $select[] = DB::raw("SUM(l.subtotal * {$porsi}) as nilai");
        if ($groupExpr) {
            array_unshift($select, DB::raw("{$groupExpr} as grp"));
        }
        $groupBy = $rowGroup;
        if ($groupExpr) {
            array_unshift($groupBy, DB::raw($groupExpr));
        }
        $q->groupBy($groupBy);

        if ($groupExpr) {
            $q->orderByRaw("{$groupExpr} asc");
        }
        $dir = $this->urut($f['arah'] ?? 'desc');
        match ($f['urut'] ?? 'jumlah') {
            'nilai' => $q->orderByRaw("SUM(l.subtotal * {$porsi}) {$dir}"),
            'kode' => $q->orderBy($row === 'supplier' ? 'sup.kode' : ($row === 'pihak' ? 'p.kode' : 'i.kode'), $dir),
            'nama' => $q->orderBy($row === 'supplier' ? 'sup.nama' : ($row === 'pihak' ? 'p.nama' : 'i.nama'), $dir),
            default => $q->orderByRaw("SUM(l.qty_base * {$porsi}) {$dir}"),
        };

        $rows = $q->get($select)->map(fn ($r) => $this->castRow($r))->all();
        $cols[] = ['key' => 'qty', 'label' => 'Jumlah', 'type' => 'qty', 'sum' => true];
        $cols[] = ['key' => 'nilai', 'label' => $this->valueLabel, 'type' => 'money', 'sum' => true];

        return ReportResult::table($cols, $rows, $groupExpr ? 'grp' : null, $group === 'hari' ? fn ($r) => date('d/m/Y', strtotime($r['grp'])) : null);
    }
}
