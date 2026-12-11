<?php

namespace App\Services\Reports;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Posisi hutang (pembelian) dan piutang (penjualan) per tanggal, dipakai bersama oleh seluruh laporan 7B.
 *
 * Rumus mengikuti PurchasingService::recalc / SalesService::recalc, tetapi dibatasi tanggal acuan:
 *   sisa(D) = total - uang muka - retur(<= D) - pembayaran berstatus sah (<= D)
 * Mutasi: saldo awal + bertambah - retur - pembayaran = saldo akhir.
 */
class Ledger
{
    public const HUTANG = 'hutang';
    public const PIUTANG = 'piutang';

    public readonly string $docTable;
    public readonly string $partyTable;
    public readonly string $partyFk;
    public readonly string $dpCol;
    public readonly string $retTable;
    public readonly string $retDocFk;
    public readonly string $retAmount;
    public readonly string $payTable;
    public readonly string $payItemTable;
    public readonly string $payItemDocFk;
    public readonly string $payItemPayFk;
    public readonly array $payStatuses;
    public readonly string $partyLabel;
    public readonly string $docLabel;

    public function __construct(public readonly string $kind)
    {
        $h = $kind === self::HUTANG;
        $this->docTable = $h ? 'purchases' : 'sales';
        $this->partyTable = $h ? 'suppliers' : 'customers';
        $this->partyFk = $h ? 'supplier_id' : 'customer_id';
        $this->dpCol = $h ? 'dp_po' : 'dp_so';
        $this->retTable = $h ? 'purchase_returns' : 'sale_returns';
        $this->retDocFk = $h ? 'purchase_id' : 'sale_id';
        $this->retAmount = $h ? 'potong_hutang' : 'total';
        $this->payTable = $h ? 'debt_payments' : 'receivable_payments';
        $this->payItemTable = $h ? 'debt_payment_items' : 'receivable_payment_items';
        $this->payItemDocFk = $h ? 'purchase_id' : 'sale_id';
        $this->payItemPayFk = $h ? 'debt_payment_id' : 'receivable_payment_id';
        $this->payStatuses = $h ? ['Cair'] : ['Lunas', 'Cair'];
        $this->partyLabel = $h ? 'Supplier' : 'Pelanggan';
        $this->docLabel = $h ? 'Faktur Pembelian' : 'Faktur Penjualan';
    }

    public static function iso(?string $d, ?string $fallback = null): ?string
    {
        return ($d !== null && $d !== '') ? Carbon::parse($d)->toDateString() : $fallback;
    }

    private function payDate(): string
    {
        return 'DATE(COALESCE(py.tgl_cair, py.tanggal))';
    }

    /**
     * Dokumen sampai tanggal acuan beserta retur dan pembayaran kumulatifnya.
     *
     * @return Builder baris: id, no_transaksi, tanggal, jatuh_tempo, pihak_id/kode/nama, total, dp, retur, bayar
     */
    public function positions(string $asOf, ?string $partyFrom = null, ?string $partyTo = null): Builder
    {
        $q = DB::table("{$this->docTable} as d")
            ->join("{$this->partyTable} as p", 'p.id', '=', "d.{$this->partyFk}")
            ->whereDate('d.tanggal', '<=', $asOf);
        if ($partyFrom) {
            $q->where('p.kode', '>=', $partyFrom);
        }
        if ($partyTo) {
            $q->where('p.kode', '<=', $partyTo);
        }

        return $q->select(['d.id', 'd.no_transaksi', 'd.tanggal', 'd.jatuh_tempo', 'p.id as pihak_id', 'p.kode as pihak_kode', 'p.nama as pihak_nama',
            'd.total', "d.{$this->dpCol} as dp"])
            ->selectSub(fn ($s) => $s->from("{$this->retTable} as r")->whereColumn("r.{$this->retDocFk}", 'd.id')
                ->whereDate('r.tanggal', '<=', $asOf)->selectRaw("COALESCE(SUM(r.{$this->retAmount}), 0)"), 'retur')
            ->selectSub(fn ($s) => $s->from("{$this->payItemTable} as i")->join("{$this->payTable} as py", 'py.id', '=', "i.{$this->payItemPayFk}")
                ->whereColumn("i.{$this->payItemDocFk}", 'd.id')->whereIn('py.status', $this->payStatuses)
                ->whereRaw($this->payDate().' <= ?', [$asOf])->selectRaw('COALESCE(SUM(i.jumlah), 0)'), 'bayar');
    }

