<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\ReportDefinition;
use App\Services\Reports\ReportResult;
use Illuminate\Support\Facades\DB;

/**
 * Pembayaran Kartu Debit & Kredit (Laporan/19) dan Pembayaran E-Money (Laporan/20),
 * bersumber dari pembayaran per metode pada penjualan (sale_payments).
 */
class PaymentMethodReport extends ReportDefinition
{
    public function __construct(private readonly bool $emoney = false) {}

    public function key(): string { return $this->emoney ? 'pembayaran-emoney' : 'pembayaran-kartu'; }
    public function title(): string { return $this->emoney ? 'Pembayaran E-Money' : 'Pembayaran Kartu Debit dan Kredit'; }

    public function variants(): array
    {
        return $this->emoney
            ? ['rekap' => 'Laporan Pembayaran E-Money Rekap', 'detail' => 'Laporan Pembayaran E-Money Detail']
            : ['rekap' => 'Laporan Pembayaran Rekap', 'detail' => 'Laporan Pembayaran Detail'];
    }

    public function fields(): array
    {
        $f = self::periodeFields();
        if ($this->emoney) {
            $f[] = ['name' => 'produk', 'label' => 'Produk', 'type' => 'select', 'source' => 'emoneys', 'blank' => '(Semua)'];
        }

        return $f;
    }

    public function build(array $f, string $variant): ReportResult
    {
        $q = DB::table('sale_payments as sp')->join('sales as d', 'd.id', '=', 'sp.sale_id')->join('customers as p', 'p.id', '=', 'd.customer_id');
        $this->periode($q, 'd.tanggal', $f);
        if ($this->emoney) {
            $q->where('sp.metode', 'EMONEY')->leftJoin('e_moneys as ref', 'ref.id', '=', 'sp.e_money_id');
            if (! empty($f['produk'])) {
                $q->where('sp.e_money_id', (int) $f['produk']);
            }
            $refName = "COALESCE(ref.keterangan, '(Tanpa Produk)')";
        } else {
            $q->whereIn('sp.metode', ['DEBIT', 'KREDIT'])->leftJoin('banks as ref', 'ref.id', '=', 'sp.bank_id');
            $refName = "COALESCE(ref.nama_bank, '(Tanpa Bank)')";
        }

        if ($variant === 'rekap') {
            $groupCols = $this->emoney ? ['ref.id', 'ref.keterangan'] : ['sp.metode', 'ref.id', 'ref.nama_bank'];
            $sel = [DB::raw("{$refName} as produk"), DB::raw('COUNT(*) as jumlah'), DB::raw('SUM(sp.jumlah) as nilai')];
            if (! $this->emoney) {
                array_unshift($sel, 'sp.metode');
            }
            $rows = $q->groupBy($groupCols)->orderBy($this->emoney ? 'ref.keterangan' : 'sp.metode')->get($sel)->map(fn ($r) => $this->castRow($r))->all();
            $cols = array_merge($this->emoney ? [] : [['key' => 'metode', 'label' => 'Metode', 'type' => 'text']], [
                ['key' => 'produk', 'label' => $this->emoney ? 'Produk E-Money' : 'Bank', 'type' => 'text'],
                ['key' => 'jumlah', 'label' => 'Jumlah Transaksi', 'type' => 'int', 'sum' => true],
                ['key' => 'nilai', 'label' => 'Jumlah Pembayaran', 'type' => 'money', 'sum' => true],
            ]);

            return ReportResult::table($cols, $rows);
        }

        $rows = $q->orderBy(DB::raw($refName))->orderBy('d.tanggal')->orderBy('d.no_transaksi')
            ->get([DB::raw("{$refName} as produk"), 'd.no_transaksi', 'd.tanggal', 'p.nama as pelanggan', 'sp.metode', 'sp.no_ref', 'sp.jumlah as nilai'])
            ->map(fn ($r) => $this->castRow($r))->all();

        return ReportResult::table([
            ['key' => 'no_transaksi', 'label' => 'No Transaksi', 'type' => 'text'], ['key' => 'tanggal', 'label' => 'Tanggal', 'type' => 'date'],
            ['key' => 'pelanggan', 'label' => 'Pelanggan', 'type' => 'text'], ['key' => 'metode', 'label' => 'Metode', 'type' => 'text'],
            ['key' => 'no_ref', 'label' => 'No Ref', 'type' => 'text'], ['key' => 'nilai', 'label' => 'Jumlah', 'type' => 'money', 'sum' => true],
        ], $rows, 'produk');
    }
}
