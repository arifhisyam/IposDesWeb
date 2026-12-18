<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\AccountBalances;
use App\Services\Reports\Ledger;
use App\Services\Reports\ReportDefinition;
use App\Services\Reports\ReportResult;
use Illuminate\Support\Carbon;

/**
 * Laporan keuangan: Neraca (Laporan/75), Laba Rugi periode (76), dan Laba Rugi YTD (77).
 * Semua angka berasal dari jurnal. Persamaan: Aktiva = Kewajiban + Modal + Laba Berjalan.
 */
class FinancialStatementReport extends ReportDefinition
{
    public const NERACA = 'neraca';
    public const LABA_RUGI = 'laba-rugi';
    public const YTD = 'laba-rugi-ytd';

    public function __construct(public readonly string $mode) {}

    public function key(): string { return $this->mode; }
    public function permission(): string { return 'laporan.keuangan'; }
    public function variants(): array { return [$this->mode => $this->title()]; }

    public function title(): string
    {
        return match ($this->mode) { self::NERACA => 'Neraca', self::LABA_RUGI => 'Laba Rugi', default => 'Laba Rugi YTD' };
    }

    public function fields(): array
    {
        if ($this->mode === self::LABA_RUGI) {
            return [
                ['name' => 'dari', 'label' => 'Periode', 'type' => 'bulan', 'default' => now()->startOfMonth()->toDateString(), 'to' => 'sampai'],
                ['name' => 'sampai', 'label' => 's/d', 'type' => 'hidden', 'default' => now()->endOfMonth()->toDateString(), 'hidden_label' => true],
            ];
        }

        return [['name' => 'sampai', 'label' => 'Periode', 'type' => 'date', 'default' => now()->toDateString(), 'note' => 'periode_akuntansi']];
    }

    public function build(array $f, string $variant): ReportResult
    {
        return match ($this->mode) {
            self::NERACA => $this->neraca(Ledger::iso($f['sampai'] ?? null, now()->toDateString())),
            self::LABA_RUGI => $this->labaRugi(
                Ledger::iso($f['dari'] ?? null, now()->startOfMonth()->toDateString()),
                Ledger::iso($f['sampai'] ?? null, now()->toDateString()),
            ),
            default => $this->ytd(Ledger::iso($f['sampai'] ?? null, now()->toDateString())),
        };
    }

    // ------------------------------------------------------------------ Neraca

    /** @return array{aktiva:float,kewajiban:float,modal:float,laba:float} untuk uji persamaan neraca */
    public function neracaTotals(string $asOf): array
    {
        $svc = new AccountBalances;
        $tot = $svc->totals(null, $asOf);
        $sum = ['ASET' => 0.0, 'KEWAJIBAN' => 0.0, 'MODAL' => 0.0];
        $laba = 0.0;
        foreach ($svc->accounts() as $kode => $a) {
            $net = ($tot[$kode]['d'] ?? 0) - ($tot[$kode]['k'] ?? 0);
            if (AccountBalances::isNominal($a->kelompok)) {
                $laba -= $net;
            } elseif ($a->kelompok === 'ASET') {
                $sum['ASET'] += $net;
            } else {
                $sum[$a->kelompok] -= $net;
            }
        }

        return ['aktiva' => round($sum['ASET'], 2), 'kewajiban' => round($sum['KEWAJIBAN'], 2), 'modal' => round($sum['MODAL'], 2), 'laba' => round($laba, 2)];
    }

    private function neraca(string $asOf): ReportResult
    {
        $svc = new AccountBalances;
        $tot = $svc->totals(null, $asOf);
        $groups = ['ASET' => 'AKTIVA', 'KEWAJIBAN' => 'KEWAJIBAN', 'MODAL' => 'MODAL'];
        $rows = [];
        $sum = array_fill_keys(array_keys($groups), 0.0);
        foreach ($groups as $kel => $title) {
            foreach ($svc->accounts() as $kode => $a) {
                if ($a->kelompok !== $kel) {
                    continue;
                }
                $net = ($tot[$kode]['d'] ?? 0) - ($tot[$kode]['k'] ?? 0);
                $v = round($kel === 'ASET' ? $net : -$net, 2);
                if (abs($v) < 0.005) {
                    continue;
                }
                $sum[$kel] += $v;
                $rows[] = ['grup' => $title, 'kode' => $kode, 'nama' => $a->nama, 'jumlah' => $v];
            }
            if ($kel === 'MODAL') {
                $laba = $this->neracaTotals($asOf)['laba'];
                $rows[] = ['grup' => $title, 'kode' => '', 'nama' => 'Laba Berjalan', 'jumlah' => $laba];
                $sum[$kel] += $laba;
            }
            $rows[] = ['grup' => $title, 'kode' => '', 'nama' => 'TOTAL '.$title, 'jumlah' => round($sum[$kel], 2)];
        }
        $pasiva = round($sum['KEWAJIBAN'] + $sum['MODAL'], 2);
        $rows[] = ['grup' => 'RINGKASAN', 'kode' => '', 'nama' => 'TOTAL AKTIVA', 'jumlah' => round($sum['ASET'], 2)];
        $rows[] = ['grup' => 'RINGKASAN', 'kode' => '', 'nama' => 'TOTAL KEWAJIBAN + MODAL + LABA BERJALAN', 'jumlah' => $pasiva];
        $rows[] = ['grup' => 'RINGKASAN', 'kode' => '', 'nama' => 'SELISIH', 'jumlah' => round($sum['ASET'] - $pasiva, 2)];

        return ReportResult::table([
            ['key' => 'kode', 'label' => 'Kode Akun', 'type' => 'text'], ['key' => 'nama', 'label' => 'Nama Akun', 'type' => 'text'],
            ['key' => 'jumlah', 'label' => 'Saldo per '.Carbon::parse($asOf)->format('d/m/Y'), 'type' => 'money'],
        ], $rows, 'grup');
    }

