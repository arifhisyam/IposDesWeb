<?php

namespace App\Services\Import;

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Supplier;
use App\Models\User;
use App\Services\MasterNumberingService;

/** Import Supplier / Pelanggan (Pengaturan/25). Kode kosong = dibuat otomatis dari Pengaturan Nomor Master. */
class PartnerImport extends ImportDefinition
{
    public function __construct(private readonly bool $customer) {}

    public function key(): string { return $this->customer ? 'pelanggan' : 'supplier'; }
    public function title(): string { return $this->customer ? 'Data Pelanggan' : 'Data Supplier'; }
    public function tableHints(): array { return $this->customer ? ['pelanggan', 'customer'] : ['supplier']; }

    public function columns(): array
    {
        $cols = [
            'kode' => ['label' => 'Kode', 'required' => false, 'sample' => ''],
            'nama' => ['label' => 'Nama', 'required' => true, 'sample' => $this->customer ? 'Budi Santoso' : 'PT Sumber Makmur'],
            'alamat' => ['label' => 'Alamat', 'required' => false, 'sample' => 'Jl. Mawar 1'],
            'kota' => ['label' => 'Kota', 'required' => false, 'sample' => 'Denpasar'],
            'provinsi' => ['label' => 'Provinsi', 'required' => false, 'sample' => 'Bali'],
            'kode_pos' => ['label' => 'Kode Pos', 'required' => false, 'sample' => ''],
            'telepon' => ['label' => 'Telepon', 'required' => false, 'aliases' => ['telp'], 'sample' => '0361-123'],
            'fax' => ['label' => 'Fax', 'required' => false, 'sample' => ''],
            'kontak' => ['label' => 'Kontak', 'required' => false, 'sample' => ''],
            'email' => ['label' => 'Email', 'required' => false, 'sample' => ''],
            'npwp' => ['label' => 'NPWP', 'required' => false, 'sample' => ''],
            'jatuh_tempo_hari' => ['label' => 'Jatuh Tempo (Hari)', 'required' => false, 'sample' => '30'],
            'keterangan' => ['label' => 'Keterangan', 'required' => false, 'sample' => ''],
        ];
        if ($this->customer) {
            $cols['grup'] = ['label' => 'Grup Pelanggan', 'required' => false, 'aliases' => ['grup'], 'sample' => ''];
            $cols['limit_piutang'] = ['label' => 'Limit Piutang', 'required' => false, 'sample' => '0'];
        }

        return $cols;
    }

    private function model(): string { return $this->customer ? Customer::class : Supplier::class; }

    public function validate(array $rows, array $ctx = []): array
    {
        $existing = $this->model()::query()->pluck('kode')->map(fn ($k) => strtolower($k))->flip()->all();
        $groups = $this->customer ? CustomerGroup::query()->get(['id', 'kode', 'nama'])->flatMap(fn ($g) => [strtolower($g->kode) => $g->id, strtolower($g->nama) => $g->id])->all() : [];
        $max = ['kode' => 40, 'nama' => 150, 'alamat' => 255, 'kota' => 80, 'provinsi' => 80, 'kode_pos' => 20, 'telepon' => 40, 'fax' => 40, 'kontak' => 100, 'email' => 120, 'npwp' => 40, 'keterangan' => 255];

        $valid = $errors = $seen = [];
        foreach ($rows as $r) {
            $n = $r['_row'];
            $e = [];
            if (trim((string) ($r['nama'] ?? '')) === '') { $e[] = 'Nama wajib diisi'; }
            foreach ($max as $f => $len) {
                if (mb_strlen((string) ($r[$f] ?? '')) > $len) { $e[] = $this->columns()[$f]['label']." maksimal {$len} karakter"; }
            }
            $kode = trim((string) ($r['kode'] ?? ''));
            if ($kode !== '') {
                if (isset($existing[strtolower($kode)])) { $e[] = "Kode {$kode} sudah terdaftar"; }
                if (isset($seen[strtolower($kode)])) { $e[] = "Kode {$kode} kembar dengan baris {$seen[strtolower($kode)]}"; }
                $seen[strtolower($kode)] = $n;
            }
            $hari = self::num($r['jatuh_tempo_hari'] ?? null);
            if (trim((string) ($r['jatuh_tempo_hari'] ?? '')) !== '' && ($hari === null || $hari < 0)) { $e[] = 'Jatuh Tempo harus angka tidak negatif'; }
            if (($r['email'] ?? '') !== '' && ! filter_var($r['email'], FILTER_VALIDATE_EMAIL)) { $e[] = 'Email tidak valid'; }
            $grup = null;
            $limit = 0.0;
            if ($this->customer) {
                if (trim((string) ($r['grup'] ?? '')) !== '') {
                    $grup = $groups[$this->norm($r['grup'])] ?? null;
                    $grup || $e[] = "Grup Pelanggan '{$r['grup']}' tidak terdaftar";
                }
                $limit = self::num($r['limit_piutang'] ?? null) ?? 0.0;
                if ($limit < 0) { $e[] = 'Limit Piutang tidak boleh negatif'; }
            }
            if ($e) {
                $errors[] = ['row' => $n, 'message' => implode('; ', $e)];

                continue;
            }
            $row = ['_row' => $n, 'kode' => $kode, 'jatuh_tempo_hari' => (int) ($hari ?? 0)];
            foreach (array_keys($max) as $f) {
                $row[$f] ??= trim((string) ($r[$f] ?? '')) ?: null;
            }
            $row['kode'] = $kode;
            if ($this->customer) { $row['customer_group_id'] = $grup; $row['limit_piutang'] = $limit; }
            $valid[] = $row;
        }

        return ['valid' => $valid, 'errors' => $errors];
    }

    public function providedCodes(array $valid): array
    {
        return array_values(array_filter(array_column($valid, 'kode')));
    }

    public function commit(array $valid, ?User $user = null): int
    {
        $numbering = app(MasterNumberingService::class);
        $entity = $this->customer ? 'pelanggan' : 'supplier';
        foreach ($valid as $v) {
            $attrs = collect($v)->except(['_row'])->all();
            $attrs['kode'] = $v['kode'] !== '' ? $v['kode'] : $numbering->generateNext($entity);
            $attrs['is_active'] = true;
            $this->model()::query()->create($attrs);
        }

        return count($valid);
    }
}
