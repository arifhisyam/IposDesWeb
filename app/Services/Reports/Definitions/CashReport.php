<?php

namespace App\Services\Reports\Definitions;

use App\Models\CashTransaction;
use App\Services\Reports\ReportDefinition;
use App\Services\Reports\ReportResult;
use Illuminate\Support\Facades\DB;

/** Laporan Kas Masuk / Keluar / Transfer (Laporan/61-63). */
class CashReport extends ReportDefinition
{
    public function __construct(public readonly string $jenis) {}

    private function label(): string
    {
        return match ($this->jenis) { CashTransaction::MASUK => 'Kas Masuk', CashTransaction::KELUAR => 'Kas Keluar', default => 'Kas Transfer' };
    }

    public function key(): string { return 'laporan-'.str_replace(' ', '-', strtolower($this->label())); }
    public function title(): string { return 'Laporan '.$this->label(); }
    public function permission(): string { return 'laporan.keuangan'; }
    public function variants(): array { return ['kas' => 'Laporan '.$this->label()]; }

    public function fields(): array
    {
        return array_merge(self::periodeFields(), [
            ['name' => 'akun', 'label' => $this->jenis === CashTransaction::TRANSFER ? 'Akun Asal' : 'Akun Kas/Bank', 'type' => 'select', 'source' => 'accounts', 'blank' => '(Semua)'],
        ]);
    }

    public function build(array $f, string $variant): ReportResult
    {
        $q = DB::table('cash_transactions as t')->join('accounts as a', 'a.kode', '=', 't.account_kode')->where('t.jenis', $this->jenis);
        $this->periode($q, 't.tanggal', $f);
        if (($f['akun'] ?? '') !== '') {
            $q->where('t.account_kode', $f['akun']);
        }
        if (($boleh = $this->allowedAccounts($f)) !== null) {
            $q->whereIn('t.account_kode', $boleh);
        }

        if ($this->jenis === CashTransaction::TRANSFER) {
            $rows = $q->leftJoin('accounts as b', 'b.kode', '=', 't.account_tujuan')->orderBy('t.tanggal')->orderBy('t.no_transaksi')
                ->get(['t.no_transaksi', 't.tanggal', 't.account_kode as asal', 'a.nama as asal_nama', 't.account_tujuan as tujuan', 'b.nama as tujuan_nama', 't.keterangan', 't.total'])
                ->map(fn ($r) => $this->castRow($r))->all();

            return ReportResult::table([
                ['key' => 'no_transaksi', 'label' => 'No Transaksi', 'type' => 'text'], ['key' => 'tanggal', 'label' => 'Tanggal', 'type' => 'date'],
                ['key' => 'asal_nama', 'label' => 'Akun Asal', 'type' => 'text'], ['key' => 'tujuan_nama', 'label' => 'Akun Tujuan', 'type' => 'text'],
                ['key' => 'keterangan', 'label' => 'Keterangan', 'type' => 'text'], ['key' => 'total', 'label' => 'Jumlah', 'type' => 'money', 'sum' => true],
            ], $rows);
        }

        $rows = $q->join('cash_transaction_lines as l', 'l.cash_transaction_id', '=', 't.id')->join('accounts as c', 'c.kode', '=', 'l.account_kode')
            ->orderBy('t.tanggal')->orderBy('t.no_transaksi')->orderBy('l.id')
            ->get(['t.no_transaksi', 't.tanggal', 't.account_kode as kas', 'a.nama as kas_nama', 't.keterangan as ket_dok', 'l.account_kode as lawan', 'c.nama as lawan_nama', 'l.keterangan', 'l.jumlah'])
            ->map(fn ($r) => $this->castRow($r))->all();

        return ReportResult::table([
            ['key' => 'lawan', 'label' => 'Kode Akun', 'type' => 'text'], ['key' => 'lawan_nama', 'label' => 'Akun Lawan', 'type' => 'text'],
            ['key' => 'keterangan', 'label' => 'Keterangan', 'type' => 'text'], ['key' => 'jumlah', 'label' => 'Jumlah', 'type' => 'money', 'sum' => true],
        ], $rows, 'no_transaksi', fn ($r) => $r['no_transaksi'].' - '.substr((string) $r['tanggal'], 0, 10).' - '.$r['kas_nama'].($r['ket_dok'] ? ' - '.$r['ket_dok'] : ''));
    }
}
