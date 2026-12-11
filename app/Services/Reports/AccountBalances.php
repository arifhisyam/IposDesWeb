<?php

namespace App\Services\Reports;

use App\Services\JournalPostingService;
use App\Services\YearEndClosingService;
use Illuminate\Support\Facades\DB;

/** Saldo akun dari jurnal (sumber kebenaran tunggal untuk laporan akuntansi 7C). */
class AccountBalances
{
    /** @return array<string,object> kode => akun (kode,nama,kelompok,saldo_normal,is_header,parent_kode) */
    public function accounts(): array
    {
        return DB::table('accounts')->orderBy('kode')->get()->keyBy('kode')->all();
    }

    /**
     * Total debit/kredit per akun pada rentang tanggal jurnal (inklusif; $from null = sejak awal).
     *
     * @return array<string,array{d:float,k:float}>
     */
    public function totals(?string $from, ?string $to, bool $withoutClosing = false): array
    {
        $q = DB::table('journal_lines as l')->join('journals as j', 'j.id', '=', 'l.journal_id');
        $from && $q->whereDate('j.tanggal', '>=', $from);
        $to && $q->whereDate('j.tanggal', '<=', $to);
        $withoutClosing && $q->where('j.source_type', '!=', JournalPostingService::SRC_YEAR_END);
        $out = [];
        foreach ($q->groupBy('l.account_kode')->get(['l.account_kode as kode', DB::raw('COALESCE(SUM(l.debit),0) as d'), DB::raw('COALESCE(SUM(l.kredit),0) as k')]) as $r) {
            $out[$r->kode] = ['d' => round((float) $r->d, 2), 'k' => round((float) $r->k, 2)];
        }

        return $out;
    }

    public static function isNominal(string $kelompok): bool
    {
        return in_array($kelompok, YearEndClosingService::NOMINAL, true);
    }
}
