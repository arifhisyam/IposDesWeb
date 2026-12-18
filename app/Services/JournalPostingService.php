<?php

namespace App\Services;

use App\Models\Account;
use App\Models\AccountLink;
use App\Models\Bank;
use App\Models\DebtPayment;
use App\Models\EMoney;
use App\Models\InventoryDocument;
use App\Models\Journal;
use App\Models\Purchase;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReturn;
use App\Models\ReceivablePayment;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\SalesOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Satu-satunya pintu untuk menulis jurnal (double entry).
 *
 * Setiap dokumen sumber (faktur, retur, pembayaran, ...) memiliki jurnal sendiri yang
 * diidentifikasi oleh (source_type, source_id, tahap). Saat dokumen diubah/dihapus,
 * jurnalnya dihapus lalu diposting ulang, sehingga buku besar selalu sama dengan dokumen.
 */
class JournalPostingService
{
    public const SRC_PURCHASE_ORDER = 'purchase_order';
    public const SRC_PURCHASE = 'purchase';
    public const SRC_PURCHASE_RETURN = 'purchase_return';
    public const SRC_DEBT_PAYMENT = 'debt_payment';
    public const SRC_SALES_ORDER = 'sales_order';
    public const SRC_SALE = 'sale';
    public const SRC_SALE_RETURN = 'sale_return';
    public const SRC_RECEIVABLE_PAYMENT = 'receivable_payment';
    public const SRC_INVENTORY = 'inventory_document';
    public const SRC_OPENING_BALANCE = 'opening_balance';
    public const SRC_CASH = 'cash_transaction';
    public const SRC_MANUAL = 'manual';
    public const SRC_YEAR_END = 'year_end_closing';

    /** Akun default bila tabel account_links belum berisi kunci tersebut. */
    public const DEFAULTS = [
        'kas' => '1-1101',
        'bank' => '1-1201',
        'emoney' => '1-1250',
        'persediaan' => '1-1301',
        'uang_muka_beli' => '1-1401',
        'ppn_masukan' => '1-1501',
        'hutang_usaha' => '2-1101',
        'hutang_giro' => '2-1201',
        'biaya_lain_beli' => '6-1101',
        'biaya_non_inv' => '6-9001',
        'saldo_awal' => '3-9999',
        'hpp' => '5-1100',
        'penjualan' => '4-1100',
        'pendapatan_jasa' => '4-2000',
        'retur_jual' => '4-1200',
        'ppn_keluaran' => '2-1301',
        'potongan_jual' => '4-1300',
        'uang_muka_jual' => '2-1401',
        'biaya_lain_jual' => '7-1100',
        'piutang_usaha' => '1-1601',
        'piutang_giro' => '1-1701',
        'item_masuk' => '5-2201',
        'item_keluar' => '5-2202',
        'selisih_opname_lebih' => '7-1300',
        'selisih_opname_kurang' => '8-1200',
        'biaya_admin_bank' => '6-9101',
        'laba_ditahan' => '3-2101',
    ];

    private array $linkCache = [];

    /** Lupakan cache pemetaan akun (dipanggil setelah Setting Perkiraan disimpan). */
    public function flushLinks(): void
    {
        $this->linkCache = [];
    }

    // ================================================================== inti

    public function account(string $key): string
    {
        if (! array_key_exists($key, $this->linkCache)) {
            $this->linkCache[$key] = AccountLink::where('kunci', $key)->value('account_kode')
                ?? self::DEFAULTS[$key]
                ?? throw ValidationException::withMessages(['akun' => "Pemetaan akun '{$key}' belum diatur."]);
        }

        return $this->linkCache[$key];
    }

