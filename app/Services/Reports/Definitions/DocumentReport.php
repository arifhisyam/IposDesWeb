<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\ReportDefinition;
use App\Services\Reports\ReportResult;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Dasar laporan dokumen (PO, Pembelian, Retur Beli, SO, Penjualan, Retur Jual):
 * Rekap (satu baris per dokumen), Detail (per baris item, dikelompokkan per dokumen), dan Harian.
 * Subclass cukup mengisi konfigurasi tabel.
 */
abstract class DocumentReport extends ReportDefinition
{
    protected string $table;
    protected string $itemTable;
    protected string $fk;
    protected string $partyTable;
    protected string $partyFk;
    protected string $partyLabel;
    protected string $partySource;
    protected bool $hasSales = false;
    /** @var array<string,string> kolom nominal rekap: kolom => label */
    protected array $amounts = ['subtotal' => 'Subtotal', 'potongan' => 'Potongan', 'pajak_nominal' => 'Pajak', 'biaya_lain' => 'Biaya Lain', 'total' => 'Total'];

    public function fields(): array
    {
        $f = self::periodeFields();
        $f[] = ['name' => 'no_dari', 'label' => 'No Transaksi', 'type' => 'text'];
        $f[] = ['name' => 'no_sampai', 'label' => 's/d', 'type' => 'text', 'hidden_label' => true];
        $f[] = ['name' => 'pihak_dari', 'label' => $this->partyLabel, 'type' => 'select', 'source' => $this->partySource, 'blank' => '(Semua)'];
        $f[] = ['name' => 'pihak_sampai', 'label' => 's/d', 'type' => 'select', 'source' => $this->partySource, 'blank' => '(Semua)', 'hidden_label' => true];
        if ($this->hasSales) {
            foreach ([1, 2, 3, 4] as $i) {
                $f[] = ['name' => "sales_{$i}", 'label' => "Sales {$i}", 'type' => 'select', 'source' => 'salespeople_id', 'blank' => '(Semua)'];
            }
        }
        $f[] = ['name' => 'gudang', 'label' => 'Gudang', 'type' => 'select', 'source' => 'warehouses', 'blank' => '(Semua)'];
        $f[] = ['name' => 'user', 'label' => 'User', 'type' => 'select', 'source' => 'users', 'blank' => '(Semua)'];

        return array_merge($f, $this->extraFields());
    }

    protected function extraFields(): array
    {
        return [];
    }

    protected function extraFilter(Builder $q, array $f): void {}

    /** Query dokumen dengan semua filter. */
    protected function docs(array $f): Builder
    {
        $q = DB::table("{$this->table} as d")
            ->join("{$this->partyTable} as p", 'p.id', '=', "d.{$this->partyFk}")
            ->leftJoin('warehouses as w', 'w.id', '=', 'd.warehouse_id')
            ->leftJoin('users as u', 'u.id', '=', 'd.created_by');
        $this->periode($q, 'd.tanggal', $f);
        $this->rentang($q, 'd.no_transaksi', $f['no_dari'] ?? null, $f['no_sampai'] ?? null);
        $this->rentang($q, 'p.kode', $f['pihak_dari'] ?? null, $f['pihak_sampai'] ?? null);
        if (! empty($f['gudang'])) {
            $q->where('d.warehouse_id', (int) $f['gudang']);
        }
        if (! empty($f['user'])) {
            $q->where('d.created_by', (int) $f['user']);
        }
        if ($this->hasSales) {
            foreach ([1, 2, 3, 4] as $i) {
                if (! empty($f["sales_{$i}"])) {
                    $q->whereExists(fn ($s) => $s->select(DB::raw(1))->from('sale_salespeople as ss')
                        ->whereColumn('ss.sale_id', 'd.id')->where('ss.urutan', $i)->where('ss.salesperson_id', (int) $f["sales_{$i}"]));
                }
            }
        }
        $this->extraFilter($q, $f);

        return $q;
    }

    protected function amountColumns(): array
    {
        $cols = [];
        foreach ($this->amounts as $k => $label) {
            $cols[] = ['key' => $k, 'label' => $label, 'type' => 'money', 'sum' => true];
        }

        return $cols;
    }

