<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\ReportResult;

/** Umur Hutang / Piutang (Laporan/29, 38): sisa dibagi bucket dari selisih tanggal acuan terhadap jatuh tempo. */
class AgingReport extends LedgerReport
{
    public const BUCKETS = ['belum' => 'Belum Jatuh Tempo', 'b1' => '1 - 30 Hari', 'b2' => '31 - 60 Hari', 'b3' => '61 - 90 Hari', 'b4' => '> 90 Hari'];

    protected function slug(): string { return 'umur'; }
    public function title(): string { return 'Umur '.($this->h() ? 'Hutang' : 'Piutang'); }
    public function variants(): array { return ['umur' => 'Laporan Umur '.($this->h() ? 'Hutang' : 'Piutang').' Berdasar Umur']; }

    public function fields(): array
    {
        return array_merge([$this->sampaiField()], $this->pihakFields());
    }

    public static function bucket(int $hariLewat): string
    {
        return match (true) {
            $hariLewat <= 0 => 'belum', $hariLewat <= 30 => 'b1', $hariLewat <= 60 => 'b2', $hariLewat <= 90 => 'b3', default => 'b4',
        };
    }

    public function build(array $f, string $variant): ReportResult
    {
        $per = [];
        foreach ($this->ledger->outstanding($this->asOf($f), $f['pihak_dari'] ?? null, $f['pihak_sampai'] ?? null) as $r) {
            $k = $r['pihak_id'];
            $per[$k] ??= ['pihak_kode' => $r['pihak_kode'], 'pihak_nama' => $r['pihak_nama']] + array_fill_keys(array_keys(self::BUCKETS), 0.0) + ['total' => 0.0];
            $per[$k][self::bucket($r['hari_lewat'])] += $r['sisa'];
            $per[$k]['total'] += $r['sisa'];
        }
        $rows = array_values($per);
        usort($rows, fn ($a, $b) => strcasecmp($a['pihak_nama'], $b['pihak_nama']));
        $cols = $this->pihakCols();
        foreach (self::BUCKETS as $k => $label) {
            $cols[] = ['key' => $k, 'label' => $label, 'type' => 'money', 'sum' => true];
        }
        $cols[] = ['key' => 'total', 'label' => 'Total', 'type' => 'money', 'sum' => true];

        return ReportResult::table($cols, array_map(fn ($r) => array_map(fn ($v) => is_float($v) ? round($v, 2) : $v, $r), $rows));
    }
}
