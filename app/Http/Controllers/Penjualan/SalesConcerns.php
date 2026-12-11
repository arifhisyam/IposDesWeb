<?php

namespace App\Http\Controllers\Penjualan;

use App\Models\Bank;
use App\Models\Customer;
use App\Models\EMoney;
use App\Models\Salesperson;
use App\Models\Warehouse;
use App\Services\DocumentNumberService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

trait SalesConcerns
{
    protected function kantor(Request $r): string
    {
        return $r->user()?->location_code ?: 'UTM';
    }

    protected function listQuery($q, Request $r, array $searchCols, array $sortable, string $defaultSort = 'tanggal')
    {
        if ($k = trim((string) $r->query('q'))) {
            $q->where(function ($w) use ($k, $searchCols) {
                foreach ($searchCols as $c) {
                    $w->orWhere($c, 'like', "%{$k}%");
                }
                $w->orWhereHas('customer', fn ($c) => $c->where('nama', 'like', "%{$k}%")->orWhere('kode', 'like', "%{$k}%"));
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
            'customers' => Customer::with('customerGroup:id,kode,nama,level_harga')->orderBy('kode')
                ->get(['id', 'kode', 'nama', 'customer_group_id', 'jatuh_tempo_hari', 'total_poin', 'limit_piutang', 'saldo_piutang']),
            'salespeople' => Salesperson::where('is_active', true)->orderBy('kode')->get(['id', 'kode', 'nama', 'komisi_persen']),
            'warehouses' => Warehouse::orderBy('kode')->get(['id', 'kode', DB::raw('COALESCE(fungsi, kode) as nama')]),
            'banks' => Bank::orderBy('kode')->get(['id', 'kode', 'nama_bank as nama']),
            'eMoneys' => EMoney::orderBy('kode')->get(['id', 'kode as nama', 'keterangan']),
        ];
    }

    protected function lineRules(): array
    {
        return [
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.item_id' => ['required', 'integer', 'exists:items,id'],
            'lines.*.unit_id' => ['required', 'integer', 'exists:units,id'],
            'lines.*.qty' => ['required', 'numeric', 'gt:0'],
            'lines.*.harga' => ['nullable', 'numeric', 'min:0'], // kosong = Multi Harga Jual otomatis
            'lines.*.sumber_harga' => ['nullable', 'string', 'max:20'],
            'lines.*.diskon' => ['nullable', 'regex:/^\s*\d+([.,]\d+)?(\s*\+\s*\d+([.,]\d+)?)*\s*$/'],
            'lines.*.ref_id' => ['nullable', 'integer'],
            'lines.*.serials' => ['nullable', 'array'],
        ];
    }

    /** Field header bersama SO & faktur: diskon nota bertingkat ("5+2") selain potongan nominal. */
    protected function notaRules(): array
    {
        return [
            'potongan' => ['nullable', 'numeric', 'min:0'],
            'diskon_nota' => ['nullable', 'regex:/^\s*\d+([.,]\d+)?(\s*\+\s*\d+([.,]\d+)?)*\s*$/'],
            'pajak_persen' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'biaya_lain' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    protected function nextNo(string $prefix, Request $r): string
    {
        return app(DocumentNumberService::class)->peek($prefix, $this->kantor($r));
    }
}