    /**
     * Posting satu jurnal seimbang.
     *
     * @param  array  $header  no_transaksi, tanggal, kantor, jenis, source_type, source_id, tahap?, keterangan?, created_by?
     * @param  array  $lines  [['akun' => '1-1101', 'debit' => 0, 'kredit' => 0, 'keterangan' => ?, 'supplier_id' => ?, 'item_id' => ?], ...]
     */
    public function post(array $header, array $lines): ?Journal
    {
        // Gabungkan baris dengan akun + sisi + relasi yang sama, buang nilai nol.
        $merged = [];
        foreach ($lines as $l) {
            foreach (['debit', 'kredit'] as $side) {
                $amt = round((float) ($l[$side] ?? 0), 2);
                if (abs($amt) < 0.005) {
                    continue;
                }
                if ($amt < 0) { // nilai negatif dipindah ke sisi seberang
                    $side = $side === 'debit' ? 'kredit' : 'debit';
                    $amt = -$amt;
                }
                $key = implode('|', [$l['akun'], $side, $l['supplier_id'] ?? '', $l['customer_id'] ?? '', $l['item_id'] ?? '']);
                $merged[$key] ??= [
                    'account_kode' => $l['akun'], 'debit' => 0.0, 'kredit' => 0.0, 'keterangan' => $l['keterangan'] ?? null,
                    'supplier_id' => $l['supplier_id'] ?? null, 'customer_id' => $l['customer_id'] ?? null, 'item_id' => $l['item_id'] ?? null,
                ];
                $merged[$key][$side] = round($merged[$key][$side] + $amt, 2);
            }
        }
        if (! $merged) {
            return null; // dokumen bernilai nol: tidak ada jurnal
        }

        $debit = round(array_sum(array_column($merged, 'debit')), 2);
        $kredit = round(array_sum(array_column($merged, 'kredit')), 2);
        if (abs($debit - $kredit) >= 0.005) {
            throw ValidationException::withMessages([
                'jurnal' => "Jurnal {$header['no_transaksi']} tidak seimbang (debit {$debit} / kredit {$kredit}).",
            ]);
        }

        $codes = array_unique(array_column($merged, 'account_kode'));
        $found = Account::whereIn('kode', $codes)->where('is_active', true)->where('is_header', false)->pluck('kode')->all();
        if ($missing = array_diff($codes, $found)) {
            throw ValidationException::withMessages([
                'jurnal' => 'Akun tidak ditemukan / bukan akun detail: '.implode(', ', $missing).'. Periksa Bagan Akun atau pengaturan akun item/bank.',
            ]);
        }

        app(PeriodLockService::class)->assertOpen($header['tanggal']);

        $journal = Journal::create([
            'no_transaksi' => $header['no_transaksi'],
            'tanggal' => $header['tanggal'],
            'kantor' => $header['kantor'] ?? 'UTM',
            'jenis' => $header['jenis'],
            'source_type' => $header['source_type'],
            'source_id' => $header['source_id'],
            'tahap' => $header['tahap'] ?? 'POSTING',
            'keterangan' => $header['keterangan'] ?? null,
            'total' => $debit,
            'created_by' => $header['created_by'] ?? null,
        ]);
        $journal->lines()->createMany(array_values($merged));

        return $journal;
    }

    /** Hapus jurnal milik dokumen (semua tahap, atau satu tahap saja). */
    public function remove(string $sourceType, int $sourceId, ?string $tahap = null): void
    {
        $journals = Journal::where('source_type', $sourceType)->where('source_id', $sourceId)
            ->when($tahap, fn ($q) => $q->where('tahap', $tahap))
            ->get();

        // Periode terkunci: jurnal tidak boleh dihapus (atau diposting ulang) lewat dokumen sumbernya.
        $journals->each(fn (Journal $j) => app(PeriodLockService::class)->assertOpen($j->tanggal));
        $journals->each->delete(); // journal_lines ikut terhapus (cascade)
    }

    public function repost(array $header, array $lines): ?Journal
    {
        return DB::transaction(function () use ($header, $lines) {
            $this->remove($header['source_type'], $header['source_id'], $header['tahap'] ?? 'POSTING');

            return $this->post($header, $lines);
        });
    }

    // ================================================================== akun kas/bank

    public function cashAccount(string $caraBayar, ?int $bankId = null, ?int $eMoneyId = null): string
    {
        return match ($caraBayar) {
            'TRANSFER', 'BG_CEK' => ($bankId ? Bank::whereKey($bankId)->value('account_kode') : null) ?: $this->account('bank'),
            'EMONEY' => ($eMoneyId ? EMoney::whereKey($eMoneyId)->value('account_kode') : null) ?: $this->account('emoney'),
            default => $this->account('kas'),
        };
    }

    /** Akun debit untuk pembelian item: persediaan (barang/rakitan) atau beban (non-inventory/jasa). */
    private function itemAccount($item): string
    {
        if (in_array($item->tipe, ['non_inventory', 'jasa'], true)) {
            return $item->acc_biaya_non_inv ?: $this->account('biaya_non_inv');
        }

        return $item->acc_persediaan ?: $this->account('persediaan');
    }

    // ================================================================== Pembelian

    /**
     * Faktur pembelian:
     *   Dr Persediaan / Beban (subtotal baris, potongan faktur dialokasikan proporsional)
     *   Dr PPN Masukan, Dr Biaya Lain Pembelian
     *       Cr Hutang Usaha (total)
     * Pelunasan (tunai/DP) diposting terpisah oleh jurnal pembayaran hutang.
     */
    public function postPurchase(Purchase $p, ?int $userId = null): ?Journal
    {
        if ($p->is_saldo_awal) {
            return $this->postOpeningDebt($p, $userId);
        }
        $p->loadMissing('items.item', 'supplier');
        $items = $p->items->values();
        $shares = PurchasingService::allocatePotongan($items->map(fn ($r) => (float) $r->subtotal)->all(), (float) $p->potongan);
        $lines = [];
        foreach ($items as $i => $row) {
            $lines[] = ['akun' => $this->itemAccount($row->item), 'debit' => (float) $row->subtotal - $shares[$i], 'item_id' => $row->item_id,
                'keterangan' => $row->item?->kode.' '.$row->item?->nama];
        }
        $lines[] = ['akun' => $this->account('ppn_masukan'), 'debit' => (float) $p->pajak_nominal, 'keterangan' => 'PPN Masukan'];
        $lines[] = ['akun' => $this->account('biaya_lain_beli'), 'debit' => (float) $p->biaya_lain, 'keterangan' => 'Biaya lain pembelian'];
        $dp = (float) $p->dp_po;
        $lines[] = ['akun' => $this->account('hutang_usaha'), 'kredit' => (float) $p->total - $dp, 'supplier_id' => $p->supplier_id,
            'keterangan' => 'Hutang '.$p->supplier?->nama];
        $lines[] = ['akun' => $this->account('uang_muka_beli'), 'kredit' => $dp, 'supplier_id' => $p->supplier_id,
            'keterangan' => 'Potong DP pesanan'];

        return $this->repost([
            'no_transaksi' => $p->no_transaksi, 'tanggal' => $p->tanggal->toDateString(), 'kantor' => $p->kantor,
            'jenis' => 'BELI', 'source_type' => self::SRC_PURCHASE, 'source_id' => $p->id,
            'keterangan' => 'Pembelian '.$p->no_transaksi.' - '.$p->supplier?->nama, 'created_by' => $userId,
        ], $lines);
    }