    /** Dokumen yang masih memiliki sisa pada tanggal acuan (sisa > 0), dengan kolom sisa dan jatuh tempo efektif. */
    public function outstanding(string $asOf, ?string $partyFrom = null, ?string $partyTo = null): array
    {
        $rows = [];
        foreach ($this->positions($asOf, $partyFrom, $partyTo)->orderBy('p.nama')->orderBy('d.tanggal')->orderBy('d.no_transaksi')->get() as $r) {
            $sisa = round((float) $r->total - (float) $r->dp - (float) $r->retur - (float) $r->bayar, 2);
            if ($sisa <= 0.005) {
                continue;
            }
            $rows[] = [
                'id' => $r->id, 'no_transaksi' => $r->no_transaksi, 'tanggal' => substr((string) $r->tanggal, 0, 10),
                'jatuh_tempo' => substr((string) ($r->jatuh_tempo ?: $r->tanggal), 0, 10),
                'pihak_id' => $r->pihak_id, 'pihak_kode' => $r->pihak_kode, 'pihak_nama' => $r->pihak_nama,
                'total' => round((float) $r->total - (float) $r->dp, 2), 'retur' => round((float) $r->retur, 2),
                'bayar' => round((float) $r->bayar, 2), 'sisa' => $sisa,
                'hari_lewat' => (int) Carbon::parse($r->jatuh_tempo ?: $r->tanggal)->startOfDay()->diffInDays(Carbon::parse($asOf)->startOfDay(), false),
            ];
        }

        return $rows;
    }

    /**
     * Total bertambah / retur / pembayaran per pihak pada rentang tanggal ($from null = sejak awal).
     *
     * @return array<int,array{kode:string,nama:string,tambah:float,retur:float,bayar:float}>
     */
    public function partyTotals(?string $from, string $to, ?string $partyFrom = null, ?string $partyTo = null): array
    {
        $out = [];
        $party = function (Builder $q) use ($partyFrom, $partyTo) {
            if ($partyFrom) {
                $q->where('p.kode', '>=', $partyFrom);
            }
            if ($partyTo) {
                $q->where('p.kode', '<=', $partyTo);
            }

            return $q;
        };
        $range = function (Builder $q, string $expr, bool $raw = false) use ($from, $to) {
            if ($raw) {
                $from && $q->whereRaw("{$expr} >= ?", [$from]);
                $q->whereRaw("{$expr} <= ?", [$to]);
            } else {
                $from && $q->whereDate($expr, '>=', $from);
                $q->whereDate($expr, '<=', $to);
            }

            return $q;
        };
        $add = function ($rows, string $key) use (&$out) {
            foreach ($rows as $r) {
                $out[$r->pid] ??= ['kode' => $r->kode, 'nama' => $r->nama, 'tambah' => 0.0, 'retur' => 0.0, 'bayar' => 0.0];
                $out[$r->pid][$key] = round((float) $r->v, 2);
            }
        };

        $q = DB::table("{$this->docTable} as d")->join("{$this->partyTable} as p", 'p.id', '=', "d.{$this->partyFk}");
        $add($range($party($q), 'd.tanggal')->groupBy('p.id', 'p.kode', 'p.nama')
            ->get(['p.id as pid', 'p.kode', 'p.nama', DB::raw("SUM(d.total - d.{$this->dpCol}) as v")]), 'tambah');

        $q = DB::table("{$this->retTable} as r")->join("{$this->docTable} as d", 'd.id', '=', "r.{$this->retDocFk}")
            ->join("{$this->partyTable} as p", 'p.id', '=', "d.{$this->partyFk}");
        $add($range($party($q), 'r.tanggal')->groupBy('p.id', 'p.kode', 'p.nama')
            ->get(['p.id as pid', 'p.kode', 'p.nama', DB::raw("SUM(r.{$this->retAmount}) as v")]), 'retur');

        $q = DB::table("{$this->payItemTable} as i")->join("{$this->payTable} as py", 'py.id', '=', "i.{$this->payItemPayFk}")
            ->join("{$this->docTable} as d", 'd.id', '=', "i.{$this->payItemDocFk}")->join("{$this->partyTable} as p", 'p.id', '=', "d.{$this->partyFk}")
            ->whereIn('py.status', $this->payStatuses);
        $add($range($party($q), $this->payDate(), true)->groupBy('p.id', 'p.kode', 'p.nama')
            ->get(['p.id as pid', 'p.kode', 'p.nama', DB::raw('SUM(i.jumlah) as v')]), 'bayar');

        return $out;
    }

