<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\ReportDefinition;
use App\Services\Reports\ReportResult;
use Illuminate\Support\Facades\DB;

/** Item Masuk / Keluar / Opname / Transfer (Laporan/52-55): dokumen persediaan beserta barisnya. */
class StockDocumentReport extends ReportDefinition
{
    public const MASUK = 'MASUK';
    public const KELUAR = 'KELUAR';
    public const OPNAME = 'OPNAME';
    public const TRANSFER = 'TRANSFER';

    public function __construct(public readonly string $tipe) {}

    public function key(): string
    {
        return match ($this->tipe) { self::MASUK => 'item-masuk', self::KELUAR => 'item-keluar', self::OPNAME => 'item-opname', default => 'item-transfer' };
    }

    public function title(): string
    {
        return match ($this->tipe) { self::MASUK => 'Item Masuk', self::KELUAR => 'Item Keluar', self::OPNAME => 'Item Opname', default => 'Item Transfer' };
    }

    public function permission(): string { return 'laporan.hutang_piutang'; }

    public function variants(): array
    {
        return match ($this->tipe) {
            self::OPNAME => ['opname' => 'Laporan Item Opname', 'harga_pokok' => 'Laporan Item Opname Harga Pokok', 'harian' => 'Laporan Item Opname Harian'],
            self::MASUK => ['dokumen' => 'Laporan Item Masuk'],
            self::KELUAR => ['dokumen' => 'Laporan Item Keluar'],
            default => ['dokumen' => 'Laporan Item Transfer'],
        };
    }

    public function fields(): array
    {
        $f = self::periodeFields();
        if ($this->tipe !== self::OPNAME) {
            $f[] = ['name' => 'no_dari', 'label' => 'No Transaksi', 'type' => 'text'];
            $f[] = ['name' => 'no_sampai', 'label' => 's/d', 'type' => 'text', 'hidden_label' => true];
        }
        $f[] = ['name' => 'gudang', 'label' => $this->tipe === self::TRANSFER ? 'Gudang Asal' : 'Gudang', 'type' => 'select', 'source' => 'warehouses', 'blank' => '(Semua)'];
        if ($this->tipe === self::TRANSFER) {
            $f[] = ['name' => 'gudang_tujuan', 'label' => 'Gdng Tujuan', 'type' => 'select', 'source' => 'warehouses', 'blank' => '(Semua)'];
        }
        if ($this->tipe === self::OPNAME) {
            $f[] = ['name' => 'opsi', 'label' => 'Opsi', 'type' => 'select', 'default' => 'semua',
                'options' => [['semua', 'Semua'], ['selisih', 'Hanya yang Berselisih'], ['lebih', 'Selisih Lebih'], ['kurang', 'Selisih Kurang']]];
        }

        return $f;
    }