    /** Saldo awal hutang: Dr Ekuitas Saldo Awal / Cr Hutang Usaha. */
    public function postOpeningDebt(Purchase $p, ?int $userId = null): ?Journal
    {
        $p->loadMissing('supplier');

        return $this->repost([
            'no_transaksi' => $p->no_transaksi, 'tanggal' => $p->tanggal->toDateString(), 'kantor' => $p->kantor,
            'jenis' => 'SALDO_AWAL_HUTANG', 'source_type' => self::SRC_PURCHASE, 'source_id' => $p->id,
            'keterangan' => 'Saldo awal hutang '.$p->supplier?->nama.($p->no_faktur_supplier ? ' ('.$p->no_faktur_supplier.')' : ''),
            'created_by' => $userId,
        ], [
            ['akun' => $this->account('saldo_awal'), 'debit' => (float) $p->total, 'keterangan' => 'Saldo awal hutang'],
            ['akun' => $this->account('hutang_usaha'), 'kredit' => (float) $p->total, 'supplier_id' => $p->supplier_id, 'keterangan' => 'Hutang '.$p->supplier?->nama],
        ]);
    }

    /** DP saat pesanan: Dr Uang Muka Pembelian / Cr Kas|Bank|E-Money. Tanpa DP = jurnal dihapus. */
    public function postPurchaseOrderDp(PurchaseOrder $po, ?int $userId = null): ?Journal
    {
        $po->loadMissing('supplier');
        $dp = (float) $po->dp;
        if ($dp <= 0) {
            $this->remove(self::SRC_PURCHASE_ORDER, $po->id, 'POSTING');

            return null;
        }

        return $this->repost([
            'no_transaksi' => $po->no_transaksi, 'tanggal' => $po->tanggal->toDateString(), 'kantor' => $po->kantor,
            'jenis' => 'DP_PO', 'source_type' => self::SRC_PURCHASE_ORDER, 'source_id' => $po->id,
            'keterangan' => 'DP pesanan '.$po->no_transaksi.' - '.$po->supplier?->nama, 'created_by' => $userId,
        ], [
            ['akun' => $this->account('uang_muka_beli'), 'debit' => $dp, 'supplier_id' => $po->supplier_id, 'keterangan' => 'Uang muka '.$po->supplier?->nama],
            ['akun' => $this->cashAccount($po->dp_cara_bayar ?? 'TUNAI', $po->dp_bank_id, $po->dp_e_money_id), 'kredit' => $dp, 'keterangan' => 'Bayar DP ('.$po->dp_cara_bayar.')'],
        ]);
    }

    /** PO dibatalkan: sisa DP yang belum terpakai dikembalikan supplier (Dr Kas|Bank / Cr Uang Muka). */
    public function postPurchaseOrderCancel(PurchaseOrder $po, ?int $userId = null): ?Journal
    {
        $sisa = round((float) $po->dp - (float) $po->dp_terpakai, 2);
        if ($sisa <= 0) {
            return null;
        }

        return $this->repost([
            'no_transaksi' => $po->no_transaksi, 'tanggal' => now()->toDateString(), 'kantor' => $po->kantor,
            'jenis' => 'BATAL_DP_PO', 'source_type' => self::SRC_PURCHASE_ORDER, 'source_id' => $po->id, 'tahap' => 'BATAL',
            'keterangan' => 'Pengembalian DP pesanan batal '.$po->no_transaksi, 'created_by' => $userId,
        ], [
            ['akun' => $this->cashAccount($po->dp_cara_bayar ?? 'TUNAI', $po->dp_bank_id, $po->dp_e_money_id), 'debit' => $sisa, 'keterangan' => 'Pengembalian DP'],
            ['akun' => $this->account('uang_muka_beli'), 'kredit' => $sisa, 'supplier_id' => $po->supplier_id, 'keterangan' => 'Uang muka '.$po->supplier?->nama],
        ]);
    }

