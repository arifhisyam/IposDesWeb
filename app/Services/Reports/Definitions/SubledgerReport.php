<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\Ledger;
use App\Services\Reports\ReportResult;
use Illuminate\Support\Carbon;

/** Buku Bantu Hutang / Piutang (Laporan/30, 39): kartu per supplier/pelanggan dengan saldo berjalan. */
class SubledgerReport extends LedgerReport
{
    protected function slug(): string { return 'buku-bantu'; }
    public function title(): string { return 'Buku Bantu '.($this->h() ? 'Hutang' : 'Piutang'); }
    public function variants(): array { return ['buku' => 'Laporan Buku Bantu '.($this->h() ? 'Hutang' : 'Piutang')]; }

    public function fields(): array
    {
        return array_merge($this->periodeDari(), $this->pihakFields());
    }

    public function build(array $f, string $variant): ReportResult
    {
        $dari = Ledger::iso($f['dari'] ?? null, now()->startOfMonth()->toDateString());
        $sampai = Ledger::iso($f['sampai'] ?? null, now()->toDateString());
        $pf = $f['pihak_dari'] ?? null;
        $pt = $f['pihak_sampai'] ?? null;
        $prior = Carbon::parse($dari)->subDay()->toDateString();

        $awal = [];
        foreach ($this->ledger->partyTotals(null, $prior, $pf, $pt) as $pid => $t) {
            $awal[$pid] = $t + ['saldo' => round($t['tambah'] - $t['retur'] - $t['bayar'], 2)];
        }
        $entries = [];
        foreach ($this->ledger->entries($dari, $sampai, $pf, $pt) as $e) {
            $entries[$e['pid']][] = $e;
        }
        $names = [];
        foreach ($this->ledger->partyTotals(null, $sampai, $pf, $pt) as $pid => $t) {
            $names[$pid] = $t;
        }

        uasort($names, fn ($a, $b) => strcasecmp($a['nama'], $b['nama']));
        $rows = [];
        foreach ($names as $pid => $p) {
            $saldo = $awal[$pid]['saldo'] ?? 0.0;
            if (! isset($entries[$pid]) && abs($saldo) < 0.005) {
                continue;
            }
            $title = $p['kode'].' - '.$p['nama'];
            $rows[] = ['grup' => $title, 'tanggal' => $dari, 'bukti' => '', 'ket' => 'Saldo Awal', 'naik' => null, 'turun' => null, 'saldo' => $saldo];
            foreach ($entries[$pid] ?? [] as $e) {
                $saldo = round($saldo + ($e['naik'] ?? 0) - ($e['turun'] ?? 0), 2);
                $rows[] = ['grup' => $title, 'tanggal' => $e['tanggal'], 'bukti' => $e['bukti'], 'ket' => $e['ket'],
                    'naik' => $e['naik'] ?? 0.0, 'turun' => $e['turun'] ?? 0.0, 'saldo' => $saldo];
            }
        }

        return ReportResult::table([
            ['key' => 'tanggal', 'label' => 'Tanggal', 'type' => 'date'], ['key' => 'bukti', 'label' => 'No Bukti', 'type' => 'text'],
            ['key' => 'ket', 'label' => 'Keterangan', 'type' => 'text'],
            ['key' => 'naik', 'label' => $this->h() ? 'Hutang Baru' : 'Piutang Baru', 'type' => 'money', 'sum' => true],
            ['key' => 'turun', 'label' => 'Retur / Bayar', 'type' => 'money', 'sum' => true],
            ['key' => 'saldo', 'label' => 'Saldo', 'type' => 'money'],
        ], $rows, 'grup');
    }
}
