<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\Ledger;
use App\Services\Reports\ReportResult;
use Illuminate\Support\Carbon;

/** Mutasi Hutang / Piutang (Laporan/31, 40): saldo awal + bertambah - retur - pembayaran = saldo akhir. */
class MutationReport extends LedgerReport
{
    protected function slug(): string { return 'mutasi'; }
    public function title(): string { return 'Mutasi '.($this->h() ? 'Hutang' : 'Piutang'); }
    public function variants(): array { return ['mutasi' => 'Laporan Mutasi '.($this->h() ? 'Hutang' : 'Piutang')]; }

    public function fields(): array
    {
        return array_merge($this->periodeDari(), $this->pihakFields());
    }

    public function build(array $f, string $variant): ReportResult
    {
        $dari = Ledger::iso($f['dari'] ?? null, now()->startOfMonth()->toDateString());
        $sampai = Ledger::iso($f['sampai'] ?? null, now()->toDateString());
        $prior = Carbon::parse($dari)->subDay()->toDateString();
        $pf = $f['pihak_dari'] ?? null;
        $pt = $f['pihak_sampai'] ?? null;

        $before = $this->ledger->partyTotals(null, $prior, $pf, $pt);
        $during = $this->ledger->partyTotals($dari, $sampai, $pf, $pt);
        $rows = [];
        foreach ($before + $during as $pid => $_) {
            $b = $before[$pid] ?? ['tambah' => 0, 'retur' => 0, 'bayar' => 0];
            $d = $during[$pid] ?? ['tambah' => 0, 'retur' => 0, 'bayar' => 0];
            $info = $during[$pid] ?? $before[$pid];
            $awal = round($b['tambah'] - $b['retur'] - $b['bayar'], 2);
            $akhir = round($awal + $d['tambah'] - $d['retur'] - $d['bayar'], 2);
            if (abs($awal) < 0.005 && abs($akhir) < 0.005 && $d['tambah'] == 0 && $d['retur'] == 0 && $d['bayar'] == 0) {
                continue;
            }
            $rows[] = ['pihak_kode' => $info['kode'], 'pihak_nama' => $info['nama'], 'saldo_awal' => $awal, 'tambah' => round($d['tambah'], 2),
                'retur' => round($d['retur'], 2), 'bayar' => round($d['bayar'], 2), 'saldo_akhir' => $akhir];
        }
        usort($rows, fn ($a, $b) => strcasecmp($a['pihak_nama'], $b['pihak_nama']));

        return ReportResult::table(array_merge($this->pihakCols(), [
            ['key' => 'saldo_awal', 'label' => 'Saldo Awal', 'type' => 'money', 'sum' => true],
            ['key' => 'tambah', 'label' => $this->h() ? 'Pembelian Kredit' : 'Penjualan Kredit', 'type' => 'money', 'sum' => true],
            ['key' => 'retur', 'label' => 'Retur', 'type' => 'money', 'sum' => true],
            ['key' => 'bayar', 'label' => 'Pembayaran', 'type' => 'money', 'sum' => true],
            ['key' => 'saldo_akhir', 'label' => 'Saldo Akhir', 'type' => 'money', 'sum' => true],
        ]), $rows);
    }
}