    /**
     * Retur pembelian:
     *   Dr Hutang Usaha (bagian yang memotong hutang faktur)
     *   Dr Kas / Bank   (pengembalian uang dari supplier)
     *       Cr Persediaan (per item)
     */
    public function postPurchaseReturn(PurchaseReturn $r, ?int $userId = null): ?Journal
    {
        $r->loadMissing('items.item', 'supplier');
        $lines = [
            ['akun' => $this->account('hutang_usaha'), 'debit' => (float) $r->potong_hutang, 'supplier_id' => $r->supplier_id,
                'keterangan' => 'Retur ke '.$r->supplier?->nama],
            ['akun' => $this->cashAccount($r->cara_pengembalian === 'TRANSFER' ? 'TRANSFER' : 'TUNAI', $r->bank_id), 'debit' => (float) $r->kas_masuk,
                'keterangan' => 'Pengembalian uang retur'],
        ];
        $items = $r->items->values();
        $shares = PurchasingService::allocatePotongan($items->map(fn ($x) => (float) $x->subtotal)->all(), (float) $r->potongan);
        foreach ($items as $i => $row) {
            $lines[] = ['akun' => $this->itemAccount($row->item), 'kredit' => (float) $row->subtotal - $shares[$i], 'item_id' => $row->item_id,
                'keterangan' => $row->item?->kode.' '.$row->item?->nama];
        }
        $lines[] = ['akun' => $this->account('ppn_masukan'), 'kredit' => (float) $r->pajak_nominal, 'keterangan' => 'PPN Masukan retur'];
        $lines[] = ['akun' => $this->account('biaya_lain_beli'), 'kredit' => (float) $r->biaya_lain, 'keterangan' => 'Biaya lain retur'];

        return $this->repost([
            'no_transaksi' => $r->no_transaksi, 'tanggal' => $r->tanggal->toDateString(), 'kantor' => $r->kantor,
            'jenis' => 'RETUR_BELI', 'source_type' => self::SRC_PURCHASE_RETURN, 'source_id' => $r->id,
            'keterangan' => 'Retur pembelian '.$r->no_transaksi, 'created_by' => $userId,
        ], $lines);
    }

    /**
     * Pembayaran hutang.
     *   Tunai/Transfer/E-Money : Dr Hutang Usaha / Cr Kas|Bank|E-Money
     *   BG/Cek diterbitkan     : Dr Hutang Usaha / Cr Hutang Giro            (tahap POSTING)
     *   BG/Cek cair            : Dr Hutang Giro  / Cr Bank                   (tahap BG_CAIR)
     *   BG/Cek ditolak         : Dr Hutang Giro  / Cr Hutang Usaha           (tahap BG_TOLAK)
     */
    public function postDebtPayment(DebtPayment $pay, ?int $userId = null): void
    {
        $pay->loadMissing('supplier');
        $base = [
            'no_transaksi' => $pay->no_transaksi, 'kantor' => $pay->kantor,
            'source_type' => self::SRC_DEBT_PAYMENT, 'source_id' => $pay->id, 'created_by' => $userId,
        ];
        $hutang = ['akun' => $this->account('hutang_usaha'), 'supplier_id' => $pay->supplier_id, 'keterangan' => 'Hutang '.$pay->supplier?->nama];
        $total = (float) $pay->total;

        if ($pay->cara_bayar !== 'BG_CEK') {
            $this->repost($base + [
                'tanggal' => $pay->tanggal->toDateString(), 'jenis' => 'BAYAR_HUTANG',
                'keterangan' => 'Pembayaran hutang '.$pay->no_transaksi.' ('.$pay->cara_bayar.')',
            ], [
                $hutang + ['debit' => $total],
                ['akun' => $this->cashAccount($pay->cara_bayar, $pay->bank_id, $pay->e_money_id), 'kredit' => $total, 'keterangan' => $pay->cara_bayar],
            ]);

            return;
        }

        $giro = ['akun' => $this->account('hutang_giro'), 'supplier_id' => $pay->supplier_id, 'keterangan' => 'BG/Cek '.$pay->no_bg];
        $this->repost($base + [
            'tanggal' => $pay->tanggal->toDateString(), 'jenis' => 'BAYAR_HUTANG',
            'keterangan' => 'Penerbitan BG/Cek '.$pay->no_bg.' ('.$pay->no_transaksi.')',
        ], [$hutang + ['debit' => $total], $giro + ['kredit' => $total]]);

        $this->remove(self::SRC_DEBT_PAYMENT, $pay->id, 'BG_CAIR');
        $this->remove(self::SRC_DEBT_PAYMENT, $pay->id, 'BG_TOLAK');
        $tgl = ($pay->tgl_cair ?? $pay->tanggal)->toDateString();
        if ($pay->status === 'Cair') {
            $this->post($base + ['tahap' => 'BG_CAIR', 'tanggal' => $tgl, 'jenis' => 'BG_CAIR',
                'keterangan' => 'Pencairan BG/Cek '.$pay->no_bg], [
                $giro + ['debit' => $total],
                ['akun' => $this->cashAccount('BG_CEK', $pay->bank_id), 'kredit' => $total, 'keterangan' => 'Pencairan BG/Cek '.$pay->no_bg],
            ]);
        } elseif (in_array($pay->status, ['Tolak', 'Batal'], true)) {
            $this->post($base + ['tahap' => 'BG_TOLAK', 'tanggal' => $tgl, 'jenis' => $pay->status === 'Batal' ? 'BG_BATAL' : 'BG_TOLAK',
                'keterangan' => 'BG/Cek '.($pay->status === 'Batal' ? 'dibatalkan' : 'ditolak').' '.$pay->no_bg], [
                $giro + ['debit' => $total],
                $hutang + ['kredit' => $total],
            ]);
        }
    }