    /** Transaksi pembentuk saldo (faktur, retur, pembayaran) dalam rentang, untuk buku bantu. */
    public function entries(string $from, string $to, ?string $partyFrom = null, ?string $partyTo = null): array
    {
        $rows = [];
        $party = function (Builder $q) use ($partyFrom, $partyTo) {
            $partyFrom && $q->where('p.kode', '>=', $partyFrom);
            $partyTo && $q->where('p.kode', '<=', $partyTo);

            return $q;
        };

        $q = DB::table("{$this->docTable} as d")->join("{$this->partyTable} as p", 'p.id', '=', "d.{$this->partyFk}")
            ->whereDate('d.tanggal', '>=', $from)->whereDate('d.tanggal', '<=', $to)->whereRaw("d.total - d.{$this->dpCol} <> 0");
        foreach ($party($q)->get(['p.id as pid', 'd.tanggal', 'd.no_transaksi', 'd.keterangan', DB::raw("d.total - d.{$this->dpCol} as jumlah")]) as $r) {
            $rows[] = ['pid' => $r->pid, 'tanggal' => substr((string) $r->tanggal, 0, 10), 'urut' => 1, 'bukti' => $r->no_transaksi,
                'ket' => $this->docLabel.($r->keterangan ? " - {$r->keterangan}" : ''), 'naik' => round((float) $r->jumlah, 2)];
        }

        $q = DB::table("{$this->retTable} as r")->join("{$this->docTable} as d", 'd.id', '=', "r.{$this->retDocFk}")
            ->join("{$this->partyTable} as p", 'p.id', '=', "d.{$this->partyFk}")
            ->whereDate('r.tanggal', '>=', $from)->whereDate('r.tanggal', '<=', $to)->where("r.{$this->retAmount}", '>', 0);
        foreach ($party($q)->get(['p.id as pid', 'r.tanggal', 'r.no_transaksi', 'd.no_transaksi as faktur', DB::raw("r.{$this->retAmount} as jumlah")]) as $r) {
            $rows[] = ['pid' => $r->pid, 'tanggal' => substr((string) $r->tanggal, 0, 10), 'urut' => 2, 'bukti' => $r->no_transaksi,
                'ket' => "Retur atas {$r->faktur}", 'turun' => round((float) $r->jumlah, 2)];
        }

        $q = DB::table("{$this->payItemTable} as i")->join("{$this->payTable} as py", 'py.id', '=', "i.{$this->payItemPayFk}")
            ->join("{$this->docTable} as d", 'd.id', '=', "i.{$this->payItemDocFk}")->join("{$this->partyTable} as p", 'p.id', '=', "d.{$this->partyFk}")
            ->whereIn('py.status', $this->payStatuses)->whereRaw($this->payDate().' >= ?', [$from])->whereRaw($this->payDate().' <= ?', [$to]);
        foreach ($party($q)->get(['p.id as pid', DB::raw($this->payDate().' as tgl'), 'py.no_transaksi', 'py.cara_bayar', 'd.no_transaksi as faktur', 'i.jumlah']) as $r) {
            $rows[] = ['pid' => $r->pid, 'tanggal' => (string) $r->tgl, 'urut' => 3, 'bukti' => $r->no_transaksi,
                'ket' => "Pembayaran {$r->cara_bayar} atas {$r->faktur}", 'turun' => round((float) $r->jumlah, 2)];
        }

        usort($rows, fn ($a, $b) => [$a['tanggal'], $a['urut'], $a['bukti']] <=> [$b['tanggal'], $b['urut'], $b['bukti']]);

        return $rows;
    }
}
