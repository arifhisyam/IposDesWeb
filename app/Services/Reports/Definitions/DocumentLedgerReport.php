<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\Ledger;
use App\Services\Reports\ReportResult;

/** Buku Hutang / Piutang per Transaksi (Laporan/32, 49): status tiap faktur kredit, dengan filter lunas. */
class DocumentLedgerReport extends LedgerReport
{
    protected function slug(): string { return 'buku-transaksi'; }
    public function title(): string { return 'Buku '.($this->h() ? 'Hutang' : 'Piutang').' per Transaksi'; }
    public function variants(): array { return ['transaksi' => 'Laporan Buku '.($this->h() ? 'Hutang' : 'Piutang').' per Transaksi']; }

    public function fields(): array
    {
        return array_merge([
            ['name' => 'no_dari', 'label' => 'No Transaksi', 'type' => 'text'],
            ['name' => 'no_sampai', 'label' => 's/d', 'type' => 'text', 'hidden_label' => true],
        ], $this->pihakFields(), $this->periodeDari(), [
            ['name' => 'status', 'label' => 'Status Lunas', 'type' => 'select', 'default' => 'belum',
                'options' => [['semua', 'Semua'], ['belum', 'Belum Lunas'], ['lunas', 'Lunas']]],
        ]);
    }

    public function build(array $f, string $variant): ReportResult
    {
        $dari = Ledger::iso($f['dari'] ?? null);
        $sampai = Ledger::iso($f['sampai'] ?? null, now()->toDateString());
        $q = $this->ledger->positions($sampai, $f['pihak_dari'] ?? null, $f['pihak_sampai'] ?? null);
        $this->rentang($q, 'd.no_transaksi', $f['no_dari'] ?? null, $f['no_sampai'] ?? null);
        if ($dari) {
            $q->whereDate('d.tanggal', '>=', $dari);
        }
        // hanya faktur kredit / bernilai (bukan transaksi tunai yang langsung lunas pada hari yang sama bukan dikecualikan: statusnya Lunas)
        $rows = [];
        foreach ($q->orderBy('p.nama')->orderBy('d.tanggal')->orderBy('d.no_transaksi')->get() as $r) {
            $nilai = round((float) $r->total - (float) $r->dp, 2);
            $sisa = round($nilai - (float) $r->retur - (float) $r->bayar, 2);
            $lunas = $sisa <= 0.005;
            $st = $f['status'] ?? 'semua';
            if (($st === 'belum' && $lunas) || ($st === 'lunas' && ! $lunas)) {
                continue;
            }
            $rows[] = ['pihak_nama' => $r->pihak_nama, 'pihak_kode' => $r->pihak_kode, 'no_transaksi' => $r->no_transaksi,
                'tanggal' => substr((string) $r->tanggal, 0, 10), 'jatuh_tempo' => substr((string) ($r->jatuh_tempo ?: $r->tanggal), 0, 10),
                'total' => $nilai, 'retur' => round((float) $r->retur, 2), 'bayar' => round((float) $r->bayar, 2),
                'sisa' => max(0.0, $sisa), 'status' => $lunas ? 'Lunas' : ($this->h() ? 'Hutang' : 'Piutang')];
        }

        return ReportResult::table([
            ['key' => 'no_transaksi', 'label' => 'No Transaksi', 'type' => 'text'], ['key' => 'tanggal', 'label' => 'Tanggal', 'type' => 'date'],
            ['key' => 'jatuh_tempo', 'label' => 'Jatuh Tempo', 'type' => 'date'],
            ['key' => 'total', 'label' => 'Nilai', 'type' => 'money', 'sum' => true], ['key' => 'retur', 'label' => 'Retur', 'type' => 'money', 'sum' => true],
            ['key' => 'bayar', 'label' => 'Pembayaran', 'type' => 'money', 'sum' => true], ['key' => 'sisa', 'label' => 'Sisa', 'type' => 'money', 'sum' => true],
            ['key' => 'status', 'label' => 'Status', 'type' => 'text'],
        ], $rows, 'pihak_nama', fn ($r) => $r['pihak_kode'].' - '.$r['pihak_nama']);
    }
}