    // ================================================================== Penjualan

    /** Akun pendapatan item (barang/rakitan = penjualan, jasa/non-inventory = pendapatan jasa). */
    private function revenueAccount($item): string
    {
        if ($item && in_array($item->tipe, ['jasa', 'non_inventory'], true)) {
            return $item->acc_pendapatan_jasa ?: $this->account('pendapatan_jasa');
        }

        return $item?->acc_pendapatan_jual ?: $this->account('penjualan');
    }

    private function hppAccount($item): string
    {
        return $item?->acc_hpp ?: $this->account('hpp');
    }

    private function stockAccount($item): string
    {
        return $item?->acc_persediaan ?: $this->account('persediaan');
    }

    /** Nilai pokok barang terjual per baris (rakitan = jumlah HPP komponen). */
    private function costOfLine($item, float $qtyBase, ?float $hppSaatJual): array
    {
        if (! $item || in_array($item->tipe, ['jasa', 'non_inventory'], true)) {
            return [];
        }
        if ($item->tipe === 'rakitan') {
            $item->loadMissing('assemblyComponents.componentItem');
            $out = [];
            foreach ($item->assemblyComponents as $c) {
                $comp = $c->componentItem;
                $out[] = [$comp, round($qtyBase * (float) $c->qty * (float) ($comp?->harga_pokok ?? 0), 2)];
            }

            return $out;
        }

        return [[$item, round($qtyBase * (float) ($hppSaatJual ?? $item->harga_pokok), 2)]];
    }

    /**
     * Faktur penjualan:
     *   Dr Piutang Usaha (total), Dr Potongan Penjualan (potongan faktur)
     *       Cr Penjualan / Pendapatan Jasa (subtotal baris), Cr PPN Keluaran, Cr Pendapatan biaya lain
     *   Dr HPP / Cr Persediaan (nilai pokok barang keluar)
     * Pelunasan (tunai/kasir) diposting oleh jurnal pembayaran piutang.
     */
    public function postSale(Sale $s, ?int $userId = null): ?Journal
    {
        if ($s->is_saldo_awal) {
            return $this->postOpeningReceivable($s, $userId);
        }
        $s->loadMissing('items.item', 'customer');
        $cust = $s->customer?->nama;
        $dp = (float) ($s->dp_so ?? 0);
        $lines = [
            ['akun' => $this->account('piutang_usaha'), 'debit' => (float) $s->total - $dp, 'customer_id' => $s->customer_id, 'keterangan' => 'Piutang '.$cust],
            ['akun' => $this->account('uang_muka_jual'), 'debit' => $dp, 'customer_id' => $s->customer_id, 'keterangan' => 'Potong DP pesanan'],
            ['akun' => $this->account('potongan_jual'), 'debit' => (float) $s->potongan, 'keterangan' => 'Potongan faktur'],
            ['akun' => $this->account('ppn_keluaran'), 'kredit' => (float) $s->pajak_nominal, 'keterangan' => 'PPN Keluaran'],
            ['akun' => $this->account('biaya_lain_jual'), 'kredit' => (float) $s->biaya_lain, 'keterangan' => 'Biaya lain penjualan'],
        ];
        foreach ($s->items as $row) {
            $item = $row->item;
            $lines[] = ['akun' => $this->revenueAccount($item), 'kredit' => (float) $row->subtotal, 'item_id' => $row->item_id,
                'keterangan' => $item?->kode.' '.$item?->nama];
            $cost = $row->hpp_total !== null && $item && $item->tipe === 'barang'
                ? [[$item, round((float) $row->hpp_total, 2)]]   // HPP dibekukan saat jual
                : $this->costOfLine($item, (float) $row->qty_base, (float) $row->harga_pokok_saat_jual);
            foreach ($cost as [$it, $nilai]) {
                $lines[] = ['akun' => $this->hppAccount($item), 'debit' => $nilai, 'item_id' => $it?->id, 'keterangan' => 'HPP '.$it?->kode];
                $lines[] = ['akun' => $this->stockAccount($it), 'kredit' => $nilai, 'item_id' => $it?->id, 'keterangan' => 'Persediaan '.$it?->kode];
            }
        }

        return $this->repost([
            'no_transaksi' => $s->no_transaksi, 'tanggal' => $s->tanggal->toDateString(), 'kantor' => $s->kantor,
            'jenis' => 'JUAL', 'source_type' => self::SRC_SALE, 'source_id' => $s->id,
            'keterangan' => 'Penjualan '.$s->no_transaksi.' - '.$cust, 'created_by' => $userId,
        ], $lines);
    }

