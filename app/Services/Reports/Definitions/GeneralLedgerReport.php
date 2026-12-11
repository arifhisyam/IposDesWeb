<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\AccountBalances;
use App\Services\Reports\Ledger;
use App\Services\Reports\ReportDefinition;
use App\Services\Reports\ReportResult;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Buku Besar (Laporan/71): mutasi per akun dengan saldo berjalan; dapat direkap per hari. */
class GeneralLedgerReport extends ReportDefinition
{
    public function key(): string { return 'buku-besar'; }
    public function title(): string { return 'Buku Besar'; }
    public function permission(): string { return 'laporan.keuangan'; }
    public function variants(): array { return ['buku' => 'Buku Besar']; }

    public function fields(): array
    {
        return array_merge(self::periodeFields(), [
            ['name' => 'akun', 'label' => 'Akun', 'type' => 'select', 'source' => 'accounts', 'blank' => '(Semua)'],
            ['name' => 'harian', 'label' => 'Direkap per Hari', 'type' => 'check', 'default' => false],
        ]);
    }

    public function build(array $f, string $variant): ReportResult
    {
        $dari = Ledger::iso($f['dari'] ?? null, now()->startOfMonth()->toDateString());
        $sampai = Ledger::iso($f['sampai'] ?? null, now()->toDateString());
        $prior = Carbon::parse($dari)->subDay()->toDateString();
        $akun = ($f['akun'] ?? '') !== '' ? (string) $f['akun'] : null;
        $boleh = $this->allowedAccounts($f);
        if ($akun && $boleh !== null && ! in_array($akun, $boleh, true)) {
            abort(403, 'Anda tidak memiliki akses ke akun buku besar ini.');
        }
        $svc = new AccountBalances;
        $accounts = $svc->accounts();

        $awal = $svc->totals(null, $prior);
        $q = DB::table('journal_lines as l')->join('journals as j', 'j.id', '=', 'l.journal_id')
            ->whereDate('j.tanggal', '>=', $dari)->whereDate('j.tanggal', '<=', $sampai);
        $akun && $q->where('l.account_kode', $akun);
        $boleh !== null && $q->whereIn('l.account_kode', $boleh);
        $lines = $q->orderBy('l.account_kode')->orderBy('j.tanggal')->orderBy('j.no_transaksi')->orderBy('l.id')
            ->get(['l.account_kode as kode', 'j.tanggal', 'j.no_transaksi', 'j.jenis', 'l.keterangan', 'j.keterangan as ket_jurnal', 'l.debit', 'l.kredit']);

        $by = [];
        foreach ($lines as $l) {
            $by[$l->kode][] = $l;
        }
        $kodes = $akun ? [$akun] : array_unique(array_merge(array_keys($by), array_keys(array_filter($awal, fn ($t) => abs($t['d'] - $t['k']) >= 0.005))));
        $boleh !== null && $kodes = array_values(array_intersect($kodes, $boleh));
        sort($kodes);

        $rows = [];
        foreach ($kodes as $kode) {
            $a = $accounts[$kode] ?? null;
            if (! $a) {
                continue;
            }
            $sign = $a->saldo_normal === 'K' ? -1 : 1;
            $saldo = round((($awal[$kode]['d'] ?? 0) - ($awal[$kode]['k'] ?? 0)) * $sign, 2);
            $grup = $kode.' - '.$a->nama;
            if (! isset($by[$kode]) && abs($saldo) < 0.005 && ! $akun) {
                continue;
            }
            $rows[] = ['grup' => $grup, 'tanggal' => $dari, 'bukti' => '', 'ket' => 'Saldo Awal', 'debit' => null, 'kredit' => null, 'saldo' => $saldo];

            $entries = $by[$kode] ?? [];
            if (! empty($f['harian'])) {
                $days = [];
                foreach ($entries as $e) {
                    $d = substr((string) $e->tanggal, 0, 10);
                    $days[$d] ??= ['debit' => 0.0, 'kredit' => 0.0];
                    $days[$d]['debit'] += (float) $e->debit;
                    $days[$d]['kredit'] += (float) $e->kredit;
                }
                ksort($days);
                $entries = [];
                foreach ($days as $d => $v) {
                    $entries[] = (object) ['tanggal' => $d, 'no_transaksi' => '', 'ket_jurnal' => 'Rekap harian', 'keterangan' => null, 'debit' => $v['debit'], 'kredit' => $v['kredit']];
                }
            }
            foreach ($entries as $e) {
                $saldo = round($saldo + ((float) $e->debit - (float) $e->kredit) * $sign, 2);
                $rows[] = ['grup' => $grup, 'tanggal' => substr((string) $e->tanggal, 0, 10), 'bukti' => $e->no_transaksi, 'ket' => $e->keterangan ?: $e->ket_jurnal,
                    'debit' => round((float) $e->debit, 2), 'kredit' => round((float) $e->kredit, 2), 'saldo' => $saldo];
            }
        }

        return ReportResult::table([
            ['key' => 'tanggal', 'label' => 'Tanggal', 'type' => 'date'], ['key' => 'bukti', 'label' => 'No Bukti', 'type' => 'text'], ['key' => 'ket', 'label' => 'Keterangan', 'type' => 'text'],
            ['key' => 'debit', 'label' => 'Debit', 'type' => 'money', 'sum' => true], ['key' => 'kredit', 'label' => 'Kredit', 'type' => 'money', 'sum' => true],
            ['key' => 'saldo', 'label' => 'Saldo', 'type' => 'money'],
        ], $rows, 'grup');
    }
}
