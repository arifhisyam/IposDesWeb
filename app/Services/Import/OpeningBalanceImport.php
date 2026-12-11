<?php

namespace App\Services\Import;

use App\Models\Customer;
use App\Models\Supplier;
use App\Models\User;
use App\Services\PurchasingService;
use App\Services\SalesService;

/** Saldo Awal hutang (per supplier) / piutang (per pelanggan) dari program lama; diposting lewat service resminya. */
class OpeningBalanceImport extends ImportDefinition
{
    public function __construct(private readonly bool $receivable) {}

    public function key(): string { return $this->receivable ? 'saldo_piutang' : 'saldo_hutang'; }
    public function title(): string { return $this->receivable ? 'Saldo Awal Piutang' : 'Saldo Awal Hutang'; }
    public function tableHints(): array { return $this->receivable ? ['piutang'] : ['hutang']; }

    public function columns(): array
    {
        $who = $this->receivable ? 'Kode Pelanggan' : 'Kode Supplier';

        return [
            'kode_mitra' => ['label' => $who, 'required' => true, 'aliases' => ['kode', 'kode_supplier', 'kode_pelanggan'], 'sample' => $this->receivable ? 'PL0001' : 'SP0001'],
            'tanggal' => ['label' => 'Tanggal', 'required' => true, 'sample' => '2026-01-01'],
            'jumlah' => ['label' => 'Jumlah', 'required' => true, 'aliases' => ['saldo', 'total'], 'sample' => '1500000'],
            'jatuh_tempo' => ['label' => 'Jatuh Tempo', 'required' => false, 'sample' => ''],
            'no_faktur' => ['label' => 'No Faktur', 'required' => false, 'sample' => ''],
            'keterangan' => ['label' => 'Keterangan', 'required' => false, 'sample' => 'Saldo awal'],
        ];
    }

    public function validate(array $rows, array $ctx = []): array
    {
        $model = $this->receivable ? Customer::class : Supplier::class;
        $known = $model::query()->pluck('id', 'kode')->mapWithKeys(fn ($id, $k) => [strtolower($k) => $id])->all();
        $pending = array_map('strtolower', $ctx[$this->receivable ? 'pelanggan' : 'supplier'] ?? []);

        $valid = $errors = [];
        foreach ($rows as $r) {
            $e = [];
            $kode = $this->norm($r['kode_mitra'] ?? '');
            if ($kode === '') { $e[] = $this->columns()['kode_mitra']['label'].' wajib diisi'; }
            elseif (! isset($known[$kode]) && ! in_array($kode, $pending, true)) { $e[] = "{$r['kode_mitra']} tidak terdaftar"; }
            $tgl = self::date($r['tanggal'] ?? null);
            $tgl || $e[] = 'Tanggal tidak valid (gunakan YYYY-MM-DD atau DD/MM/YYYY)';
            $jml = self::num($r['jumlah'] ?? null);
            ($jml === null || $jml <= 0) && $e[] = 'Jumlah harus lebih dari 0';
            $tempo = null;
            if (trim((string) ($r['jatuh_tempo'] ?? '')) !== '') {
                $tempo = self::date($r['jatuh_tempo']);
                $tempo || $e[] = 'Jatuh Tempo tidak valid';
            }
            if ($e) {
                $errors[] = ['row' => $r['_row'], 'message' => implode('; ', $e)];

                continue;
            }
            $valid[] = ['_row' => $r['_row'], 'kode' => $kode, 'tanggal' => $tgl, 'jumlah' => round($jml, 2), 'jatuh_tempo' => $tempo,
                'no_faktur' => trim((string) ($r['no_faktur'] ?? '')) ?: null, 'keterangan' => trim((string) ($r['keterangan'] ?? '')) ?: 'Saldo awal (impor)'];
        }

        return ['valid' => $valid, 'errors' => $errors];
    }

    public function commit(array $valid, ?User $user = null): int
    {
        $model = $this->receivable ? Customer::class : Supplier::class;
        $ids = $model::query()->pluck('id', 'kode')->mapWithKeys(fn ($id, $k) => [strtolower($k) => $id])->all();
        foreach ($valid as $v) {
            $base = ['tanggal' => $v['tanggal'], 'total' => $v['jumlah'], 'jatuh_tempo' => $v['jatuh_tempo'], 'keterangan' => $v['keterangan'], 'kantor' => $user?->location_code ?: 'UTM'];
            if ($this->receivable) {
                app(SalesService::class)->saveOpeningReceivable($base + ['customer_id' => $ids[$v['kode']], 'no_faktur_ref' => $v['no_faktur']], $user?->id);
            } else {
                app(PurchasingService::class)->saveOpeningDebt($base + ['supplier_id' => $ids[$v['kode']], 'no_faktur_supplier' => $v['no_faktur']], $user?->id);
            }
        }

        return count($valid);
    }
}
