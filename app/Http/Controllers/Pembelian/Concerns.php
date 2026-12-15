<?php

namespace App\Http\Controllers\Pembelian;

use App\Services\DocumentNumberService;
use App\Models\{Bank, EMoney, Supplier, Warehouse};
use Illuminate\Http\Request;

trait Concerns
{
    protected function kantor(Request $r): string
    {
        return $r->user()?->location_code ?: 'UTM';
    }

    /** Filter umum daftar: kata kunci, hari terakhir, gudang, urutan. */
    protected function listQuery($q, Request $r, array $searchCols, array $sortable, string $defaultSort = 'tanggal')
    {
        if ($k = trim((string) $r->query('q'))) {
            $q->where(function ($w) use ($k, $searchCols) {
                foreach ($searchCols as $c) {
                    $w->orWhere($c, 'like', "%{$k}%");
                }
                $w->orWhereHas('supplier', fn ($s) => $s->where('nama', 'like', "%{$k}%")->orWhere('kode', 'like', "%{$k}%"));
            });
        }
        if ($r->filled('gudang')) {
            $q->where('warehouse_id', $r->query('gudang'));
        }
        $days = (int) $r->query('hari', 7);
        if ($days > 0) {
            $q->whereDate('tanggal', '>=', now()->subDays($days)->toDateString());
        }
        $sort = in_array($r->query('urut'), $sortable, true) ? $r->query('urut') : $defaultSort;

        return $q->orderBy($sort, $r->query('arah') === 'asc' ? 'asc' : 'desc')->orderByDesc('id');
    }

    protected function lookups(): array
    {
        return [
            'suppliers' => Supplier::orderBy('nama')->get(['id', 'kode', 'nama', 'jatuh_tempo_hari']),
            'warehouses' => Warehouse::orderBy('kode')->get(['id', 'kode', \Illuminate\Support\Facades\DB::raw('COALESCE(fungsi, kode) as nama')]),
            'banks' => Bank::orderBy('kode')->get(['id', 'kode', 'nama_bank as nama']),
            'eMoneys' => EMoney::orderBy('kode')->get(['id', 'kode as nama', 'keterangan']),
        ];
    }

    protected function lineRules(bool $withSerials = true): array
    {
        return [
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.item_id' => ['required', 'integer', 'exists:items,id'],
            'lines.*.unit_id' => ['required', 'integer', 'exists:units,id'],
            'lines.*.qty' => ['required', 'numeric', 'gt:0'],
            'lines.*.harga' => ['required', 'numeric', 'min:0'],
            'lines.*.diskon' => ['nullable', 'regex:/^\s*\d+([.,]\d+)?(\s*\+\s*\d+([.,]\d+)?)*\s*$/'],
            'lines.*.ref_id' => ['nullable', 'integer'],
            'lines.*.serials' => ['nullable', 'array'],
        ];
    }

    protected function nextNo(string $prefix, Request $r): string
    {
        return app(DocumentNumberService::class)->peek($prefix, $this->kantor($r));
    }
}
