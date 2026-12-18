<?php

namespace App\Services;

use App\Models\DebtPayment;
use App\Models\DebtPaymentItem;
use App\Models\Item;
use App\Models\ItemSerial;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseReturn;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchasingService
{
    public function __construct(
        private DocumentNumberService $numbers,
        private JournalPostingService $journal,
        private StockMovementService $stock,
    ) {}

    // ------------------------------------------------------------------ helpers

    private function fail(string $field, string $msg): never
    {
        throw ValidationException::withMessages([$field => $msg]);
    }

    /** "10+5+2" => 0.8379 */
    public static function discountFactor(?string $expr): float
    {
        $f = 1.0;
        foreach (preg_split('/\s*\+\s*/', trim((string) $expr), -1, PREG_SPLIT_NO_EMPTY) as $p) {
            $p = (float) str_replace(',', '.', $p);
            if ($p < 0 || $p > 100) {
                throw ValidationException::withMessages(['diskon' => "Diskon tidak valid: {$p}"]);
            }
            $f *= 1 - $p / 100;
        }

        return $f;
    }

    public function toBaseQty(Item $item, int $unitId, float $qty): float
    {
        if ($unitId === (int) $item->base_unit_id) {
            return $qty;
        }
        $konv = DB::table('item_units')->where('item_id', $item->id)->where('unit_id', $unitId)->value('konversi');
        if (! $konv) {
            $this->fail('lines', "Satuan tidak terdaftar untuk item {$item->kode}.");
        }

        return $qty * (float) $konv;
    }

    public function onHand(int $itemId, int $warehouseId): float
    {
        return $this->stock->onHand($itemId, $warehouseId);
    }

    /** Hitung baris: subtotal (diskon bertingkat), qty dasar, harga dasar. */
    public function buildLines(array $rows): array
    {
        if (empty($rows)) {
            $this->fail('lines', 'Detail item tidak boleh kosong.');
        }
        $items = Item::whereIn('id', collect($rows)->pluck('item_id'))->get()->keyBy('id');
        $out = [];
        foreach ($rows as $r) {
            $item = $items[$r['item_id']] ?? $this->fail('lines', 'Item tidak ditemukan.');
            $qty = (float) $r['qty'];
            $base = $this->toBaseQty($item, (int) $r['unit_id'], $qty);
            $sub = round($qty * (float) $r['harga'] * self::discountFactor($r['diskon'] ?? null), 2);
            $out[] = [
                'item' => $item, 'item_id' => $item->id, 'unit_id' => (int) $r['unit_id'],
                'qty' => $qty, 'qty_base' => $base, 'harga' => (float) $r['harga'],
                'diskon' => $r['diskon'] ?? null, 'subtotal' => $sub,
                'harga_base' => $base > 0 ? round($sub / $base, 4) : 0,
                'serials' => $r['serials'] ?? null,
                'ref_id' => $r['ref_id'] ?? null,
            ];
        }

        return $out;
    }

    public function totals(array $lines, array $h): array
    {
        $sub = round(array_sum(array_column($lines, 'subtotal')), 2);
        $potongan = min(round((float) ($h['potongan'] ?? 0), 2), $sub);
        $pajak = round(($sub - $potongan) * (float) ($h['pajak_persen'] ?? 0) / 100, 2);
        $biaya = round((float) ($h['biaya_lain'] ?? 0), 2);

        return [
            'subtotal' => $sub, 'potongan' => $potongan,
            'pajak_persen' => (float) ($h['pajak_persen'] ?? 0), 'pajak_nominal' => $pajak,
            'biaya_lain' => $biaya, 'total' => round($sub - $potongan + $pajak + $biaya, 2),
        ];
    }

    /** Bagi potongan faktur ke tiap baris secara proporsional (sisa pembulatan ke baris terakhir). */
    public static function allocatePotongan(array $subtotals, float $potongan): array
    {
        $sub = array_sum($subtotals);
        $out = [];
        $allocated = 0.0;
        $last = count($subtotals) - 1;
        foreach (array_values($subtotals) as $i => $s) {
            if ($potongan <= 0 || $sub <= 0) {
                $out[] = 0.0;
                continue;
            }
            $share = $i === $last ? round($potongan - $allocated, 2) : round($potongan * $s / $sub, 2);
            $allocated += $share;
            $out[] = $share;
        }

        return $out;
    }

    /** Stok item di semua gudang (HPP berlaku per item, bukan per gudang). */
    public function itemStock(int $itemId): float
    {
        return $this->stock->itemStock($itemId);
    }

    /**
     * HPP rata-rata tertimbang (Average).
     *   HPP baru = (stok_sebelum x HPP_lama + nilai) / (stok_sebelum + qty)
     * qty/nilai positif = barang masuk (pembelian, batal retur), negatif = barang keluar dengan nilai
     * tertentu (retur pembelian, batal pembelian). Item jasa/non-inventory memakai harga terakhir.
     */
    public function applyAverageCost(Item $item, float $stockBefore, float $qty, float $value): void
    {
        $item->refresh();
        $old = (float) $item->harga_pokok;
        if (in_array($item->tipe, ['non_inventory', 'jasa'], true)) {
            $new = $qty > 0 ? $value / $qty : $old;
        } else {
            $after = $stockBefore + $qty;
            if ($qty > 0 && $stockBefore <= 1e-6) {
                $new = $value / $qty;          // stok kosong/minus: HPP = harga beli ini
            } elseif ($after <= 1e-6) {
                $new = $old;                   // stok habis: pertahankan HPP terakhir
            } else {
                $new = ($stockBefore * $old + $value) / $after;
            }
        }
        $item->forceFill(['harga_pokok' => max(0, round($new, 2))])->save();
    }

    private function move(array $a): void
    {
        $this->stock->record($a);
    }

    // ------------------------------------------------------------------ PO

    public function savePO(array $d, ?int $userId = null, ?PurchaseOrder $existing = null): PurchaseOrder
    {
        return DB::transaction(function () use ($d, $userId, $existing) {
            $lines = $this->buildLines($d['lines']);
            $tot = $this->totals($lines, $d) + $this->poDownPayment($d);
            if ($tot['dp'] > $tot['total'] + 0.005) {
                $this->fail('dp', 'DP tidak boleh melebihi total pesanan.');
            }
            $kantor = $d['kantor'] ?? 'UTM';

            if ($existing) {
                $po = PurchaseOrder::lockForUpdate()->findOrFail($existing->id);
                if ($po->status !== 'Open') {
                    $this->fail('status', 'PO yang sudah diterima atau dibatalkan tidak dapat diubah.');
                }
                $po->items()->delete();
                $po->update($this->poHeader($d) + $tot + ['updated_by' => $userId]);
            } else {
                $po = PurchaseOrder::create($this->poHeader($d) + $tot + [
                    'no_transaksi' => $this->numbers->next('PO', $kantor), 'kantor' => $kantor,
                    'status' => 'Open', 'created_by' => $userId, 'updated_by' => $userId,
                ]);
            }
            foreach ($lines as $l) {
                $po->items()->create([
                    'item_id' => $l['item_id'], 'unit_id' => $l['unit_id'], 'qty' => $l['qty'], 'qty_base' => $l['qty_base'],
                    'harga' => $l['harga'], 'diskon' => $l['diskon'], 'subtotal' => $l['subtotal'],
                ]);
            }

            $this->journal->postPurchaseOrderDp($po->fresh(), $userId);

            return $po->load('items');
        });
    }

    private function poDownPayment(array $d): array
    {
        $dp = round((float) ($d['dp'] ?? 0), 2);
        if ($dp < 0) {
            $this->fail('dp', 'DP tidak valid.');
        }
        if ($dp <= 0) {
            return ['dp' => 0, 'dp_cara_bayar' => null, 'dp_bank_id' => null, 'dp_e_money_id' => null];
        }
        $cara = $d['dp_cara_bayar'] ?? 'TUNAI';
        if (! in_array($cara, ['TUNAI', 'TRANSFER', 'EMONEY'], true)) {
            $this->fail('dp_cara_bayar', 'Cara bayar DP harus Tunai, Transfer Bank, atau E-Money.');
        }

        return [
            'dp' => $dp, 'dp_cara_bayar' => $cara,
            'dp_bank_id' => $cara === 'TRANSFER' ? ($d['dp_bank_id'] ?? null) : null,
            'dp_e_money_id' => $cara === 'EMONEY' ? ($d['dp_e_money_id'] ?? null) : null,
        ];
    }

    /** Sisa DP PO yang belum dipotongkan ke faktur pembelian. */
    public function poDpRemaining(PurchaseOrder $po): float
    {
        return max(0, round((float) $po->dp - (float) $po->dp_terpakai, 2));
    }

    private function poHeader(array $d): array
    {
        return [
            'tanggal' => $d['tanggal'], 'tgl_kirim' => $d['tgl_kirim'] ?? null, 'supplier_id' => $d['supplier_id'],
            'warehouse_id' => $d['warehouse_id'], 'keterangan' => $d['keterangan'] ?? null,
        ];
    }

    public function cancelPO(PurchaseOrder $po): void
    {
        DB::transaction(function () use ($po) {
            $po = PurchaseOrder::lockForUpdate()->findOrFail($po->id);
            if (in_array($po->status, ['Sebagian', 'Selesai'], true)) {
                $this->fail('status', 'PO sudah diterima (sebagian/seluruhnya), tidak dapat dibatalkan.');
            }
            $po->update(['status' => 'Batal']);
            $this->journal->postPurchaseOrderCancel($po->fresh());
        });
    }

    public function refreshPOStatus(PurchaseOrder $po): void
    {
        if ($po->status === 'Batal') {
            return;
        }
        $items = $po->items()->get();
        $received = $items->sum(fn ($i) => (float) $i->qty_diterima_base);
        $complete = $items->every(fn ($i) => (float) $i->qty_diterima_base + 1e-6 >= (float) $i->qty_base);
        $po->update(['status' => $received <= 0 ? 'Open' : ($complete ? 'Selesai' : 'Sebagian')]);
    }

    // ------------------------------------------------------------------ Pembelian

    public function createPurchase(array $d, ?int $userId = null, ?string $forceNo = null): Purchase
    {
        return DB::transaction(function () use ($d, $userId, $forceNo) {
            $kantor = $d['kantor'] ?? 'UTM';
            $cara = $d['cara_bayar'] ?? 'TUNAI';
            $po = null;
            if (! empty($d['purchase_order_id'])) {
                $po = PurchaseOrder::lockForUpdate()->findOrFail($d['purchase_order_id']);
                if (in_array($po->status, ['Batal', 'Selesai'], true)) {
                    $this->fail('purchase_order_id', "PO berstatus {$po->status}, tidak dapat ditarik.");
                }
                if ((int) $po->supplier_id !== (int) $d['supplier_id']) {
                    $this->fail('supplier_id', 'Supplier tidak sama dengan PO.');
                }
            }

            $lines = $this->buildLines($d['lines']);
            $tot = $this->totals($lines, $d);

            // Validasi sisa PO per baris
            $poItems = $po ? $po->items()->lockForUpdate()->get()->keyBy('id') : collect();
            foreach ($lines as $l) {
                if ($l['ref_id']) {
                    $pi = $poItems[$l['ref_id']] ?? $this->fail('lines', 'Baris PO tidak valid.');
                    if ($l['qty_base'] > (float) $pi->qty_base - (float) $pi->qty_diterima_base + 1e-6) {
                        $this->fail('lines', "Jumlah melebihi sisa PO untuk item {$l['item']->kode}.");
                    }
                }
            }

            // DP PO otomatis dipotong (maks. sisa DP dan total faktur); bisa diisi manual lebih kecil.
            $dpPo = 0.0;
            if ($po) {
                $maxDp = min($this->poDpRemaining($po), $tot['total']);
                $dpPo = array_key_exists('dp_po', $d) && $d['dp_po'] !== null && $d['dp_po'] !== ''
                    ? round((float) $d['dp_po'], 2) : $maxDp;
                if ($dpPo < 0 || $dpPo > $maxDp + 0.005) {
                    $this->fail('dp_po', 'Potongan DP melebihi sisa DP pesanan.');
                }
            }
            $tagihan = round($tot['total'] - $dpPo, 2);

            $bayar = $cara === 'KREDIT' ? 0.0 : round((float) ($d['bayar'] ?? $tagihan), 2);
            if ($bayar < 0 || $bayar > $tagihan + 0.005) {
                $this->fail('bayar', 'Jumlah bayar tidak valid.');
            }
            $tempo = (int) ($d['tempo_hari'] ?? 0);

            $purchase = Purchase::create([
                'no_transaksi' => $forceNo ?: $this->numbers->next('BL', $kantor),
                'tanggal' => $d['tanggal'], 'supplier_id' => $d['supplier_id'], 'warehouse_id' => $d['warehouse_id'],
                'purchase_order_id' => $po?->id, 'kantor' => $kantor, 'keterangan' => $d['keterangan'] ?? null,
                'tempo_hari' => $tempo, 'cara_bayar' => $cara, 'bayar' => $bayar,
                'jatuh_tempo' => $bayar < $tagihan ? \Illuminate\Support\Carbon::parse($d['tanggal'])->addDays($tempo) : null,
                'dp_po' => $dpPo, 'sisa_hutang' => $tagihan, 'status_bayar' => 'Hutang',
                'created_by' => $userId, 'updated_by' => $userId,
            ] + $tot);

            if ($po && $dpPo > 0) {
                PurchaseOrder::whereKey($po->id)->increment('dp_terpakai', $dpPo);
            }

            $shares = self::allocatePotongan(array_column($lines, 'subtotal'), $tot['potongan']);
            foreach ($lines as $idx => $l) {
                $item = $l['item'];
                $serials = null;
                if ($item->is_serial) {
                    $serials = array_values(array_filter(array_map('trim', (array) $l['serials'])));
                    if (count($serials) !== (int) round($l['qty_base']) || count(array_unique($serials)) !== count($serials)) {
                        $this->fail('lines', "Nomor serial item {$item->kode} harus unik dan berjumlah {$l['qty_base']}.");
                    }
                    if (ItemSerial::where('item_id', $item->id)->whereIn('serial_number', $serials)->exists()) {
                        $this->fail('lines', "Ada nomor serial item {$item->kode} yang sudah terdaftar.");
                    }
                    foreach ($serials as $s) {
                        ItemSerial::forceCreate(['item_id' => $item->id, 'serial_number' => $s, 'warehouse_id' => $d['warehouse_id'], 'status' => 'available']);
                    }
                }

                $purchase->items()->create([
                    'purchase_order_item_id' => $l['ref_id'], 'item_id' => $item->id, 'unit_id' => $l['unit_id'],
                    'qty' => $l['qty'], 'qty_base' => $l['qty_base'], 'harga' => $l['harga'], 'diskon' => $l['diskon'],
                    'subtotal' => $l['subtotal'], 'harga_base' => $l['harga_base'], 'serials' => $serials,
                ]);

                if ($l['qty_base'] > 0) {
                    $this->applyAverageCost($item, $this->itemStock($item->id), $l['qty_base'], $l['subtotal'] - $shares[$idx]);
                }
                $this->move([
                    'item_id' => $item->id, 'warehouse_id' => $d['warehouse_id'], 'no_transaksi' => $purchase->no_transaksi,
                    'kantor' => $kantor, 'tanggal' => $d['tanggal'], 'tipe' => 'BELI', 'keterangan' => $d['keterangan'] ?? null,
                    'qty_masuk' => $l['qty_base'], 'relasi_nama' => $purchase->supplier?->nama,
                ]);
                if ($l['ref_id']) {
                    PurchaseOrderItem::whereKey($l['ref_id'])->increment('qty_diterima_base', $l['qty_base']);
                }
            }
            if ($po) {
                $this->refreshPOStatus($po->fresh());
            }

            if ($bayar > 0) {
                $this->makePayment([
                    'tanggal' => $d['tanggal'], 'supplier_id' => $d['supplier_id'], 'cara_bayar' => $cara,
                    'bank_id' => $d['bank_id'] ?? null, 'e_money_id' => $d['e_money_id'] ?? null, 'no_bg' => $d['no_bg'] ?? null,
                    'tgl_jatuh_tempo_bg' => $d['tgl_jatuh_tempo_bg'] ?? null, 'kantor' => $kantor,
                    'keterangan' => 'Pembayaran faktur '.$purchase->no_transaksi, 'source_purchase_id' => $purchase->id,
                    'allocations' => [['purchase_id' => $purchase->id, 'jumlah' => $bayar]],
                ], $userId);
            }
            $this->recalc([$purchase->id]);
            $this->journal->postPurchase($purchase->fresh(), $userId);

            return $purchase->fresh(['items', 'supplier']);
        });
    }

    public function updatePurchase(Purchase $purchase, array $d, ?int $userId = null): Purchase
    {
        return DB::transaction(function () use ($purchase, $d, $userId) {
            $no = $purchase->no_transaksi;
            $this->deletePurchase($purchase);

            return $this->createPurchase($d, $userId, $no);
        });
    }

    public function deletePurchase(Purchase $purchase): void
    {
        DB::transaction(function () use ($purchase) {
            $purchase = Purchase::lockForUpdate()->findOrFail($purchase->id);
            if ($purchase->returns()->exists()) {
                $this->fail('purchase', 'Faktur sudah memiliki retur pembelian.');
            }
            $manual = DebtPaymentItem::where('purchase_id', $purchase->id)
                ->whereHas('payment', fn ($q) => $q->whereNull('source_purchase_id'))->exists();
            if ($manual) {
                $this->fail('purchase', 'Faktur sudah memiliki pembayaran hutang; hapus pembayarannya terlebih dahulu.');
            }

            $items = $purchase->items()->with('item')->get();
            $shares = self::allocatePotongan($items->map(fn ($i) => (float) $i->subtotal)->all(), (float) $purchase->potongan);
            $removed = [];
            foreach ($items as $idx => $it) {
                if ($this->onHand($it->item_id, $purchase->warehouse_id) - (float) $it->qty_base < -1e-6) {
                    $this->fail('purchase', 'Stok tidak mencukupi untuk membatalkan faktur (barang sudah keluar).');
                }
                // balik HPP average: keluarkan nilai pembelian ini dari rata-rata
                $before = $this->itemStock($it->item_id) - ($removed[$it->item_id] ?? 0);
                $this->applyAverageCost($it->item, $before, -(float) $it->qty_base, -((float) $it->subtotal - $shares[$idx]));
                $removed[$it->item_id] = ($removed[$it->item_id] ?? 0) + (float) $it->qty_base;
                if ($it->serials) {
                    ItemSerial::where('item_id', $it->item_id)->whereIn('serial_number', $it->serials)->delete();
                }
                if ($it->purchase_order_item_id) {
                    PurchaseOrderItem::whereKey($it->purchase_order_item_id)->decrement('qty_diterima_base', $it->qty_base);
                }
            }
            $this->stock->removeTransaction($purchase->no_transaksi, 'BELI');
            DebtPayment::where('source_purchase_id', $purchase->id)->get()->each(function ($p) {
                $this->journal->remove(JournalPostingService::SRC_DEBT_PAYMENT, $p->id);
                $p->delete();
            });
            $this->journal->remove(JournalPostingService::SRC_PURCHASE, $purchase->id);
            $po = $purchase->purchaseOrder;
            if ($po && (float) $purchase->dp_po > 0) {
                PurchaseOrder::whereKey($po->id)->decrement('dp_terpakai', (float) $purchase->dp_po);
            }
            $purchase->delete();
            if ($po) {
                $this->refreshPOStatus($po->fresh());
            }
        });
    }

    // ------------------------------------------------------------------ Retur

    public function createReturn(array $d, ?int $userId = null, ?string $forceNo = null): PurchaseReturn
    {
        return DB::transaction(function () use ($d, $userId, $forceNo) {
            $kantor = $d['kantor'] ?? 'UTM';
            $purchase = null;
            if (! empty($d['purchase_id'])) {
                $purchase = Purchase::lockForUpdate()->findOrFail($d['purchase_id']);
                if ((int) $purchase->supplier_id !== (int) $d['supplier_id']) {
                    $this->fail('supplier_id', 'Supplier tidak sama dengan faktur.');
                }
                if ($purchase->is_saldo_awal) {
                    $this->fail('purchase_id', 'Faktur saldo awal hutang tidak memiliki barang untuk diretur.');
                }
            }
            $lines = $this->buildLines($d['lines']);
            $tot = $this->totals($lines, $d);
            $total = round($tot['subtotal'] - $tot['potongan'] + $tot['pajak_nominal'] + $tot['biaya_lain'], 2);
            $shares = self::allocatePotongan(array_column($lines, 'subtotal'), $tot['potongan']);

            // Cara pengembalian: potong hutang faktur (sisa yang melebihi hutang -> kas masuk), atau kas/bank masuk penuh.
            $cara = $d['cara_pengembalian'] ?? 'HUTANG';
            if (! in_array($cara, ['HUTANG', 'TUNAI', 'TRANSFER'], true)) {
                $this->fail('cara_pengembalian', 'Cara pengembalian tidak valid.');
            }
            if ($cara === 'HUTANG' && ! $purchase) {
                $cara = 'TUNAI'; // retur bebas tanpa faktur: tidak ada hutang yang dipotong
            }
            $potong = $cara === 'HUTANG' ? min($total, $this->allocatable($purchase)) : 0.0;
            $kasMasuk = round($total - $potong, 2);

            $ret = PurchaseReturn::create([
                'no_transaksi' => $forceNo ?: $this->numbers->next('RB', $kantor), 'tanggal' => $d['tanggal'],
                'supplier_id' => $d['supplier_id'], 'warehouse_id' => $d['warehouse_id'], 'purchase_id' => $purchase?->id,
                'kantor' => $kantor, 'keterangan' => $d['keterangan'] ?? null, 'total' => $total,
                'cara_pengembalian' => $cara, 'bank_id' => $cara === 'TRANSFER' ? ($d['bank_id'] ?? null) : null,
                'potong_hutang' => $potong, 'kas_masuk' => $kasMasuk,
                'potongan' => $tot['potongan'], 'pajak_persen' => $tot['pajak_persen'], 'pajak_nominal' => $tot['pajak_nominal'], 'biaya_lain' => $tot['biaya_lain'],
                'created_by' => $userId, 'updated_by' => $userId,
            ]);

            foreach ($lines as $li => $l) {
                $item = $l['item'];
                $pi = null;
                if ($l['ref_id']) {
                    $pi = PurchaseItem::lockForUpdate()->where('purchase_id', $purchase?->id)->find($l['ref_id'])
                        ?? $this->fail('lines', 'Baris faktur tidak valid.');
                    if ($l['qty_base'] > (float) $pi->qty_base - (float) $pi->qty_retur_base + 1e-6) {
                        $this->fail('lines', "Jumlah retur melebihi sisa yang dapat diretur untuk {$item->kode}.");
                    }
                    $pi->increment('qty_retur_base', $l['qty_base']);
                }
                if ($this->onHand($item->id, (int) $d['warehouse_id']) < $l['qty_base'] - 1e-6) {
                    $this->fail('lines', "Stok {$item->kode} tidak mencukupi untuk diretur.");
                }
                $this->applyAverageCost($item, $this->itemStock($item->id), -$l['qty_base'], -($l['subtotal'] - $shares[$li]));

                $serials = null;
                if ($item->is_serial) {
                    $serials = array_values(array_unique(array_filter(array_map('trim', (array) $l['serials']))));
                    if (count($serials) !== (int) round($l['qty_base'])) {
                        $this->fail('lines', "Pilih {$l['qty_base']} nomor serial untuk {$item->kode}.");
                    }
                    if (isset($pi) && $l['ref_id'] && $pi->serials && array_diff($serials, $pi->serials)) {
                        $this->fail('lines', "Nomor serial {$item->kode} yang diretur harus berasal dari faktur tersebut.");
                    }
                    $available = ItemSerial::where('item_id', $item->id)->whereIn('serial_number', $serials)
                        ->where('warehouse_id', $d['warehouse_id'])->where('status', 'available')->count();
                    if ($available !== count($serials)) {
                        $this->fail('lines', "Ada nomor serial {$item->kode} yang tidak tersedia di gudang ini (sudah terjual/diretur).");
                    }
                    ItemSerial::where('item_id', $item->id)->whereIn('serial_number', $serials)->update(['status' => 'returned']);
                }
                $ret->items()->create([
                    'purchase_item_id' => $l['ref_id'], 'item_id' => $item->id, 'unit_id' => $l['unit_id'], 'qty' => $l['qty'],
                    'qty_base' => $l['qty_base'], 'harga' => $l['harga'], 'diskon' => $l['diskon'], 'subtotal' => $l['subtotal'],
                    'serials' => $serials,
                ]);
                $this->move([
                    'item_id' => $item->id, 'warehouse_id' => $d['warehouse_id'], 'no_transaksi' => $ret->no_transaksi,
                    'kantor' => $kantor, 'tanggal' => $d['tanggal'], 'tipe' => 'RETUR_BELI', 'keterangan' => $d['keterangan'] ?? null,
                    'qty_keluar' => $l['qty_base'], 'relasi_nama' => $ret->supplier?->nama,
                ]);
            }
            if ($purchase) {
                $this->recalc([$purchase->id]);
            }
            $this->journal->postPurchaseReturn($ret->fresh(), $userId);

            return $ret->fresh(['items']);
        });
    }

    public function updateReturn(PurchaseReturn $ret, array $d, ?int $userId = null): PurchaseReturn
    {
        return DB::transaction(function () use ($ret, $d, $userId) {
            $no = $ret->no_transaksi;
            $this->deleteReturn($ret);

            return $this->createReturn($d, $userId, $no);
        });
    }

    public function deleteReturn(PurchaseReturn $ret): void
    {
        DB::transaction(function () use ($ret) {
            $ret = PurchaseReturn::lockForUpdate()->findOrFail($ret->id);
            $added = [];
            $retItems = $ret->items()->with('item')->get();
            $shares = self::allocatePotongan($retItems->map(fn ($r) => (float) $r->subtotal)->all(), (float) $ret->potongan);
            foreach ($retItems->values() as $ri => $it) {
                $before = $this->itemStock($it->item_id) + ($added[$it->item_id] ?? 0);
                $this->applyAverageCost($it->item, $before, (float) $it->qty_base, (float) $it->subtotal - $shares[$ri]);
                $added[$it->item_id] = ($added[$it->item_id] ?? 0) + (float) $it->qty_base;
                if ($it->purchase_item_id) {
                    PurchaseItem::whereKey($it->purchase_item_id)->decrement('qty_retur_base', $it->qty_base);
                }
                if ($it->serials) {
                    ItemSerial::where('item_id', $it->item_id)->whereIn('serial_number', $it->serials)->update(['status' => 'available']);
                }
            }
            $this->stock->removeTransaction($ret->no_transaksi, 'RETUR_BELI');
            $this->journal->remove(JournalPostingService::SRC_PURCHASE_RETURN, $ret->id);
            $pid = $ret->purchase_id;
            $ret->delete();
            if ($pid) {
                $this->recalc([$pid]);
            }
        });
    }

    // ------------------------------------------------------------------ Saldo Awal Hutang

    /** Simpan (baru/ubah) faktur saldo awal hutang: tanpa barang, langsung menjadi hutang supplier. */
    public function saveOpeningDebt(array $d, ?int $userId = null, ?Purchase $existing = null): Purchase
    {
        return DB::transaction(function () use ($d, $userId, $existing) {
            $total = round((float) $d['total'], 2);
            if ($total <= 0) {
                $this->fail('total', 'Jumlah saldo awal hutang harus lebih dari 0.');
            }
            $kantor = $d['kantor'] ?? 'UTM';
            $attrs = [
                'tanggal' => $d['tanggal'], 'supplier_id' => $d['supplier_id'],
                'warehouse_id' => $d['warehouse_id'] ?? \App\Models\Warehouse::orderBy('id')->value('id'),
                'jatuh_tempo' => $d['jatuh_tempo'] ?? null, 'no_faktur_supplier' => $d['no_faktur_supplier'] ?? null,
                'keterangan' => $d['keterangan'] ?? null, 'subtotal' => $total, 'total' => $total,
                'cara_bayar' => 'KREDIT', 'bayar' => 0, 'updated_by' => $userId,
            ];

            if ($existing) {
                $p = Purchase::lockForUpdate()->findOrFail($existing->id);
                if (! $p->is_saldo_awal) {
                    $this->fail('purchase', 'Bukan faktur saldo awal hutang.');
                }
                $paid = (float) DebtPaymentItem::where('purchase_id', $p->id)->sum('jumlah');
                if ($total + 0.005 < $paid) {
                    $this->fail('total', 'Jumlah tidak boleh lebih kecil dari yang sudah dibayar ('.number_format($paid, 2, ',', '.').').');
                }
                if ((int) $p->supplier_id !== (int) $d['supplier_id'] && $paid > 0) {
                    $this->fail('supplier_id', 'Supplier tidak dapat diubah karena sudah ada pembayaran.');
                }
                $p->update($attrs);
            } else {
                $p = Purchase::create($attrs + [
                    'no_transaksi' => $this->numbers->next('SH', $kantor), 'kantor' => $kantor, 'is_saldo_awal' => true,
                    'sisa_hutang' => $total, 'status_bayar' => 'Hutang', 'created_by' => $userId,
                ]);
            }
            $this->recalc([$p->id]);
            $this->journal->postPurchase($p->fresh(), $userId);

            return $p->fresh();
        });
    }

    public function deleteOpeningDebt(Purchase $p): void
    {
        DB::transaction(function () use ($p) {
            $p = Purchase::lockForUpdate()->findOrFail($p->id);
            if (! $p->is_saldo_awal) {
                $this->fail('purchase', 'Bukan faktur saldo awal hutang.');
            }
            if (DebtPaymentItem::where('purchase_id', $p->id)->exists()) {
                $this->fail('purchase', 'Saldo awal hutang sudah memiliki pembayaran; hapus pembayarannya terlebih dahulu.');
            }
            $this->journal->remove(JournalPostingService::SRC_PURCHASE, $p->id);
            $p->delete();
        });
    }

    // ------------------------------------------------------------------ Hutang

    /** Sisa yang masih boleh dialokasikan (belum termasuk BG Pending). */
    public function allocatable(Purchase $p): float
    {
        $pending = (float) DebtPaymentItem::where('purchase_id', $p->id)
            ->whereHas('payment', fn ($q) => $q->where('status', 'Pending'))->sum('jumlah');

        return max(0, round((float) $p->total - (float) $p->dp_po - (float) $p->retur_total - (float) $p->terbayar - $pending, 2));
    }

    public function makePayment(array $d, ?int $userId = null, ?string $forceNo = null): DebtPayment
    {
        return DB::transaction(function () use ($d, $userId, $forceNo) {
            $cara = $d['cara_bayar'];
            if (! in_array($cara, ['TUNAI', 'TRANSFER', 'EMONEY', 'BG_CEK'], true)) {
                $this->fail('cara_bayar', 'Cara bayar tidak valid.');
            }
            if ($cara === 'BG_CEK' && empty($d['no_bg'])) {
                $this->fail('no_bg', 'Nomor BG/Cek wajib diisi.');
            }
            $kantor = $d['kantor'] ?? 'UTM';
            $total = 0.0;
            $alloc = [];
            foreach ($d['allocations'] as $a) {
                $jumlah = round((float) $a['jumlah'], 2);
                if ($jumlah <= 0) {
                    continue;
                }
                $p = Purchase::lockForUpdate()->findOrFail($a['purchase_id']);
                if ((int) $p->supplier_id !== (int) $d['supplier_id']) {
                    $this->fail('allocations', "Faktur {$p->no_transaksi} bukan milik supplier ini.");
                }
                if (empty($d['source_purchase_id']) && $jumlah > $this->allocatable($p) + 0.005) {
                    $this->fail('allocations', "Pembayaran faktur {$p->no_transaksi} melebihi sisa hutang.");
                }
                $alloc[] = [$p->id, $jumlah];
                $total += $jumlah;
            }
            if (! $alloc) {
                $this->fail('allocations', 'Tidak ada faktur yang dibayar.');
            }

            $pay = DebtPayment::create([
                'no_transaksi' => $forceNo ?: $this->numbers->next('BH', $kantor), 'tanggal' => $d['tanggal'],
                'supplier_id' => $d['supplier_id'], 'cara_bayar' => $cara, 'bank_id' => $d['bank_id'] ?? null,
                'e_money_id' => $d['e_money_id'] ?? null, 'no_bg' => $d['no_bg'] ?? null,
                'tgl_jatuh_tempo_bg' => $d['tgl_jatuh_tempo_bg'] ?? null,
                'status' => $cara === 'BG_CEK' ? 'Pending' : 'Cair', 'tgl_cair' => $cara === 'BG_CEK' ? null : $d['tanggal'],
                'total' => $total, 'keterangan' => $d['keterangan'] ?? null, 'kantor' => $kantor,
                'source_purchase_id' => $d['source_purchase_id'] ?? null, 'created_by' => $userId, 'updated_by' => $userId,
            ]);
            foreach ($alloc as [$pid, $jumlah]) {
                $pay->items()->create(['purchase_id' => $pid, 'jumlah' => $jumlah]);
            }
            $this->recalc(array_column($alloc, 0));
            $this->journal->postDebtPayment($pay->fresh(), $userId);

            return $pay->fresh('items');
        });
    }

    public function updatePayment(DebtPayment $pay, array $d, ?int $userId = null): DebtPayment
    {
        return DB::transaction(function () use ($pay, $d, $userId) {
            $no = $pay->no_transaksi;
            $this->deletePayment($pay);

            return $this->makePayment($d, $userId, $no);
        });
    }

    public function deletePayment(DebtPayment $pay): void
    {
        DB::transaction(function () use ($pay) {
            $pay = DebtPayment::lockForUpdate()->findOrFail($pay->id);
            $ids = $pay->items()->pluck('purchase_id')->all();
            $this->journal->remove(JournalPostingService::SRC_DEBT_PAYMENT, $pay->id);
            $pay->delete();
            $this->recalc($ids);
        });
    }

    /** Pending -> Cair | Tolak. Hutang berkurang hanya saat Cair. */
    public function setBgStatus(DebtPayment $pay, string $status, ?string $tanggal = null, ?int $userId = null): DebtPayment
    {
        return DB::transaction(function () use ($pay, $status, $tanggal, $userId) {
            $pay = DebtPayment::lockForUpdate()->findOrFail($pay->id);
            if ($pay->cara_bayar !== 'BG_CEK') {
                $this->fail('status', 'Hanya pembayaran BG/Cek yang memiliki status pencairan.');
            }
            if (! in_array($status, ['Cair', 'Tolak', 'Batal'], true)) {
                $this->fail('status', 'Status tidak valid.');
            }
            if ($pay->status !== 'Pending') {
                $this->fail('status', "BG/Cek sudah berstatus {$pay->status} dan tidak dapat diubah lagi.");
            }
            $pay->update(['status' => $status, 'tgl_cair' => $tanggal ?: now()->toDateString(), 'updated_by' => $userId]);
            $this->recalc($pay->items()->pluck('purchase_id')->all());
            $this->journal->postDebtPayment($pay->fresh(), $userId);

            return $pay->fresh();
        });
    }

    public function recalc(array $purchaseIds): void
    {
        foreach (array_unique($purchaseIds) as $id) {
            $p = Purchase::find($id);
            if (! $p) {
                continue;
            }
            $retur = (float) PurchaseReturn::where('purchase_id', $id)->sum('potong_hutang');
            $cair = (float) DebtPaymentItem::where('purchase_id', $id)
                ->whereHas('payment', fn ($q) => $q->where('status', 'Cair'))->sum('jumlah');
            $sisa = max(0, round((float) $p->total - (float) $p->dp_po - $retur - $cair, 2));
            $p->update(['retur_total' => $retur, 'terbayar' => $cair, 'sisa_hutang' => $sisa, 'status_bayar' => $sisa > 0 ? 'Hutang' : 'Lunas']);
        }
    }
}