    protected function rekapOrder(Builder $q, string $variant): void
    {
        $q->orderBy('d.tanggal')->orderBy('d.no_transaksi');
    }

    public function build(array $f, string $variant): ReportResult
    {
        return match (true) {
            str_contains($variant, 'detail') => $this->detail($f, $variant),
            $variant === 'harian' => $this->harian($f),
            default => $this->rekap($f, $variant),
        };
    }

    protected function rekap(array $f, string $variant): ReportResult
    {
        $q = $this->docs($f);
        $this->rekapOrder($q, $variant);
        $sel = ['d.no_transaksi', 'd.tanggal', 'p.kode as pihak_kode', 'p.nama as pihak_nama', 'w.kode as gudang'];
        foreach (array_keys($this->amounts) as $k) {
            $sel[] = "d.{$k}";
        }
        $rows = $q->get($sel)->map(fn ($r) => $this->castRow($r))->all();

        return ReportResult::table(array_merge([
            ['key' => 'no_transaksi', 'label' => 'No Transaksi', 'type' => 'text'],
            ['key' => 'tanggal', 'label' => 'Tanggal', 'type' => 'date'],
            ['key' => 'pihak_kode', 'label' => $this->partyLabel, 'type' => 'text'],
            ['key' => 'pihak_nama', 'label' => 'Nama', 'type' => 'text'],
            ['key' => 'gudang', 'label' => 'Gudang', 'type' => 'text'],
        ], $this->amountColumns()), $rows);
    }

    protected function detail(array $f, string $variant): ReportResult
    {
        $q = $this->docs($f)->join("{$this->itemTable} as l", "l.{$this->fk}", '=', 'd.id')
            ->join('items as i', 'i.id', '=', 'l.item_id')
            ->leftJoin('units as un', 'un.id', '=', 'l.unit_id');
        $this->detailOrder($q, $variant);
        $rows = $q->get(['d.no_transaksi', 'd.tanggal', 'p.nama as pihak_nama', 'i.kode as item_kode', 'i.nama as item_nama',
            'un.kode as satuan', 'l.qty', 'l.harga', 'l.diskon', 'l.subtotal'])
            ->map(fn ($r) => $this->castRow($r))->all();

        return ReportResult::table([
            ['key' => 'item_kode', 'label' => 'Kode Item', 'type' => 'text'],
            ['key' => 'item_nama', 'label' => 'Nama Item', 'type' => 'text'],
            ['key' => 'satuan', 'label' => 'Satuan', 'type' => 'text'],
            ['key' => 'qty', 'label' => 'Qty', 'type' => 'qty', 'sum' => true],
            ['key' => 'harga', 'label' => 'Harga', 'type' => 'money'],
            ['key' => 'diskon', 'label' => 'Diskon', 'type' => 'text'],
            ['key' => 'subtotal', 'label' => 'Subtotal', 'type' => 'money', 'sum' => true],
        ], $rows, 'no_transaksi', fn ($r) => "{$r['no_transaksi']}  |  ".date('d/m/Y', strtotime($r['tanggal']))."  |  {$r['pihak_nama']}");
    }

    protected function detailOrder(Builder $q, string $variant): void
    {
        $q->orderBy('d.tanggal')->orderBy('d.no_transaksi')->orderBy('l.id');
    }

    protected function harian(array $f): ReportResult
    {
        $q = $this->docs($f)->groupBy('d.tanggal')->orderBy('d.tanggal');
        $sel = [DB::raw('d.tanggal as tanggal'), DB::raw('COUNT(*) as jumlah')];
        foreach (array_keys($this->amounts) as $k) {
            $sel[] = DB::raw("COALESCE(SUM(d.{$k}),0) as {$k}");
        }
        $rows = $q->get($sel)->map(fn ($r) => $this->castRow($r))->all();

        return ReportResult::table(array_merge([
            ['key' => 'tanggal', 'label' => 'Tanggal', 'type' => 'date'],
            ['key' => 'jumlah', 'label' => 'Jumlah Transaksi', 'type' => 'int', 'sum' => true],
        ], $this->amountColumns()), $rows);
    }
}
