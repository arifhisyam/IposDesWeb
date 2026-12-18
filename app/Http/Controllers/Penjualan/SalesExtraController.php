<?php

namespace App\Http\Controllers\Penjualan;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerPointTransaction;
use App\Models\Sale;
use App\Services\PointService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SalesExtraController extends Controller
{
    use SalesConcerns;

    /** Kolom urut History Harga Jual (Urut 1..3 seperti iPos). */
    private const HISTORY_SORT = [
        'pelanggan' => 'customers.nama',
        'kode_item' => 'items.kode',
        'nama_item' => 'items.nama',
        'tanggal' => 'sales.tanggal',
        'no_transaksi' => 'sales.no_transaksi',
        'harga' => 'sale_items.harga',
    ];

    /**
     * History Harga Jual: riwayat harga jual per item & pelanggan, filter rentang kode item, tanggal,
     * pelanggan dan sales (salah satu dari 4 sales faktur), dengan 3 tingkat pengurutan.
     */
    public function priceHistory(Request $r)
    {
        $filters = [
            'item_dari' => $r->query('item_dari', ''),
            'item_sampai' => $r->query('item_sampai', ''),
            'dari' => $r->query('dari', now()->startOfMonth()->toDateString()),
            'sampai' => $r->query('sampai', now()->endOfMonth()->toDateString()),
            'customer_id' => $r->query('customer_id', ''),
            'salesperson_id' => $r->query('salesperson_id', ''),
            'urut1' => $r->query('urut1', 'pelanggan'), 'arah1' => $r->query('arah1', 'asc'),
            'urut2' => $r->query('urut2', 'kode_item'), 'arah2' => $r->query('arah2', 'asc'),
            'urut3' => $r->query('urut3', 'tanggal'), 'arah3' => $r->query('arah3', 'desc'),
        ];

        $rows = [];
        if ($r->boolean('proses')) {
            $q = DB::table('sale_items')
                ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                ->join('customers', 'customers.id', '=', 'sales.customer_id')
                ->join('items', 'items.id', '=', 'sale_items.item_id')
                ->join('units', 'units.id', '=', 'sale_items.unit_id')
                ->where('sales.is_saldo_awal', false)
                ->whereDate('sales.tanggal', '>=', $filters['dari'])
                ->whereDate('sales.tanggal', '<=', $filters['sampai']);

            if ($filters['customer_id'] !== '' && $filters['customer_id'] !== null) {
                $q->where('sales.customer_id', $filters['customer_id']);
            }
            if ($filters['item_dari'] !== '' && $filters['item_dari'] !== null) {
                $q->where('items.kode', '>=', $filters['item_dari']);
            }
            if ($filters['item_sampai'] !== '' && $filters['item_sampai'] !== null) {
                $q->where('items.kode', '<=', $filters['item_sampai']);
            }
            if ($sid = $filters['salesperson_id']) {
                $q->where(fn ($w) => $w->where('sales.salesperson_id', $sid)
                    ->orWhereExists(fn ($e) => $e->select(DB::raw(1))->from('sale_salespeople')
                        ->whereColumn('sale_salespeople.sale_id', 'sales.id')->where('sale_salespeople.salesperson_id', $sid)));
            }
            foreach ([1, 2, 3] as $n) {
                $col = self::HISTORY_SORT[$filters["urut{$n}"]] ?? null;
                if ($col) {
                    $q->orderBy($col, $filters["arah{$n}"] === 'desc' ? 'desc' : 'asc');
                }
            }

            $rows = $q->orderByDesc('sale_items.id')->limit(2000)->get([
                'sales.id as sale_id',
                'customers.kode as kode_pelanggan',
                'customers.nama as pelanggan',
                'sales.no_transaksi',
                'sales.tanggal',
                'sales.salesperson_id',
                'items.kode as kode_item',
                'items.nama as nama_item',
                'units.kode as satuan',
                'sale_items.qty',
                'sale_items.harga',
                'sale_items.diskon as potongan',
                'sale_items.subtotal',
            ]);

            // Sales 1..4 per faktur
            $team = DB::table('sale_salespeople')
                ->join('salespeople', 'salespeople.id', '=', 'sale_salespeople.salesperson_id')
                ->whereIn('sale_salespeople.sale_id', $rows->pluck('sale_id')->unique())
                ->orderBy('urutan')
                ->get(['sale_salespeople.sale_id', 'sale_salespeople.urutan', 'salespeople.nama'])
                ->groupBy('sale_id');
            $names = DB::table('salespeople')->whereIn('id', $rows->pluck('salesperson_id')->filter()->unique())->pluck('nama', 'id');

            $rows = $rows->map(function ($row) use ($team, $names) {
                $members = $team[$row->sale_id] ?? collect();
                foreach ([1, 2, 3, 4] as $n) {
                    $row->{"sales_{$n}"} = $members->firstWhere('urutan', $n)?->nama;
                }
                if (! $row->sales_1 && $row->salesperson_id) {
                    $row->sales_1 = $names[$row->salesperson_id] ?? null; // faktur lama / kasir (1 sales)
                }

                return $row;
            });
        }

        return Inertia::render('Penjualan/HistoryHarga', [
            'rows' => $rows,
            'filters' => $filters + ['proses' => $r->boolean('proses')],
            'customers' => $this->lookups()['customers'],
            'salespeople' => $this->lookups()['salespeople'],
            'sortOptions' => [
                ['value' => 'pelanggan', 'label' => 'Pelanggan'], ['value' => 'kode_item', 'label' => 'Kode Item'],
                ['value' => 'nama_item', 'label' => 'Nama Item'], ['value' => 'tanggal', 'label' => 'Tanggal'],
                ['value' => 'no_transaksi', 'label' => 'No Transaksi'], ['value' => 'harga', 'label' => 'Harga'],
            ],
        ]);
    }

    public function points(Request $r)
    {
        $dari = $r->query('dari', now()->startOfMonth()->toDateString());
        $sampai = $r->query('sampai', now()->toDateString());
        $customerId = $r->query('customer_id');

        $rows = CustomerPointTransaction::with('customer:id,kode,nama')
            ->whereDate('tanggal', '>=', $dari)->whereDate('tanggal', '<=', $sampai)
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

    /** "Ambil Point": potong saldo point pelanggan (hadiah/voucher di luar kasir). */
    public function takePoints(Request $r, PointService $points)
    {
        $d = $r->validate([
            'customer_id' => ['required', 'exists:customers,id'],
            'points' => ['required', 'numeric', 'gt:0'],
            'tanggal' => ['nullable', 'date'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ]);
        $trx = $points->takeManual($d, $r->user()?->id);

        return back()->with('success', "Ambil point {$trx->no_transaksi} berhasil.");
    }

    /** "Hapus Ambil Point": kembalikan saldo point pelanggan. */
    public function deleteTakePoints(CustomerPointTransaction $trx, PointService $points)
    {
        $points->deleteManual($trx);

        return back()->with('success', 'Ambil point dihapus, saldo point dikembalikan.');
    }

    /** Query faktur kena pajak sesuai filter layar "Laporan CSV Faktur Pajak Keluaran". */
    private function taxQuery(Request $r)
    {
        $dari = $r->query('dari', now()->startOfMonth()->toDateString());
        $sampai = $r->query('sampai', now()->toDateString());
        $kenaPajakOnly = $r->boolean('kena_pajak_only', true);
        $modul = strtoupper((string) $r->query('modul', 'SEMUA'));

        return Sale::with(['customer:id,kode,nama,npwp,nik,paspor,dokumen_pembeli,nitku,alamat,email', 'creator:id,username', 'updater:id,username', 'warehouse:id,kode'])
            ->where('is_saldo_awal', false)
            ->whereDate('tanggal', '>=', $dari)->whereDate('tanggal', '<=', $sampai)
            ->when($kenaPajakOnly, fn ($q) => $q->where('pajak_nominal', '>', 0))
            ->when($r->filled('no_dari'), fn ($q) => $q->where('no_transaksi', '>=', $r->query('no_dari')))
            ->when($r->filled('no_sampai'), fn ($q) => $q->where('no_transaksi', '<=', $r->query('no_sampai')))
            ->when($r->filled('customer_id'), fn ($q) => $q->where('customer_id', $r->query('customer_id')))
            ->when($r->filled('gudang'), fn ($q) => $q->where('warehouse_id', $r->query('gudang')))
            ->when($r->filled('user_id'), fn ($q) => $q->where('created_by', $r->query('user_id')))
            ->when(in_array($modul, ['BACKOFFICE', 'KASIR'], true), fn ($q) => $q->where('channel', $modul))
            ->orderBy('tanggal')->orderBy('no_transaksi');
    }

    public function taxExport(Request $r)
    {
        $dari = $r->query('dari', now()->startOfMonth()->toDateString());
        $sampai = $r->query('sampai', now()->toDateString());

        return Inertia::render('Penjualan/FakturPajak', [
            'rows' => $this->taxQuery($r)->get(),
            'filters' => [
                'dari' => $dari, 'sampai' => $sampai, 'kena_pajak_only' => $r->boolean('kena_pajak_only', true),
                'no_dari' => $r->query('no_dari', ''), 'no_sampai' => $r->query('no_sampai', ''),
                'customer_id' => $r->query('customer_id', ''), 'gudang' => $r->query('gudang', ''),
                'user_id' => $r->query('user_id', ''), 'modul' => $r->query('modul', 'SEMUA'),
                'pembulatan' => (int) $r->query('pembulatan', 0),
            ],
            'customers' => $this->lookups()['customers']->map(fn ($c) => ['id' => $c->id, 'kode' => $c->kode, 'nama' => $c->nama]),
            'warehouses' => $this->lookups()['warehouses'],
            'users' => \App\Models\User::orderBy('username')->get(['id', 'username']),
        ]);
    }

    /**
     * Export XML Coretax (TaxInvoiceBulk): satu TaxInvoice per faktur dengan daftar barang/jasa.
     * Format disusun mengikuti skema impor Coretax DJP; periksa hasilnya dengan fitur impor Coretax sebelum dipakai.
     */
    public function downloadTaxXml(Request $r): StreamedResponse
    {
        $round = max(0, min(4, (int) $r->query('pembulatan', 0)));
        $rows = $this->taxQuery($r)->with('items.item:id,kode,nama,pajak_persen')->get();
        $digits = fn (?string $v) => preg_replace('/\D+/', '', (string) $v);
        $num = fn ($v) => number_format(round((float) $v, $round), $round, '.', '');
        $x = fn ($v) => htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $seller = $digits(\App\Models\CompanyProfile::current()->npwp);
        $sellerTku = $seller !== '' ? str_pad($seller, 16, '0', STR_PAD_LEFT).'000000' : '';

        return response()->streamDownload(function () use ($rows, $digits, $num, $x, $seller, $sellerTku) {
            echo '<?xml version="1.0" encoding="UTF-8"?>'."\n";
            echo '<TaxInvoiceBulk xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:noNamespaceSchemaLocation="TaxInvoice.xsd">'."\n";
            echo '<TIN>'.$x($seller).'</TIN>'."\n<ListOfTaxInvoice>\n";
            foreach ($rows as $s) {
                $c = $s->customer;
                $doc = $c?->dokumen_pembeli ?: 'TIN';
                $docNo = match ($doc) { 'Passport' => $c?->paspor, 'National ID' => $c?->nik, default => $c?->nik };
                $buyerTin = $digits($c?->npwp) ?: ($digits($c?->nik) ?: '0000000000000000');
                $subtotal = (float) $s->subtotal;
                $potongan = (float) $s->potongan;
                $allocated = 0.0;
                $count = $s->items->count();
                echo "<TaxInvoice>\n";
                echo '<TaxInvoiceDate>'.$s->tanggal->format('Y-m-d').'</TaxInvoiceDate><TaxInvoiceOpt>Normal</TaxInvoiceOpt><TrxCode>04</TrxCode>';
                echo '<AddInfo/><CustomDoc/><RefDesc>'.$x($s->no_transaksi).'</RefDesc><FacilityStamp/>';
                echo '<SellerIDTKU>'.$x($sellerTku).'</SellerIDTKU><BuyerTin>'.$x($buyerTin).'</BuyerTin>';
                echo '<BuyerDocument>'.$x($doc).'</BuyerDocument><BuyerCountry>IDN</BuyerCountry><BuyerDocumentNumber>'.$x($docNo).'</BuyerDocumentNumber>';
                echo '<BuyerName>'.$x($c?->nama).'</BuyerName><BuyerAdress>'.$x($c?->alamat).'</BuyerAdress><BuyerEmail>'.$x($c?->email).'</BuyerEmail>';
                echo '<BuyerIDTKU>'.$x($c?->nitku ?: str_pad($buyerTin, 16, '0', STR_PAD_LEFT).'000000').'</BuyerIDTKU>'."\n<ListOfGoodService>\n";
                foreach ($s->items->values() as $i => $it) {
                    $total = (float) $it->harga * (float) $it->qty;
                    $share = $i === $count - 1 ? round($potongan - $allocated, 2)
                        : ($subtotal > 0 ? round($potongan * (float) $it->subtotal / $subtotal, 2) : 0.0);
                    $allocated += $share;
                    $diskon = max(0, $total - (float) $it->subtotal) + $share;
                    $dpp = $total - $diskon;
                    $rate = (float) $s->pajak_persen;
                    echo '<GoodService><Opt>A</Opt><Code>000000</Code><Name>'.$x($it->item?->nama).'</Name><Unit>UM.0021</Unit>';
                    echo '<Price>'.$num($it->harga).'</Price><Qty>'.rtrim(rtrim(number_format((float) $it->qty, 4, '.', ''), '0'), '.').'</Qty>';
                    echo '<TotalDiscount>'.$num($diskon).'</TotalDiscount><TaxBase>'.$num($dpp).'</TaxBase><OtherTaxBase>'.$num($dpp * 11 / 12).'</OtherTaxBase>';
                    echo '<VATRate>'.rtrim(rtrim(number_format($rate, 2, '.', ''), '0'), '.').'</VATRate><VAT>'.$num($dpp * $rate / 100).'</VAT>';
                    echo "<STLGRate>0</STLGRate><STLG>0</STLG></GoodService>\n";
                }
                echo "</ListOfGoodService>\n</TaxInvoice>\n";
            }
            echo "</ListOfTaxInvoice>\n</TaxInvoiceBulk>\n";
        }, 'faktur-pajak-keluaran-'.now()->format('Ymd-His').'.xml', ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /**
     * Export CSV format e-Faktur (DJP): 3 baris header (FK, LT, OF) lalu per faktur 1 baris FK + baris OF per item.
     * DPP = harga total - diskon (diskon item + porsi potongan nota); PPN = DPP x tarif.
     */
    public function downloadTaxCsv(Request $r): StreamedResponse
    {
        $round = max(0, min(4, (int) $r->query('pembulatan', 0)));
        $rows = $this->taxQuery($r)->with('items.item:id,kode,nama')->get();
        $digits = fn (?string $v) => preg_replace('/\D+/', '', (string) $v);
        $num = fn ($v) => number_format(round((float) $v, $round), $round, '.', '');

        return response()->streamDownload(function () use ($rows, $round, $digits, $num) {
            $out = fopen('php://output', 'w');
            $row = function (array $cols) use ($out) {
                fwrite($out, implode(',', array_map(fn ($c) => '"'.str_replace('"', '""', (string) $c).'"', $cols))."\r\n");
            };
            $row(['FK', 'KD_JENIS_TRANSAKSI', 'FG_PENGGANTI', 'NOMOR_FAKTUR', 'MASA_PAJAK', 'TAHUN_PAJAK', 'TANGGAL_FAKTUR', 'NPWP', 'NAMA', 'ALAMAT_LENGKAP', 'JUMLAH_DPP', 'JUMLAH_PPN', 'JUMLAH_PPNBM', 'ID_KETERANGAN_TAMBAHAN', 'FG_UANG_MUKA', 'UANG_MUKA_DPP', 'UANG_MUKA_PPN', 'UANG_MUKA_PPNBM', 'REFERENSI', 'KODE_DOKUMEN_PENDUKUNG']);
            $row(['LT', 'NPWP', 'NAMA', 'JALAN', 'BLOK', 'NOMOR', 'RT', 'RW', 'KECAMATAN', 'KELURAHAN', 'KABUPATEN', 'PROPINSI', 'KODE_POS', 'NOMOR_TELEPON']);
            $row(['OF', 'KODE_OBJEK', 'NAMA', 'HARGA_SATUAN', 'JUMLAH_BARANG', 'HARGA_TOTAL', 'DISKON', 'DPP', 'PPN', 'TARIF_PPNBM', 'PPNBM']);

            foreach ($rows as $s) {
                $tgl = $s->tanggal;
                $rate = (float) $s->pajak_persen;
                $dppHeader = (float) $s->subtotal - (float) $s->potongan;
                $row([
                    'FK', '01', '0', $digits($s->no_faktur_pajak), (int) $tgl->format('n'), $tgl->format('Y'), $tgl->format('d/m/Y'),
                    $digits($s->customer?->npwp) ?: '000000000000000', $s->customer?->nama, $s->customer?->alamat,
                    $num($dppHeader), $num($s->pajak_nominal), 0, '', 0, 0, 0, 0, $s->no_transaksi, '',
                ]);

                $subtotal = (float) $s->subtotal;
                $potongan = (float) $s->potongan;
                $allocated = 0.0;
                $count = $s->items->count();
                foreach ($s->items->values() as $i => $it) {
                    $total = (float) $it->harga * (float) $it->qty;
                    $share = $i === $count - 1 ? round($potongan - $allocated, 2)
                        : ($subtotal > 0 ? round($potongan * (float) $it->subtotal / $subtotal, 2) : 0.0);
                    $allocated += $share;
                    $diskon = max(0, $total - (float) $it->subtotal) + $share;
                    $dpp = $total - $diskon;
                    $row([
                        'OF', $it->item?->kode, $it->item?->nama, $num($it->harga), rtrim(rtrim(number_format((float) $it->qty, 4, '.', ''), '0'), '.'),
                        $num($total), $num($diskon), $num($dpp), $num($dpp * $rate / 100), 0, 0,
                    ]);
                }
            }
            fclose($out);
        }, 'faktur-pajak-keluaran-'.now()->format('Ymd-His').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
