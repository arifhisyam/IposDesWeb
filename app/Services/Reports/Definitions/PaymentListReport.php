<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\ReportResult;
use Illuminate\Support\Facades\DB;

/** Pembayaran Hutang / Piutang (Laporan/33, 50): daftar bukti pembayaran. */
class PaymentListReport extends LedgerReport
{
    protected function slug(): string { return 'pembayaran'; }
    public function title(): string { return 'Pembayaran '.($this->h() ? 'Hutang' : 'Piutang'); }
    public function variants(): array { return ['pembayaran' => 'Laporan Pembayaran '.($this->h() ? 'Hutang' : 'Piutang')]; }

    public function fields(): array
    {
        return array_merge([
            ['name' => 'no_dari', 'label' => 'No Transaksi', 'type' => 'text'],
            ['name' => 'no_sampai', 'label' => 's/d', 'type' => 'text', 'hidden_label' => true],
        ], $this->pihakFields(), self::periodeFields());
    }

    public function build(array $f, string $variant): ReportResult
    {
        $l = $this->ledger;
        $q = DB::table("{$l->payTable} as py")->join("{$l->partyTable} as p", 'p.id', '=', "py.{$l->partyFk}");
        $this->periode($q, 'py.tanggal', $f);
        $this->rentang($q, 'py.no_transaksi', $f['no_dari'] ?? null, $f['no_sampai'] ?? null);
        $this->rentang($q, 'p.kode', $f['pihak_dari'] ?? null, $f['pihak_sampai'] ?? null);
        $rows = $q->orderBy('p.nama')->orderBy('py.tanggal')->orderBy('py.no_transaksi')
            ->get(['p.kode as pihak_kode', 'p.nama as pihak_nama', 'py.no_transaksi', 'py.tanggal', 'py.cara_bayar', 'py.status', 'py.total', 'py.keterangan'])
            ->map(fn ($r) => $this->castRow($r))->all();

        return ReportResult::table([
            ['key' => 'no_transaksi', 'label' => 'No Transaksi', 'type' => 'text'], ['key' => 'tanggal', 'label' => 'Tanggal', 'type' => 'date'],
            ['key' => 'cara_bayar', 'label' => 'Cara Bayar', 'type' => 'text'], ['key' => 'status', 'label' => 'Status', 'type' => 'text'],
            ['key' => 'keterangan', 'label' => 'Keterangan', 'type' => 'text'], ['key' => 'total', 'label' => 'Jumlah', 'type' => 'money', 'sum' => true],
        ], $rows, 'pihak_nama', fn ($r) => $r['pihak_kode'].' - '.$r['pihak_nama']);
    }
}
