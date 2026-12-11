<?php

namespace App\Services\Reports;

use Illuminate\Support\Facades\DB;

/** Sumber pilihan dropdown filter. Nilai = kode (untuk rentang) kecuali disebut lain. */
class ReportOptions
{
    public static function get(string $source): array
    {
        return match ($source) {
            'suppliers' => self::pairs('suppliers', 'kode', 'nama'),
            'customers' => self::pairs('customers', 'kode', 'nama'),
            'salespeople' => self::pairs('salespeople', 'kode', 'nama'),
            'salespeople_id' => self::pairs('salespeople', 'id', 'nama'),
            'warehouses' => self::pairs('warehouses', 'id', 'kode'),
            'item_types' => self::pairs('item_types', 'id', 'nama'),
            'brands' => self::pairs('brands', 'id', 'nama'),
            'users' => self::pairs('users', 'id', 'name'),
            'regions' => self::regions(false),
            'subregions' => self::regions(true),
            'emoneys' => self::pairs('e_moneys', 'id', 'keterangan'),
            'accounts' => self::accounts(),
            'customer_groups' => self::pairs('customer_groups', 'id', 'nama'),
            default => [],
        };
    }

    private static function pairs(string $table, string $value, string $label): array
    {
        return DB::table($table)->orderBy($label)->get([$value, $label])
            ->map(fn ($r) => [(string) $r->{$value}, (string) $r->{$label}])->all();
    }

    private static function accounts(): array
    {
        return DB::table('accounts')->orderBy('kode')->get(['kode', 'nama'])->map(fn ($r) => [$r->kode, $r->kode.' - '.$r->nama])->all();
    }

    private static function regions(bool $sub): array
    {
        return DB::table('regions')->when($sub, fn ($q) => $q->whereNotNull('parent_id'), fn ($q) => $q->whereNull('parent_id'))
            ->orderBy('nama')->get(['id', 'nama'])->map(fn ($r) => [(string) $r->id, $r->nama])->all();
    }

    /** Resolusi opsi untuk seluruh field laporan sekaligus. */
    public static function forFields(array $fields): array
    {
        $out = [];
        foreach ($fields as $fld) {
            if (! empty($fld['source']) && ! isset($out[$fld['source']])) {
                $out[$fld['source']] = self::get($fld['source']);
            }
        }

        return $out;
    }
}