    /** DP saat pesanan penjualan: Dr Kas|Bank|E-Money / Cr Uang Muka Penjualan. Tanpa DP = jurnal dihapus. */
    public function postSalesOrderDp(SalesOrder $so, ?int $userId = null): ?Journal
    {
        $so->loadMissing('customer');
        $dp = (float) $so->dp;
        if ($dp <= 0) {
            $this->remove(self::SRC_SALES_ORDER, $so->id, 'POSTING');

            return null;
        }

        return $this->repost([
            'no_transaksi' => $so->no_transaksi, 'tanggal' => $so->tanggal->toDateString(), 'kantor' => $so->kantor,
            'jenis' => 'DP_SO', 'source_type' => self::SRC_SALES_ORDER, 'source_id' => $so->id,
            'keterangan' => 'DP pesanan penjualan '.$so->no_transaksi.' - '.$so->customer?->nama, 'created_by' => $userId,
        ], [
            ['akun' => $this->cashAccount($so->dp_cara_bayar ?? 'TUNAI', $so->dp_bank_id, $so->dp_e_money_id), 'debit' => $dp, 'keterangan' => 'Terima DP ('.$so->dp_cara_bayar.')'],
            ['akun' => $this->account('uang_muka_jual'), 'kredit' => $dp, 'customer_id' => $so->customer_id, 'keterangan' => 'Uang muka '.$so->customer?->nama],
        ]);
    }

    /** SO dibatalkan: sisa DP yang belum terpakai dikembalikan ke pelanggan (Dr Uang Muka Penjualan / Cr Kas|Bank). */
    public function postSalesOrderCancel(SalesOrder $so, ?int $userId = null): ?Journal
    {
        $sisa = round((float) $so->dp - (float) $so->dp_terpakai, 2);
        if ($sisa <= 0) {
            return null;
        }
        $so->loadMissing('customer');

        return $this->repost([
            'no_transaksi' => $so->no_transaksi, 'tanggal' => now()->toDateString(), 'kantor' => $so->kantor,
            'jenis' => 'BATAL_DP_SO', 'source_type' => self::SRC_SALES_ORDER, 'source_id' => $so->id, 'tahap' => 'BATAL',
            'keterangan' => 'Pengembalian DP pesanan batal '.$so->no_transaksi, 'created_by' => $userId,
        ], [
            ['akun' => $this->account('uang_muka_jual'), 'debit' => $sisa, 'customer_id' => $so->customer_id, 'keterangan' => 'Uang muka '.$so->customer?->nama],
            ['akun' => $this->cashAccount($so->dp_cara_bayar ?? 'TUNAI', $so->dp_bank_id, $so->dp_e_money_id), 'kredit' => $sisa, 'keterangan' => 'Pengembalian DP'],
        ]);
    }

    /** Saldo awal piutang: Dr Piutang Usaha / Cr Ekuitas Saldo Awal. */
    public function postOpeningReceivable(Sale $s, ?int $userId = null): ?Journal
    {
        $s->loadMissing('customer');

        return $this->repost([
            'no_transaksi' => $s->no_transaksi, 'tanggal' => $s->tanggal->toDateString(), 'kantor' => $s->kantor,
            'jenis' => 'SALDO_AWAL_PIUTANG', 'source_type' => self::SRC_SALE, 'source_id' => $s->id,
            'keterangan' => 'Saldo awal piutang '.$s->customer?->nama.($s->no_faktur_ref ? ' ('.$s->no_faktur_ref.')' : ''),
            'created_by' => $userId,
        ], [
            ['akun' => $this->account('piutang_usaha'), 'debit' => (float) $s->total, 'customer_id' => $s->customer_id, 'keterangan' => 'Piutang '.$s->customer?->nama],
            ['akun' => $this->account('saldo_awal'), 'kredit' => (float) $s->total, 'keterangan' => 'Saldo awal piutang'],
        ]);
    }

