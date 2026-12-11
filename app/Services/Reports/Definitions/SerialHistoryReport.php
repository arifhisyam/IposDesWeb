<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\ReportDefinition;
use App\Services\Reports\ReportResult;
use Illuminate\Support\Facades\DB;

/** History Serial (Laporan/57): seluruh kejadian per nomor serial (beli, jual, retur, dokumen persediaan). */
class SerialHistoryReport extends ReportDefinition
{
    public function key(): string { return 'history-serial'; }
    public function title(): string { return 'History Serial'; }
    public function permission(): string { return 'laporan.hutang_piutang'; }
    public function variants(): array { return ['history' => 'Laporan History Serial']; }

    public function fields(): array
    {
        return array_merge([
            ['name' => 'serial_dari', 'label' => 'No Serial', 'type' => 'text'],
            ['name' => 'serial_sampai', 'label' => 's/d', 'type' => 'text', 'hidden_label' => true],
            ['name' => 'item_dari', 'label' => 'Dari Item', 'type' => 'text'],
            ['name' => 'item_sampai', 'label' => 's/d', 'type' => 'text', 'hidden_label' => true],
        ], self::periodeFields());
    }

    /** @return array<int,array> kejadian mentah dari sumber yang menyimpan serial */
    private function events(array $f): array
    {
        $ev = [];
        $push = function ($rows, string $jenis, string $arah) use (&$ev) {
            foreach ($rows as $r) {
                foreach ((array) json_decode((string) $r->serials, true) as $sn) {
                    if ($sn === null || $sn === '') {
                        continue;
                    }
                    $ev[] = ['serial_number' => (string) $sn, 'item_kode' => $r->item_kode, 'item_nama' => $r->item_nama, 'tgl' => substr((string) $r->tanggal, 0, 10),
                        'no_transaksi' => $r->no_transaksi, 'jenis' => $jenis, 'arah' => $arah, 'relasi' => $r->relasi ?? '', 'gudang' => $r->gudang ?? ''];
                }
            }
        };
        $cols = ['i.kode as item_kode', 'i.nama as item_nama', 'd.tanggal', 'd.no_transaksi', 'x.serials'];
        $scoped = fn ($q) => $this->rentang($this->periode($q->whereNotNull('x.serials'), 'd.tanggal', $f), 'i.kode', $f['item_dari'] ?? null, $f['item_sampai'] ?? null);

        $push($scoped(DB::table('purchase_items as x')->join('purchases as d', 'd.id', '=', 'x.purchase_id')->join('items as i', 'i.id', '=', 'x.item_id')
            ->join('suppliers as p', 'p.id', '=', 'd.supplier_id'))->get(array_merge($cols, ['p.nama as relasi'])), 'Pembelian', 'Masuk');
        $push($scoped(DB::table('purchase_return_items as x')->join('purchase_returns as d', 'd.id', '=', 'x.purchase_return_id')->join('items as i', 'i.id', '=', 'x.item_id')
            ->leftJoin('suppliers as p', 'p.id', '=', 'd.supplier_id'))->get(array_merge($cols, ['p.nama as relasi'])), 'Retur Pembelian', 'Keluar');
        $push($scoped(DB::table('sale_items as x')->join('sales as d', 'd.id', '=', 'x.sale_id')->join('items as i', 'i.id', '=', 'x.item_id')
            ->join('customers as p', 'p.id', '=', 'd.customer_id'))->get(array_merge($cols, ['p.nama as relasi'])), 'Penjualan', 'Keluar');
        $push($scoped(DB::table('sale_return_items as x')->join('sale_returns as d', 'd.id', '=', 'x.sale_return_id')->join('items as i', 'i.id', '=', 'x.item_id')
            ->leftJoin('customers as p', 'p.id', '=', 'd.customer_id'))->get(array_merge($cols, ['p.nama as relasi'])), 'Retur Penjualan', 'Masuk');

        $docs = DB::table('inventory_line_serials as x')->join('inventory_document_lines as l', 'l.id', '=', 'x.line_id')
            ->join('inventory_documents as d', 'd.id', '=', 'l.document_id')->join('items as i', 'i.id', '=', 'l.item_id')
            ->leftJoin('warehouses as w', 'w.id', '=', 'd.warehouse_id');
        $this->rentang($this->periode($docs, 'd.tanggal', $f), 'i.kode', $f['item_dari'] ?? null, $f['item_sampai'] ?? null);
        foreach ($docs->get(['i.kode as item_kode', 'i.nama as item_nama', 'd.tanggal', 'd.no_transaksi', 'd.tipe', 'x.serial_number', 'w.kode as gudang']) as $r) {
            $ev[] = ['serial_number' => $r->serial_number, 'item_kode' => $r->item_kode, 'item_nama' => $r->item_nama, 'tgl' => substr((string) $r->tanggal, 0, 10),
                'no_transaksi' => $r->no_transaksi, 'jenis' => 'Item '.ucfirst(strtolower($r->tipe)), 'arah' => $r->tipe === 'KELUAR' ? 'Keluar' : ($r->tipe === 'TRANSFER' ? 'Transfer' : 'Masuk'),
                'relasi' => '', 'gudang' => $r->gudang ?? ''];
        }

        return $ev;
    }

    public function build(array $f, string $variant): ReportResult
    {
        $ev = array_values(array_filter($this->events($f), function ($e) use ($f) {
            $a = $f['serial_dari'] ?? '';
            $b = $f['serial_sampai'] ?? '';

            return ($a === '' || $e['serial_number'] >= $a) && ($b === '' || $e['serial_number'] <= $b);
        }));
        usort($ev, fn ($x, $y) => [$x['serial_number'], $x['tgl'], $x['no_transaksi']] <=> [$y['serial_number'], $y['tgl'], $y['no_transaksi']]);

        return ReportResult::table([
            ['key' => 'tgl', 'label' => 'Tanggal', 'type' => 'date'], ['key' => 'no_transaksi', 'label' => 'No Transaksi', 'type' => 'text'],
            ['key' => 'jenis', 'label' => 'Transaksi', 'type' => 'text'], ['key' => 'arah', 'label' => 'Arah', 'type' => 'text'],
            ['key' => 'relasi', 'label' => 'Supplier / Pelanggan', 'type' => 'text'], ['key' => 'gudang', 'label' => 'Gudang', 'type' => 'text'],
        ], $ev, 'serial_number', fn ($r) => $r['serial_number'].' - '.$r['item_kode'].' '.$r['item_nama']);
    }
}