    // ------------------------------------------------------------------ Laba Rugi

    /** @return array<string,float> kode => laba (kredit - debit) akun nominal, tanpa jurnal penutup tahun */
    private function nominalNet(string $from, string $to): array
    {
        $svc = new AccountBalances;
        $out = [];
        foreach ($svc->totals($from, $to, true) as $kode => $t) {
            $a = $svc->accounts()[$kode] ?? null;
            if ($a && AccountBalances::isNominal($a->kelompok)) {
                $out[$kode] = round($t['k'] - $t['d'], 2);
            }
        }

        return $out;
    }

    /** Total laba bersih pada rentang (kredit nominal - debit nominal), tanpa jurnal penutup. */
    public function netProfit(string $from, string $to): float
    {
        return round(array_sum($this->nominalNet($from, $to)), 2);
    }

    private const BLOCKS = [
        ['PENDAPATAN', 'PENDAPATAN', 1],
        ['HPP', 'HARGA POKOK PENJUALAN', -1],
        ['*LABA KOTOR', 'LABA KOTOR', 0],
        ['BEBAN', 'BIAYA OPERASIONAL', -1],
        ['PENDAPATAN_LAIN', 'PENDAPATAN LAIN', 1],
        ['BEBAN_LAIN', 'BIAYA LAIN', -1],
        ['*LABA BERSIH', 'LABA (RUGI) BERSIH', 0],
    ];

    /**
     * @param  array<int,array<string,float>>  $periods  daftar kolom: kode => nilai laba (kredit - debit)
     */
    private function statementRows(array $periods): array
    {
        $accounts = (new AccountBalances)->accounts();
        $rows = [];
        $run = array_fill(0, count($periods), 0.0);
        $kotor = $run;
        foreach (self::BLOCKS as [$kel, $title, $sign]) {
            if ($kel[0] === '*') {
                $vals = $kel === '*LABA KOTOR' ? $run : $run;
                $row = ['grup' => $title, 'kode' => '', 'nama' => $title];
                foreach ($vals as $i => $v) {
                    $row["p{$i}"] = round($v, 2);
                }
                $rows[] = $row;
                if ($kel === '*LABA KOTOR') {
                    $kotor = $run;
                }

                continue;
            }
            $tot = array_fill(0, count($periods), 0.0);
            foreach ($accounts as $kode => $a) {
                if ($a->kelompok !== $kel) {
                    continue;
                }
                $vals = array_map(fn ($p) => $p[$kode] ?? 0.0, $periods);
                if (! array_filter($vals, fn ($v) => abs($v) >= 0.005)) {
                    continue;
                }
                $row = ['grup' => $title, 'kode' => $kode, 'nama' => $a->nama];
                foreach ($vals as $i => $v) {
                    $shown = $sign === 1 ? $v : -$v;       // tampil positif pada sisi normalnya
                    $row["p{$i}"] = round($shown, 2);
                    $tot[$i] += $shown;
                }
                $rows[] = $row;
            }
            $trow = ['grup' => $title, 'kode' => '', 'nama' => 'TOTAL '.$title];
            foreach ($tot as $i => $v) {
                $trow["p{$i}"] = round($v, 2);
                $run[$i] += $sign * $v;
            }
            $rows[] = $trow;
        }

        return $rows;
    }

    private function labaRugi(string $dari, string $sampai): ReportResult
    {
        $rows = $this->statementRows([$this->nominalNet($dari, $sampai)]);

        return ReportResult::table([
            ['key' => 'kode', 'label' => 'Kode Akun', 'type' => 'text'], ['key' => 'nama', 'label' => 'Nama Akun', 'type' => 'text'],
            ['key' => 'p0', 'label' => Carbon::parse($dari)->format('d/m/Y').' s/d '.Carbon::parse($sampai)->format('d/m/Y'), 'type' => 'money'],
        ], $rows, 'grup');
    }

    private function ytd(string $asOf): ReportResult
    {
        $d = Carbon::parse($asOf);
        $rows = $this->statementRows([
            $this->nominalNet($d->copy()->startOfMonth()->toDateString(), $asOf),
            $this->nominalNet($d->copy()->startOfYear()->toDateString(), $asOf),
        ]);

        return ReportResult::table([
            ['key' => 'kode', 'label' => 'Kode Akun', 'type' => 'text'], ['key' => 'nama', 'label' => 'Nama Akun', 'type' => 'text'],
            ['key' => 'p0', 'label' => 'Bulan Ini', 'type' => 'money'], ['key' => 'p1', 'label' => 'YTD s/d '.$d->format('d/m/Y'), 'type' => 'money'],
        ], $rows, 'grup');
    }
}
