<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\ReportDefinition;
use App\Services\Reports\ReportResult;
use Illuminate\Support\Facades\DB;

/** Daftar Supplier / Pelanggan / Sales (Laporan/03-05): rentang kode, urut kode atau nama. */
class PartnerListReport extends ReportDefinition
{
    public function __construct(private readonly string $kind) {}

    public function key(): string
    {
        return ['supplier' => 'data-supplier', 'customer' => 'data-pelanggan', 'sales' => 'data-sales'][$this->kind];
    }

    public function title(): string
    {
        return ['supplier' => 'Laporan Data Supplier', 'customer' => 'Laporan Data Pelanggan', 'sales' => 'Laporan Data Sales'][$this->kind];
    }

    public function variants(): array
    {
        return [$this->kind => 'Daftar '.['supplier' => 'Supplier', 'customer' => 'Pelanggan', 'sales' => 'Sales'][$this->kind]];
    }

    public function fields(): array
    {
        $f = [
            ['name' => 'kode_dari', 'label' => 'Dari Kode', 'type' => 'text'],
            ['name' => 'kode_sampai', 'label' => 's/d', 'type' => 'text', 'hidden_label' => true],
        ];
        if ($this->kind === 'customer') {
            $f[] = ['name' => 'grup', 'label' => 'Grup', 'type' => 'select', 'source' => 'customer_groups', 'blank' => '(Semua)'];
            $f[] = ['name' => 'wilayah', 'label' => 'Wilayah', 'type' => 'select', 'source' => 'regions', 'blank' => '(Semua)'];
        }
        $f[] = ['name' => 'urut', 'label' => 'Urut Berdasar', 'type' => 'select', 'default' => 'kode', 'options' => [['kode', 'Kode'], ['nama', 'Nama']]];
        $f[] = self::arahField();

        return $f;
    }

    public function build(array $f, string $variant): ReportResult
    {
        $table = ['supplier' => 'suppliers', 'customer' => 'customers', 'sales' => 'salespeople'][$this->kind];
        $q = DB::table("{$table} as x");
        $this->rentang($q, 'x.kode', $f['kode_dari'] ?? null, $f['kode_sampai'] ?? null);
        if ($this->kind === 'customer') {
            $q->leftJoin('customer_groups as g', 'g.id', '=', 'x.customer_group_id')->leftJoin('regions as r', 'r.id', '=', 'x.region_id');
            if (! empty($f['grup'])) {
                $q->where('x.customer_group_id', (int) $f['grup']);
            }
            if (! empty($f['wilayah'])) {
                $q->where('x.region_id', (int) $f['wilayah']);
            }
        }
        $q->orderBy(($f['urut'] ?? 'kode') === 'nama' ? 'x.nama' : 'x.kode', $this->urut($f['arah'] ?? 'asc'));

        $common = ['x.kode', 'x.nama', 'x.alamat', 'x.kota', 'x.telepon', 'x.kontak', 'x.email'];
        $sel = match ($this->kind) {
            'supplier' => array_merge($common, ['x.npwp', 'x.jatuh_tempo_hari', 'x.saldo_hutang']),
            'customer' => array_merge($common, ['g.nama as grup', 'r.nama as wilayah', 'x.limit_piutang', 'x.jatuh_tempo_hari', 'x.saldo_piutang', 'x.total_poin']),
            default => array_merge($common, ['x.komisi_persen', 'x.komisi_nominal']),
        };
        $rows = $q->get($sel)->map(fn ($r) => $this->castRow($r))->all();

        $cols = [
            ['key' => 'kode', 'label' => 'Kode', 'type' => 'text'], ['key' => 'nama', 'label' => 'Nama', 'type' => 'text'],
            ['key' => 'alamat', 'label' => 'Alamat', 'type' => 'text'], ['key' => 'kota', 'label' => 'Kota', 'type' => 'text'],
            ['key' => 'telepon', 'label' => 'Telepon', 'type' => 'text'], ['key' => 'kontak', 'label' => 'Kontak', 'type' => 'text'],
        ];
        $cols = array_merge($cols, match ($this->kind) {
            'supplier' => [['key' => 'npwp', 'label' => 'NPWP', 'type' => 'text'], ['key' => 'jatuh_tempo_hari', 'label' => 'Tempo (hari)', 'type' => 'int'], ['key' => 'saldo_hutang', 'label' => 'Saldo Hutang', 'type' => 'money', 'sum' => true]],
            'customer' => [['key' => 'grup', 'label' => 'Grup', 'type' => 'text'], ['key' => 'wilayah', 'label' => 'Wilayah', 'type' => 'text'], ['key' => 'limit_piutang', 'label' => 'Limit Piutang', 'type' => 'money'],
                ['key' => 'saldo_piutang', 'label' => 'Saldo Piutang', 'type' => 'money', 'sum' => true], ['key' => 'total_poin', 'label' => 'Point', 'type' => 'qty']],
            default => [['key' => 'komisi_persen', 'label' => 'Komisi %', 'type' => 'pct'], ['key' => 'komisi_nominal', 'label' => 'Komisi Nominal', 'type' => 'money']],
        });

        return ReportResult::table($cols, $rows);
    }
}