    /**
     * Retur penjualan:
     *   Dr Retur Penjualan (per item)
     *       Cr Piutang Usaha (sebatas sisa piutang faktur) / Cr Kas (pengembalian uang)
     *   Dr Persediaan / Cr HPP (barang kembali ke gudang)
     */
    public function postSaleReturn(SaleReturn $r, ?int $userId = null): ?Journal
    {
        $r->loadMissing('items.item', 'customer', 'sale');
        $total = (float) $r->total;
        $potong = 0.0;
        if ($r->sale) {
            $sale = $r->sale->fresh();
            $sebelum = (float) $sale->total - (float) $sale->dp_so - (float) $sale->terbayar - ((float) $sale->retur_total - $total);
            $potong = round(max(0, min($total, $sebelum)), 2);
        }
        $lines = [
            ['akun' => $this->account('piutang_usaha'), 'kredit' => $potong, 'customer_id' => $r->customer_id, 'keterangan' => 'Retur '.$r->customer?->nama],
            ['akun' => $this->cashAccount((string) ($r->cara_refund ?: 'TUNAI'), $r->bank_id, $r->e_money_id), 'kredit' => round($total - $potong, 2), 'keterangan' => 'Pengembalian uang retur'],
        ];
        $hppById = $r->sale ? $r->sale->items()->pluck('harga_pokok_saat_jual', 'id') : collect();
        foreach ($r->items as $row) {
            $item = $row->item;
            $lines[] = ['akun' => $item?->acc_retur_jual ?: $this->account('retur_jual'), 'debit' => (float) $row->subtotal, 'item_id' => $row->item_id,
                'keterangan' => $item?->kode.' '.$item?->nama];
            if ($item && $item->tipe === 'barang') {
                $hpp = $row->sale_item_id && isset($hppById[$row->sale_item_id]) ? (float) $hppById[$row->sale_item_id] : (float) $item->harga_pokok;
                $nilai = round((float) $row->qty_base * $hpp, 2);
                $lines[] = ['akun' => $this->stockAccount($item), 'debit' => $nilai, 'item_id' => $item->id, 'keterangan' => 'Persediaan '.$item->kode];
                $lines[] = ['akun' => $this->hppAccount($item), 'kredit' => $nilai, 'item_id' => $item->id, 'keterangan' => 'HPP '.$item->kode];
            }
        }

        return $this->repost([
            'no_transaksi' => $r->no_transaksi, 'tanggal' => $r->tanggal->toDateString(), 'kantor' => $r->kantor,
            'jenis' => 'RETUR_JUAL', 'source_type' => self::SRC_SALE_RETURN, 'source_id' => $r->id,
            'keterangan' => 'Retur penjualan '.$r->no_transaksi, 'created_by' => $userId,
        ], $lines);
    }

    /**
     * Pembayaran piutang.
     *   Tunai/Transfer/E-Money : Dr Kas|Bank|E-Money / Cr Piutang Usaha
     *   BG/Cek diterima        : Dr Piutang Giro     / Cr Piutang Usaha   (tahap POSTING)
     *   BG/Cek cair            : Dr Bank             / Cr Piutang Giro    (tahap BG_CAIR)
     *   BG/Cek ditolak         : Dr Piutang Usaha    / Cr Piutang Giro    (tahap BG_TOLAK)
     */
    public function postReceivablePayment(ReceivablePayment $pay, ?int $userId = null): void
    {
        $pay->loadMissing('customer');
        $base = [
            'no_transaksi' => $pay->no_transaksi, 'kantor' => $pay->kantor,
            'source_type' => self::SRC_RECEIVABLE_PAYMENT, 'source_id' => $pay->id, 'created_by' => $userId,
        ];
        $piutang = ['akun' => $this->account('piutang_usaha'), 'customer_id' => $pay->customer_id, 'keterangan' => 'Piutang '.$pay->customer?->nama];
        $total = (float) $pay->total;

        if ($pay->cara_bayar !== 'BG_CEK') {
            $this->repost($base + [
                'tanggal' => $pay->tanggal->toDateString(), 'jenis' => 'BAYAR_PIUTANG',
                'keterangan' => 'Penerimaan piutang '.$pay->no_transaksi.' ('.$pay->cara_bayar.')',
            ], [
                ['akun' => $this->cashAccount($pay->cara_bayar, $pay->bank_id, $pay->e_money_id), 'debit' => $total, 'keterangan' => $pay->cara_bayar],
                $piutang + ['kredit' => $total],
            ]);

            return;
        }

        $giro = ['akun' => $this->account('piutang_giro'), 'customer_id' => $pay->customer_id, 'keterangan' => 'BG/Cek '.$pay->no_bg];
        $this->repost($base + [
            'tanggal' => $pay->tanggal->toDateString(), 'jenis' => 'BAYAR_PIUTANG',
            'keterangan' => 'Penerimaan BG/Cek '.$pay->no_bg.' ('.$pay->no_transaksi.')',
        ], [$giro + ['debit' => $total], $piutang + ['kredit' => $total]]);

        $this->remove(self::SRC_RECEIVABLE_PAYMENT, $pay->id, 'BG_CAIR');
        $this->remove(self::SRC_RECEIVABLE_PAYMENT, $pay->id, 'BG_TOLAK');
        $tgl = ($pay->tgl_cair ?? $pay->tanggal)->toDateString();
        if ($pay->status === 'Cair') {
            $this->post($base + ['tahap' => 'BG_CAIR', 'tanggal' => $tgl, 'jenis' => 'BG_CAIR', 'keterangan' => 'Pencairan BG/Cek '.$pay->no_bg], [
                ['akun' => $this->cashAccount('BG_CEK', $pay->bank_id), 'debit' => $total, 'keterangan' => 'Pencairan BG/Cek '.$pay->no_bg],
                $giro + ['kredit' => $total],
            ]);
        } elseif ($pay->status === 'Tolak') {
            $this->post($base + ['tahap' => 'BG_TOLAK', 'tanggal' => $tgl, 'jenis' => 'BG_TOLAK', 'keterangan' => 'BG/Cek ditolak '.$pay->no_bg], [
                $piutang + ['debit' => $total],
                $giro + ['kredit' => $total],
            ]);
        }
    }

