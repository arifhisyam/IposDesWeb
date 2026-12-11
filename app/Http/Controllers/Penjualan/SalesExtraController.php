<?php

namespace App\Http\Controllers\Penjualan;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerPointTransaction;
use App\Models\Sale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SalesExtraController extends Controller
{
    use SalesConcerns;

    public function priceHistory(Request $r)
    {
        $rows = [];
        if ($r->boolean('proses')) {
            $q = DB::table('sale_items')
                ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                ->join('customers', 'customers.id', '=', 'sales.customer_id')
                ->join('items', 'items.id', '=', 'sale_items.item_id')
                ->join('units', 'units.id', '=', 'sale_items.unit_id')
                ->whereBetween('sales.tanggal', [
                    $r->query('dari', now()->startOfMonth()->toDateString()),
                    $r->query('sampai', now()->toDateString()),
                ]);

            if ($r->filled('customer_id')) {
                $q->where('sales.customer_id', $r->query('customer_id'));
            }
            if ($r->filled('item_dari')) {
                $q->where('items.kode', '>=', $r->query('item_dari'));
            }
            if ($r->filled('item_sampai')) {
                $q->where('items.kode', '<=', $r->query('item_sampai'));
            }

            $rows = $q->orderByDesc('sales.tanggal')->limit(1000)->get([
                'customers.nama as pelanggan',
                'sales.no_transaksi',
                'sales.tanggal',
                'items.kode as kode_item',
                'items.nama as nama_item',
                'units.kode as satuan',
                'sale_items.harga',
                'sale_items.diskon as potongan',
            ]);
        }

        return Inertia::render('Penjualan/HistoryHarga', [
            'rows' => $rows,
            'filters' => $r->all(),
            'customers' => $this->lookups()['customers'],
        ]);
    }

    public function points(Request $r)
    {
        $dari = $r->query('dari', now()->startOfMonth()->toDateString());
        $sampai = $r->query('sampai', now()->toDateString());
        $customerId = $r->query('customer_id');

        $rows = CustomerPointTransaction::with('customer:id,kode,nama')
            ->whereBetween('tanggal', [$dari, $sampai])
            ->when($customerId, fn ($q) => $q->where('customer_id', $customerId))
            ->orderByDesc('tanggal')
            ->get();

        $sisaPoint = $customerId
            ? (float) (Customer::find($customerId)?->total_poin ?? 0)
            : (float) Customer::sum('total_poin');

        return Inertia::render('Penjualan/PointTransaksi', [
            'rows' => $rows,
            'sisaPoint' => $sisaPoint,
            'filters' => ['dari' => $dari, 'sampai' => $sampai, 'customer_id' => $customerId],
            'customers' => $this->lookups()['customers'],
        ]);
    }

    public function taxExport(Request $r)
    {
        $dari = $r->query('dari', now()->startOfMonth()->toDateString());
        $sampai = $r->query('sampai', now()->toDateString());
        $kenaPajakOnly = $r->boolean('kena_pajak_only', true);

        $rows = Sale::with(['customer:id,kode,nama,npwp,alamat,email', 'creator:id,username', 'updater:id,username'])
            ->whereBetween('tanggal', [$dari, $sampai])
            ->when($kenaPajakOnly, fn ($q) => $q->where('pajak_nominal', '>', 0))
            ->orderBy('tanggal')
            ->get();

        return Inertia::render('Penjualan/FakturPajak', [
            'rows' => $rows,
            'filters' => ['dari' => $dari, 'sampai' => $sampai, 'kena_pajak_only' => $kenaPajakOnly],
        ]);
    }

    public function downloadTaxCsv(Request $r): StreamedResponse
    {
        $dari = $r->query('dari', now()->startOfMonth()->toDateString());
        $sampai = $r->query('sampai', now()->toDateString());
        $kenaPajakOnly = $r->boolean('kena_pajak_only', true);

        $rows = Sale::with('customer:id,kode,nama,npwp,alamat,email')
            ->whereBetween('tanggal', [$dari, $sampai])
            ->when($kenaPajakOnly, fn ($q) => $q->where('pajak_nominal', '>', 0))
            ->orderBy('tanggal')
            ->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['No Transaksi', 'Tanggal', 'Pelanggan', 'NPWP', 'Alamat', 'Email', 'No Faktur Pajak', 'DPP', 'PPN', 'Total']);
            foreach ($rows as $s) {
                fputcsv($out, [
                    $s->no_transaksi,
                    $s->tanggal?->format('Y-m-d'),
                    $s->customer?->nama,
                    $s->customer?->npwp,
                    $s->customer?->alamat,
                    $s->customer?->email,
                    $s->no_faktur_pajak,
                    (float) $s->subtotal - (float) $s->potongan,
                    (float) $s->pajak_nominal,
                    (float) $s->total,
                ]);
            }
            fclose($out);
        }, 'faktur-pajak-keluaran-'.now()->format('Ymd-His').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