    public function build(array $f, string $variant): ReportResult
    {
        $q = DB::table('inventory_documents as d')
            ->join('inventory_document_lines as l', 'l.document_id', '=', 'd.id')
            ->join('items as i', 'i.id', '=', 'l.item_id')
            ->leftJoin('units as u', 'u.id', '=', 'l.unit_id')
            ->leftJoin('warehouses as w', 'w.id', '=', 'd.warehouse_id')
            ->leftJoin('warehouses as wt', 'wt.id', '=', 'd.warehouse_to_id')
            ->where('d.tipe', $this->tipe);
        $this->periode($q, 'd.tanggal', $f);
        $this->rentang($q, 'd.no_transaksi', $f['no_dari'] ?? null, $f['no_sampai'] ?? null);
        if (($f['gudang'] ?? '') !== '') {
            $q->where('d.warehouse_id', (int) $f['gudang']);
        }
        if (($f['gudang_tujuan'] ?? '') !== '') {
            $q->where('d.warehouse_to_id', (int) $f['gudang_tujuan']);
        }
        if ($this->tipe === self::OPNAME) {
            match ($f['opsi'] ?? 'semua') {
                'selisih' => $q->where('l.selisih', '<>', 0), 'lebih' => $q->where('l.selisih', '>', 0), 'kurang' => $q->where('l.selisih', '<', 0), default => null,
            };
        }
        $rows = $q->orderBy('d.tanggal')->orderBy('d.no_transaksi')->orderBy('l.id')
            ->get(['d.no_transaksi', 'd.tanggal', 'd.keterangan as ket_dok', 'w.kode as gudang', 'wt.kode as gudang_tujuan', 'i.kode as item_kode', 'i.nama as item_nama',
                'u.kode as satuan', 'l.qty', 'l.harga', 'l.total', 'l.buku', 'l.fisik', 'l.selisih', 'l.keterangan'])
            ->map(function ($r) {
                $a = $this->castRow($r);
                $a['tgl'] = substr((string) $r->tanggal, 0, 10);
                $a['nilai_selisih'] = round((float) $r->selisih * (float) $r->harga, 2);

                return $a;
            })->all();

        $item = [['key' => 'item_kode', 'label' => 'Kode Item', 'type' => 'text'], ['key' => 'item_nama', 'label' => 'Nama Item', 'type' => 'text']];
        $title = fn ($r) => $r['no_transaksi'].' - '.$r['tgl'].' - '.($r['gudang'] ?? '')
            .($this->tipe === self::TRANSFER ? ' ke '.($r['gudang_tujuan'] ?? '') : '');

        if ($this->tipe === self::OPNAME) {
            if ($variant === 'harian') {
                $agg = [];
                foreach ($rows as $r) {
                    $k = $r['tgl'];
                    $agg[$k] ??= ['tgl' => $k, 'jumlah' => 0, 'selisih_plus' => 0.0, 'selisih_minus' => 0.0, 'nilai_selisih' => 0.0];
                    $agg[$k]['jumlah']++;
                    $agg[$k]['selisih_plus'] += max(0, $r['selisih']);
                    $agg[$k]['selisih_minus'] += min(0, $r['selisih']);
                    $agg[$k]['nilai_selisih'] += $r['nilai_selisih'];
                }
                ksort($agg);

                return ReportResult::table([
                    ['key' => 'tgl', 'label' => 'Tanggal', 'type' => 'date'], ['key' => 'jumlah', 'label' => 'Jumlah Item', 'type' => 'int', 'sum' => true],
                    ['key' => 'selisih_plus', 'label' => 'Selisih Lebih', 'type' => 'qty', 'sum' => true], ['key' => 'selisih_minus', 'label' => 'Selisih Kurang', 'type' => 'qty', 'sum' => true],
                    ['key' => 'nilai_selisih', 'label' => 'Nilai Selisih', 'type' => 'money', 'sum' => true],
                ], array_values($agg));
            }
            $cols = array_merge($item, [['key' => 'satuan', 'label' => 'Satuan', 'type' => 'text'],
                ['key' => 'buku', 'label' => 'Stok Buku', 'type' => 'qty', 'sum' => true], ['key' => 'fisik', 'label' => 'Stok Fisik', 'type' => 'qty', 'sum' => true],
                ['key' => 'selisih', 'label' => 'Selisih', 'type' => 'qty', 'sum' => true]]);
            if ($variant === 'harga_pokok') {
                $cols[] = ['key' => 'harga', 'label' => 'Harga Pokok', 'type' => 'money'];
                $cols[] = ['key' => 'nilai_selisih', 'label' => 'Nilai Selisih', 'type' => 'money', 'sum' => true];
            }

            return ReportResult::table($cols, $rows, 'no_transaksi', $title);
        }

        $cols = array_merge($item, [['key' => 'satuan', 'label' => 'Satuan', 'type' => 'text'], ['key' => 'qty', 'label' => 'Qty', 'type' => 'qty', 'sum' => true]]);
        if ($this->tipe !== self::TRANSFER) {
            $cols[] = ['key' => 'harga', 'label' => 'Harga', 'type' => 'money'];
            $cols[] = ['key' => 'total', 'label' => 'Total', 'type' => 'money', 'sum' => true];
        }

        return ReportResult::table($cols, $rows, 'no_transaksi', $title);
    }
}