    // ================================================================== Persediaan

    /**
     * Dokumen persediaan:
     *   Saldo Awal : Dr Persediaan        / Cr Ekuitas Saldo Awal
     *   Item Masuk : Dr Persediaan        / Cr akun lawan (pilihan form, default "Item Masuk")
     *   Item Keluar: Dr akun biaya        / Cr Persediaan (default "Item Keluar")
     *   Opname     : selisih lebih  Dr Persediaan / Cr akun selisih lebih
     *                selisih kurang Dr akun selisih kurang / Cr Persediaan
     *   Transfer   : tidak ada jurnal (akun persediaan sama, hanya pindah gudang)
     */
    public function postInventoryDocument(InventoryDocument $doc, ?int $userId = null): ?Journal
    {
        $doc->loadMissing('lines.item');
        if ($doc->tipe === 'TRANSFER') {
            $this->remove(self::SRC_INVENTORY, $doc->id);

            return null;
        }

        $lines = [];
        foreach ($doc->lines as $l) {
            $item = $l->item;
            $persediaan = ['akun' => $this->stockAccount($item), 'item_id' => $l->item_id, 'keterangan' => $item?->kode.' '.$item?->nama];
            if ($doc->tipe === 'OPNAME') {
                $selisih = (float) $l->selisih;
                $nilai = round(abs($selisih) * (float) $l->harga, 2);
                if ($selisih > 0) {
                    $lines[] = $persediaan + ['debit' => $nilai];
                    $lines[] = ['akun' => $doc->akun_kode ?: $this->account('selisih_opname_lebih'), 'kredit' => $nilai, 'keterangan' => 'Selisih lebih '.$item?->kode];
                } elseif ($selisih < 0) {
                    $lines[] = ['akun' => $doc->akun_kode ?: $this->account('selisih_opname_kurang'), 'debit' => $nilai, 'keterangan' => 'Selisih kurang '.$item?->kode];
                    $lines[] = $persediaan + ['kredit' => $nilai];
                }

                continue;
            }

            $nilai = (float) $l->total;
            if ($doc->tipe === 'KELUAR') {
                $lines[] = ['akun' => $doc->akun_kode ?: $this->account('item_keluar'), 'debit' => $nilai, 'keterangan' => 'Item keluar '.$item?->kode];
                $lines[] = $persediaan + ['kredit' => $nilai];
            } else {
                $lawan = $doc->tipe === 'SALDO_AWAL' ? $this->account('saldo_awal') : ($doc->akun_kode ?: $this->account('item_masuk'));
                $lines[] = $persediaan + ['debit' => $nilai];
                $lines[] = ['akun' => $lawan, 'kredit' => $nilai, 'keterangan' => ($doc->tipe === 'SALDO_AWAL' ? 'Saldo awal ' : 'Item masuk ').$item?->kode];
            }
        }

        $journal = $this->repost([
            'no_transaksi' => $doc->no_transaksi, 'tanggal' => $doc->tanggal->toDateString(), 'kantor' => $doc->kantor,
            'jenis' => $doc->tipe === 'SALDO_AWAL' ? 'SALDO_AWAL_ITEM' : 'ITEM_'.$doc->tipe,
            'source_type' => self::SRC_INVENTORY, 'source_id' => $doc->id,
            'keterangan' => (InventoryDocument::LABELS[$doc->tipe] ?? $doc->tipe).' '.$doc->no_transaksi.($doc->keterangan ? ' - '.$doc->keterangan : ''),
            'created_by' => $userId,
        ], $lines);

        return $journal;
    }

    // ================================================================== Saldo awal perkiraan

    /**
     * Jurnal neraca awal dari tabel account_opening_balances (satu jurnal, diposting ulang setiap disimpan).
     *
     * @param  array<int,array{account_kode:string,debit:float,kredit:float}>  $rows
     */
    public function postOpeningBalances(string $tanggal, array $rows, ?int $userId = null): ?Journal
    {
        $lines = array_map(fn ($r) => [
            'akun' => $r['account_kode'], 'debit' => (float) $r['debit'], 'kredit' => (float) $r['kredit'], 'keterangan' => 'Saldo awal',
        ], $rows);

        return DB::transaction(function () use ($tanggal, $lines, $userId) {
            $this->remove(self::SRC_OPENING_BALANCE, 1);

            return $this->post([
                'no_transaksi' => 'SA-PERKIRAAN', 'tanggal' => $tanggal, 'kantor' => 'UTM', 'jenis' => 'SALDO_AWAL',
                'source_type' => self::SRC_OPENING_BALANCE, 'source_id' => 1, 'keterangan' => 'Saldo awal perkiraan',
                'created_by' => $userId,
            ], $lines);
        });
    }
}
