<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\ReportResult;

/** Hutang / Piutang Beredar (Laporan/27-28, 34-35): sisa per faktur pada tanggal acuan, dikelompokkan per supplier/pelanggan. */
class OutstandingReport extends LedgerReport
{
    protected function slug(): string { return 'beredar'; }
    public function title(): string { return $this->judul('Laporan').' Beredar'; }

    public function variants(): array
    {
        return ['beredar' => $this->judul('Laporan').' Beredar', 'jatuh_tempo' => $this->judul('Laporan').' Beredar Sudah Jatuh Tempo'];
    }

    public function fields(): array
    {
        return array_merge([$this->sampaiField()], $this->pihakFields());
    }

    public function build(array $f, string $variant): ReportResult
    {
        $asOf = $this->asOf($f);
        $rows = [];
        foreach ($this->ledger->outstanding($asOf, $f['pihak_dari'] ?? null, $f['pihak_sampai'] ?? null) as $r) {
            if ($variant === 'jatuh_tempo' && $r['hari_lewat'] <= 0) {
                continue;
            }
            $rows[] = $r + ['hari' => max(0, $r['hari_lewat'])];
        }

        return ReportResult::table(array_merge([
            ['key' => 'no_transaksi', 'label' => 'No Transaksi', 'type' => 'text'],
            ['key' => 'tanggal', 'label' => 'Tanggal', 'type' => 'date'],
            ['key' => 'jatuh_tempo', 'label' => 'Jatuh Tempo', 'type' => 'date'],
            ['key' => 'hari', 'label' => 'Lewat (Hari)', 'type' => 'int'],
            ['key' => 'total', 'label' => 'Nilai Faktur', 'type' => 'money', 'sum' => true],
            ['key' => 'retur', 'label' => 'Retur', 'type' => 'money', 'sum' => true],
            ['key' => 'bayar', 'label' => 'Pembayaran', 'type' => 'money', 'sum' => true],
            ['key' => 'sisa', 'label' => 'Sisa', 'type' => 'money', 'sum' => true],
        ]), $rows, 'pihak_nama', fn ($r) => $r['pihak_kode'].' - '.$r['pihak_nama']);
    }
}
