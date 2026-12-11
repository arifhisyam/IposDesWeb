<?php

namespace App\Services\Reports;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;

/**
 * Satu layar laporan (mis. "Laporan Penjualan"). Query/perhitungan ada di build();
 * renderer (tabel, cetak, CSV) hanya mengonsumsi ReportResult.
 */
abstract class ReportDefinition
{
    abstract public function key(): string;

    abstract public function title(): string;

    /** @return array<string,string> kunci jenis => label */
    abstract public function variants(): array;

    /** Spesifikasi filter yang dirender halaman: [{name,label,type,source?,options?,default?,group?}] */
    public function fields(): array
    {
        return [];
    }

    abstract public function build(array $f, string $variant): ReportResult;

    public function permission(): string
    {
        return 'laporan.operasional';
    }

    public function isChart(): bool
    {
        return false;
    }

    public function defaultVariant(): string
    {
        return array_key_first($this->variants());
    }

    /** Filter dengan nilai bawaan dan normalisasi. */
    public function normalize(array $input): array
    {
        $out = [];
        foreach ($this->fields() as $fld) {
            $name = $fld['name'];
            $val = $input[$name] ?? null;
            if ($val === null || $val === '') {
                $val = $fld['default'] ?? ($fld['type'] === 'checks' ? ($fld['default'] ?? []) : '');
            }
            if ($fld['type'] === 'check') {
                $val = filter_var($val, FILTER_VALIDATE_BOOLEAN);
            }
            if ($fld['type'] === 'checks') {
                $val = is_array($val) ? array_values($val) : array_values(array_filter(explode(',', (string) $val)));
            }
            $out[$name] = $val;
        }

        return $out;
    }

    // ------------------------------------------------------------------ helper umum

    public static function bulanOptions(): array
    {
        $n = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

        return array_map(fn ($i) => [(string) ($i + 1), $n[$i]], range(0, 11));
    }

    protected static function periodeFields(): array
    {
        return [
            ['name' => 'dari', 'label' => 'Periode', 'type' => 'date', 'default' => now()->startOfMonth()->toDateString(), 'to' => 'sampai'],
            ['name' => 'sampai', 'label' => 's/d', 'type' => 'date', 'default' => now()->endOfMonth()->toDateString(), 'hidden_label' => true],
        ];
    }

    /** Filter tanggal inklusif; kolom bertipe date atau datetime. */
    protected function periode(Builder $q, string $col, array $f): Builder
    {
        $dari = ($f['dari'] ?? '') !== '' ? Carbon::parse($f['dari'])->toDateString() : null;
        $sampai = ($f['sampai'] ?? '') !== '' ? Carbon::parse($f['sampai'])->toDateString() : null;
        if ($dari && $sampai && $sampai < $dari) {
            [$dari, $sampai] = [$sampai, $dari];
        }
        if ($dari) {
            $q->whereDate($col, '>=', $dari);
        }
        if ($sampai) {
            $q->whereDate($col, '<=', $sampai);
        }

        return $q;
    }

    /** Filter rentang teks (kode / nomor transaksi) dari..sampai, inklusif. */
    protected function rentang(Builder $q, string $col, ?string $dari, ?string $sampai): Builder
    {
        if ($dari !== null && $dari !== '') {
            $q->where($col, '>=', $dari);
        }
        if ($sampai !== null && $sampai !== '') {
            $q->where($col, '<=', $sampai);
        }

        return $q;
    }

    /** Ubah baris DB menjadi array; nilai numerik (kecuali kolom teks/kode) di-cast ke float. */
    /** Akun buku besar yang boleh dilihat user (Akses Akun Buku Besar, Fase 8A); null = semua. */
    protected function allowedAccounts(array $f): ?array
    {
        return isset($f['_akun_boleh']) && is_array($f['_akun_boleh']) ? $f['_akun_boleh'] : null;
    }

    protected function castRow(object|array $r): array
    {
        static $text = ['no_transaksi', 'item_kode', 'pihak_kode', 'gudang', 'kode', 'sales_kode', 'satuan', 'diskon', 'barcode', 'telepon', 'kode_pos', 'npwp', 'no_rek', 'fax', 'no_ref', 'serial_number', 'rak'];
        $a = (array) $r;
        foreach ($a as $k => $v) {
            if ((is_int($v) || is_float($v) || (is_string($v) && is_numeric($v))) && ! in_array($k, $text, true)) {
                $a[$k] = round((float) $v, 4);
            }
        }

        return $a;
    }

    protected function urut(string $arah): string
    {
        return strtolower($arah) === 'desc' ? 'desc' : 'asc';
    }

    protected function num(mixed $v, int $d = 2): float
    {
        return round((float) $v, $d);
    }

    /** Opsi filter urut standar. */
    protected static function arahField(): array
    {
        return ['name' => 'arah', 'label' => 'Arah', 'type' => 'select', 'options' => [['asc', 'Naik (A-Z)'], ['desc', 'Turun (Z-A)']], 'default' => 'asc', 'inline' => true];
    }

    protected static function tipeItemField(): array
    {
        return ['name' => 'tipe', 'label' => 'Tipe', 'type' => 'checks', 'options' => [['barang', 'Barang'], ['jasa', 'Jasa'], ['rakitan', 'Rakitan'], ['non_inventory', 'Non Inventory']], 'default' => ['barang', 'jasa', 'rakitan', 'non_inventory']];
    }
}
