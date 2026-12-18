<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\AccountBalances;
use App\Services\Reports\Ledger;
use App\Services\Reports\ReportDefinition;
use App\Services\Reports\ReportResult;
use Illuminate\Support\Carbon;

/** Neraca Saldo (Laporan/72) dan Neraca Lajur / Worksheet (Laporan/73). Total debit selalu sama dengan total kredit. */
class TrialBalanceReport extends ReportDefinition
{
    public function __construct(public readonly bool $worksheet = false) {}

    public function key(): string { return $this->worksheet ? 'neraca-lajur' : 'neraca-saldo'; }
    public function title(): string { return $this->worksheet ? 'Neraca Lajur' : 'Neraca Saldo'; }
    public function permission(): string { return 'laporan.keuangan'; }
    public function variants(): array { return [$this->worksheet ? 'lajur' : 'saldo' => $this->title()]; }
    public function fields(): array
    {
        return $this->worksheet
            ? array_merge(self::periodeFields(), [['name' => 'pembagi', 'label' => 'Angka dibagi', 'type' => 'select', 'default' => '1000', 'options' => [['1', '1'], ['1000', '1000'], ['1000000', '1000000']]]])
            : self::periodeFields();
    }

    /** @return array<int,array> baris per akun detail: kode,nama,kelompok,awal_d/k,mut_d/k,akhir_d/k */
    public function accountRows(array $f): array
    {
        $dari = Ledger::iso($f['dari'] ?? null, now()->startOfMonth()->toDateString());
        $sampai = Ledger::iso($f['sampai'] ?? null, now()->toDateString());
        $svc = new AccountBalances;
        $before = $svc->totals(null, Carbon::parse($dari)->subDay()->toDateString());
        $during = $svc->totals($dari, $sampai);
        $rows = [];
        $boleh = $this->allowedAccounts($f);
        foreach ($svc->accounts() as $kode => $a) {
            if ($boleh !== null && ! in_array($kode, $boleh, true)) {
                continue;
            }
            $b = $before[$kode] ?? ['d' => 0, 'k' => 0];
            $m = $during[$kode] ?? ['d' => 0, 'k' => 0];
            $awal = round($b['d'] - $b['k'], 2);
            $akhir = round($awal + $m['d'] - $m['k'], 2);
            if (abs($awal) < 0.005 && abs($akhir) < 0.005 && $m['d'] == 0 && $m['k'] == 0) {
                continue;
            }
            $rows[] = ['kode' => $kode, 'nama' => $a->nama, 'kelompok' => $a->kelompok,
                'awal_d' => max(0, $awal), 'awal_k' => max(0, -$awal), 'mut_d' => $m['d'], 'mut_k' => $m['k'],
                'akhir_d' => max(0, $akhir), 'akhir_k' => max(0, -$akhir)];
        }

        return $rows;
    }

    public function build(array $f, string $variant): ReportResult
    {
        $rows = $this->accountRows($f);
        if (! $this->worksheet) {
            return ReportResult::table([
                ['key' => 'kode', 'label' => 'Kode Akun', 'type' => 'text'], ['key' => 'nama', 'label' => 'Nama Akun', 'type' => 'text'],
                ['key' => 'awal_d', 'label' => 'Saldo Awal Debit', 'type' => 'money', 'sum' => true], ['key' => 'awal_k', 'label' => 'Saldo Awal Kredit', 'type' => 'money', 'sum' => true],
                ['key' => 'mut_d', 'label' => 'Mutasi Debit', 'type' => 'money', 'sum' => true], ['key' => 'mut_k', 'label' => 'Mutasi Kredit', 'type' => 'money', 'sum' => true],
                ['key' => 'akhir_d', 'label' => 'Saldo Akhir Debit', 'type' => 'money', 'sum' => true], ['key' => 'akhir_k', 'label' => 'Saldo Akhir Kredit', 'type' => 'money', 'sum' => true],
            ], $rows);
        }

        $out = [];
        $labaD = $labaK = 0.0;
        foreach ($rows as $r) {
            $nominal = AccountBalances::isNominal($r['kelompok']);
            $o = ['kode' => $r['kode'], 'nama' => $r['nama'], 'ns_d' => $r['akhir_d'], 'ns_k' => $r['akhir_k'],
                'lr_d' => $nominal ? $r['akhir_d'] : 0.0, 'lr_k' => $nominal ? $r['akhir_k'] : 0.0,
                'nr_d' => $nominal ? 0.0 : $r['akhir_d'], 'nr_k' => $nominal ? 0.0 : $r['akhir_k']];
            $labaD += $o['lr_d'];
            $labaK += $o['lr_k'];
            $out[] = $o;
        }
        $laba = round($labaK - $labaD, 2);   // > 0 laba: selisih LR ada di sisi debit, dipindah ke kredit neraca
        $out[] = ['kode' => '', 'nama' => 'Laba (Rugi) Berjalan', 'ns_d' => 0.0, 'ns_k' => 0.0,
            'lr_d' => max(0, $laba), 'lr_k' => max(0, -$laba), 'nr_d' => max(0, -$laba), 'nr_k' => max(0, $laba)];

        $bagi = in_array((string) ($f['pembagi'] ?? '1000'), ['1', '1000', '1000000'], true) ? (float) $f['pembagi'] : 1000.0;
        if (isset($f['pembagi']) && $bagi !== 1.0 || ! isset($f['pembagi'])) {
            foreach ($out as &$o) {
                foreach (['ns_d', 'ns_k', 'lr_d', 'lr_k', 'nr_d', 'nr_k'] as $k) {
                    $o[$k] = round($o[$k] / $bagi, 2);
                }
            }
            unset($o);
        }

        return ReportResult::table([
            ['key' => 'kode', 'label' => 'Kode Akun', 'type' => 'text'], ['key' => 'nama', 'label' => 'Nama Akun', 'type' => 'text'],
            ['key' => 'ns_d', 'label' => 'Neraca Saldo Debit', 'type' => 'money', 'sum' => true], ['key' => 'ns_k', 'label' => 'Neraca Saldo Kredit', 'type' => 'money', 'sum' => true],
            ['key' => 'lr_d', 'label' => 'Laba Rugi Debit', 'type' => 'money', 'sum' => true], ['key' => 'lr_k', 'label' => 'Laba Rugi Kredit', 'type' => 'money', 'sum' => true],
            ['key' => 'nr_d', 'label' => 'Neraca Debit', 'type' => 'money', 'sum' => true], ['key' => 'nr_k', 'label' => 'Neraca Kredit', 'type' => 'money', 'sum' => true],
        ], $out);
    }
}
