<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerPointTransaction;
use App\Models\Item;
use App\Models\ItemSerial;
use App\Models\PointSetting;
use App\Models\ReceivablePayment;
use App\Models\ReceivablePaymentItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\StockMovement;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalesService
{
    public function __construct(
        private readonly DocumentNumberService $numbers,
        private readonly ItemPricingService $pricing,
    ) {}

    private function fail(string $field, string $msg): never
    {
        throw ValidationException::withMessages([$field => $msg]);
    }

    public function onHand(int $itemId, int $warehouseId): float
    {
        $item = Item::find($itemId);
        $hasSaldoAwal = StockMovement::where('item_id', $itemId)
            ->where('warehouse_id', $warehouseId)
            ->where('tipe', 'SALDO_AWAL')
            ->exists();

        $baseline = (! $hasSaldoAwal && $item && (int) $item->warehouse_id === $warehouseId)
            ? (float) $item->stok_awal
            : 0.0;

        $netMovements = (float) StockMovement::where('item_id', $itemId)
            ->where('warehouse_id', $warehouseId)
            ->selectRaw('COALESCE(SUM(qty_masuk), 0) - COALESCE(SUM(qty_keluar), 0) as s')
            ->value('s');

        return round($baseline + $netMovements, 4);
    }

    public function buildLines(array $rows): array
    {
        if (empty($rows)) {
            $this->fail('lines', 'Detail item tidak boleh kosong.');
        }

        $items = Item::with(['unitConversions', 'assemblyComponents'])
            ->whereIn('id', collect($rows)->pluck('item_id'))
            ->get()
            ->keyBy('id');

        $out = [];
        foreach ($rows as $r) {
            $item = $items[$r['item_id']] ?? $this->fail('lines', 'Item tidak ditemukan.');
            $qty = (float) $r['qty'];
            $unitId = (int) $r['unit_id'];
            $qtyBase = $this->pricing->convertToBaseQty($item, $unitId, $qty);
            $harga = (float) $r['harga'];
            $gross = $qty * $harga;
            $calc = $this->pricing->calculateTieredDiscount($gross, $r['diskon'] ?? null);

            $out[] = [
                'item' => $item,
                'item_id' => $item->id,
                'unit_id' => $unitId,
                'qty' => $qty,
                'qty_base' => $qtyBase,
                'harga' => $harga,
                'diskon' => $r['diskon'] ?? null,
                'subtotal' => $calc['net_amount'],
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
        $pajakPersen = (float) ($h['pajak_persen'] ?? 0);
        $pajakNominal = round(($sub - $potongan) * $pajakPersen / 100, 2);
        $biayaLain = round((float) ($h['biaya_lain'] ?? 0), 2);

        return [
            'subtotal' => $sub,
            'potongan' => $potongan,
            'pajak_persen' => $pajakPersen,
            'pajak_nominal' => $pajakNominal,
            'biaya_lain' => $biayaLain,
            'total' => round($sub - $potongan + $pajakNominal + $biayaLain, 2),
        ];
    }

    private function move(array $attrs): void
    {
        StockMovement::forceCreate($attrs + ['qty_masuk' => 0, 'qty_keluar' => 0]);
    }

    // ------------------------------------------------------------------ Pesanan Penjualan (SO)

    public function saveSO(array $d, ?int $userId = null, ?SalesOrder $existing = null): SalesOrder
    {
        return DB::transaction(function () use ($d, $userId, $existing) {
            $lines = $this->buildLines($d['lines']);
            $tot = $this->totals($lines, $d);
            $kantor = $d['kantor'] ?? 'UTM';

            if ($existing) {
                $so = SalesOrder::lockForUpdate()->findOrFail($existing->id);
                if ($so->status !== 'Open') {
                    $this->fail('status', 'SO yang sudah diproses atau dibatalkan tidak dapat diubah.');
                }
                $so->items()->delete();
                $so->update([
                    'tanggal' => $d['tanggal'],
                    'tgl_kirim' => $d['tgl_kirim'] ?? null,
                    'customer_id' => $d['customer_id'],
                    'salesperson_id' => $d['salesperson_id'] ?? null,
                    'warehouse_id' => $d['warehouse_id'],
                    'keterangan' => $d['keterangan'] ?? null,
                    'updated_by' => $userId,
                ] + $tot);
            } else {
                $so = SalesOrder::create([
                    'no_transaksi' => $this->numbers->next('SO', $kantor),
                    'tanggal' => $d['tanggal'],
                    'tgl_kirim' => $d['tgl_kirim'] ?? null,
                    'customer_id' => $d['customer_id'],
                    'salesperson_id' => $d['salesperson_id'] ?? null,
                    'warehouse_id' => $d['warehouse_id'],
                    'kantor' => $kantor,
                    'keterangan' => $d['keterangan'] ?? null,
                    'status' => 'Open',
                    'created_by' => $userId,
                    'updated_by' => $userId,
                ] + $tot);
            }

            foreach ($lines as $l) {
                $so->items()->create([
                    'item_id' => $l['item_id'],
                    'unit_id' => $l['unit_id'],
                    'qty' => $l['qty'],
                    'qty_base' => $l['qty_base'],
                    'harga' => $l['harga'],
                    'diskon' => $l['diskon'],
                    'subtotal' => $l['subtotal'],
                ]);
            }

            return $so->load('items');
        });
    }

    public function cancelSO(SalesOrder $so): void
    {
        DB::transaction(function () use ($so) {
            $so = SalesOrder::lockForUpdate()->findOrFail($so->id);
            if (in_array($so->status, ['Sebagian', 'Selesai'], true)) {
                $this->fail('status', 'SO sudah dikirim (sebagian/seluruhnya), tidak dapat dibatalkan.');
            }
            $so->update(['status' => 'Batal']);
        });
    }

    public function refreshSOStatus(SalesOrder $so): void
    {
        if ($so->status === 'Batal') {
            return;
        }
        $items = $so->items()->get();
        $delivered = $items->sum(fn ($i) => (float) $i->qty_terkirim_base);
        $complete = $items->every(fn ($i) => (float) $i->qty_terkirim_base + 1e-6 >= (float) $i->qty_base);
        $so->update(['status' => $delivered <= 0 ? 'Open' : ($complete ? 'Selesai' : 'Sebagian')]);
    }

    // ------------------------------------------------------------------ Penjualan (Back Office & Kasir POS)

    public function createSale(array $d, ?int $userId = null, ?string $forceNo = null): Sale
    {
        return DB::transaction(function () use ($d, $userId, $forceNo) {
            $kantor = $d['kantor'] ?? 'UTM';
            $channel = strtoupper((string) ($d['channel'] ?? 'BACKOFFICE')) === 'KASIR' ? 'KASIR' : 'BACKOFFICE';
            $prefix = $channel === 'KASIR' ? 'KSR' : 'JL';
            $cara = $d['cara_bayar'] ?? 'TUNAI';

            $so = null;
            if (! empty($d['sales_order_id'])) {
                $so = SalesOrder::lockForUpdate()->findOrFail($d['sales_order_id']);
                if (in_array($so->status, ['Batal', 'Selesai'], true)) {
                    $this->fail('sales_order_id', "SO berstatus {$so->status}, tidak dapat ditarik.");
                }
                if ((int) $so->customer_id !== (int) $d['customer_id']) {
                    $this->fail('customer_id', 'Pelanggan tidak sama dengan SO.');
                }
            }

            $lines = $this->buildLines($d['lines']);
            $tot = $this->totals($lines, $d);

            $soItems = $so ? $so->items()->lockForUpdate()->get()->keyBy('id') : collect();
            foreach ($lines as $l) {
                if ($l['ref_id']) {
                    $si = $soItems[$l['ref_id']] ?? $this->fail('lines', 'Baris SO tidak valid.');
                    if ($l['qty_base'] > (float) $si->qty_base - (float) $si->qty_terkirim_base + 1e-6) {
                        $this->fail('lines', "Jumlah melebihi sisa SO untuk item {$l['item']->kode}.");
                    }
                }
            }

            $bayarInput = $cara === 'KREDIT' ? 0.0 : round((float) ($d['bayar'] ?? $tot['total']), 2);
            if ($bayarInput < 0) {
                $this->fail('bayar', 'Jumlah bayar tidak valid.');
            }
            if ($cara !== 'TUNAI' && $bayarInput > $tot['total'] + 0.005) {
                $this->fail('bayar', 'Jumlah bayar non-tunai tidak boleh melebihi total tagihan.');
            }
            if ($cara === 'TUNAI' && $channel === 'KASIR' && $bayarInput + 0.005 < $tot['total']) {
                $this->fail('bayar', 'Pembayaran tunai kasir kurang dari total tagihan.');
            }

            $allocatedPayment = min($bayarInput, $tot['total']);
            $kembalian = $cara === 'TUNAI' ? max(0.0, round($bayarInput - $tot['total'], 2)) : 0.0;
            $tempo = (int) ($d['tempo_hari'] ?? 0);

            $sale = Sale::create([
                'no_transaksi' => $forceNo ?: $this->numbers->next($prefix, $kantor),
                'tanggal' => $d['tanggal'],
                'channel' => $channel,
                'customer_id' => $d['customer_id'],
                'salesperson_id' => $d['salesperson_id'] ?? null,
                'warehouse_id' => $d['warehouse_id'],
                'sales_order_id' => $so?->id,
                'kantor' => $kantor,
                'no_faktur_pajak' => $d['no_faktur_pajak'] ?? null,
                'keterangan' => $d['keterangan'] ?? null,
                'tempo_hari' => $tempo,
                'cara_bayar' => $cara,
                'bayar' => $bayarInput,
                'kembalian' => $kembalian,
                'jatuh_tempo' => $allocatedPayment < $tot['total'] ? Carbon::parse($d['tanggal'])->addDays($tempo) : null,
                'sisa_piutang' => $tot['total'],
                'status_bayar' => 'Piutang',
                'komputer' => $d['komputer'] ?? gethostname(),
                'created_by' => $userId,
                'updated_by' => $userId,
            ] + $tot);

            $customerName = $sale->customer?->nama;
            $pointEligibleAmount = 0.0;

            foreach ($lines as $l) {
                $item = $l['item'];
                $serials = null;

                if ($item->is_serial) {
                    $serials = array_values(array_filter(array_map('trim', (array) $l['serials'])));
                    if (count($serials) !== (int) round($l['qty_base']) || count(array_unique($serials)) !== count($serials)) {
                        $this->fail('lines', "Nomor serial item {$item->kode} harus unik dan berjumlah {$l['qty_base']}.");
                    }
                    $availableCount = ItemSerial::where('item_id', $item->id)
                        ->whereIn('serial_number', $serials)
                        ->where('status', 'available')
                        ->count();
                    if ($availableCount !== count($serials)) {
                        $this->fail('lines', "Ada nomor serial item {$item->kode} yang tidak tersedia/sudah terjual.");
                    }
                    ItemSerial::where('item_id', $item->id)
                        ->whereIn('serial_number', $serials)
                        ->update(['status' => 'sold']);
                }

                // Cek & potong stok
                if ($item->tipe === 'barang') {
                    if ($this->onHand($item->id, (int) $d['warehouse_id']) + 1e-6 < $l['qty_base']) {
                        $this->fail('lines', "Stok item {$item->kode} di gudang tidak mencukupi.");
                    }
                    $this->move([
                        'item_id' => $item->id,
                        'warehouse_id' => $d['warehouse_id'],
                        'no_transaksi' => $sale->no_transaksi,
                        'kantor' => $kantor,
                        'tanggal' => $d['tanggal'],
                        'tipe' => 'JUAL',
                        'keterangan' => $d['keterangan'] ?? null,
                        'qty_keluar' => $l['qty_base'],
                        'relasi_nama' => $customerName,
                    ]);
                } elseif ($item->tipe === 'rakitan') {
                    foreach ($item->assemblyComponents as $comp) {
                        $needed = round($l['qty_base'] * (float) $comp->qty, 4);
                        if ($this->onHand($comp->component_item_id, (int) $d['warehouse_id']) + 1e-6 < $needed) {
                            $this->fail('lines', "Stok komponen rakitan untuk {$item->kode} tidak mencukupi.");
                        }
                        $this->move([
                            'item_id' => $comp->component_item_id,
                            'warehouse_id' => $d['warehouse_id'],
                            'no_transaksi' => $sale->no_transaksi,
                            'kantor' => $kantor,
                            'tanggal' => $d['tanggal'],
                            'tipe' => 'JUAL',
                            'keterangan' => "Rakitan {$item->kode}",
                            'qty_keluar' => $needed,
                            'relasi_nama' => $customerName,
                        ]);
                    }
                }

                if (! $item->no_point) {
                    $pointEligibleAmount += $l['subtotal'];
                }

                $sale->items()->create([
                    'sales_order_item_id' => $l['ref_id'],
                    'item_id' => $item->id,
                    'unit_id' => $l['unit_id'],
                    'qty' => $l['qty'],
                    'qty_base' => $l['qty_base'],
                    'harga' => $l['harga'],
                    'diskon' => $l['diskon'],
                    'subtotal' => $l['subtotal'],
                    'harga_pokok_saat_jual' => (float) $item->harga_pokok,
                    'komisi_sales' => (float) $item->komisi_sales * $l['qty'],
                    'serials' => $serials,
                ]);

                if ($l['ref_id']) {
                    SalesOrderItem::whereKey($l['ref_id'])->increment('qty_terkirim_base', $l['qty_base']);
                }
            }

            if ($so) {
                $this->refreshSOStatus($so->fresh());
            }

            // Point transaksi pelanggan
            $pointsEarned = $this->awardPoints($sale, $pointEligibleAmount, $userId);
            if ($pointsEarned > 0) {
                $sale->update(['point_earned' => $pointsEarned]);
            }

            // Pembayaran langsung jika bukan kredit penuh
            if ($allocatedPayment > 0) {
                $this->makePayment([
                    'tanggal' => $d['tanggal'],
                    'customer_id' => $d['customer_id'],
                    'cara_bayar' => $cara,
                    'bank_id' => $d['bank_id'] ?? null,
                    'e_money_id' => $d['e_money_id'] ?? null,
                    'no_bg' => $d['no_bg'] ?? null,
                    'tgl_jatuh_tempo_bg' => $d['tgl_jatuh_tempo_bg'] ?? null,
                    'kantor' => $kantor,
                    'keterangan' => 'Pembayaran faktur '.$sale->no_transaksi,
                    'source_sale_id' => $sale->id,
                    'allocations' => [['sale_id' => $sale->id, 'jumlah' => $allocatedPayment]],
                ], $userId);
            }

            $this->recalc([$sale->id]);

            return $sale->fresh(['items', 'customer', 'salesperson', 'warehouse']);
        });
    }

    public function updateSale(Sale $sale, array $d, ?int $userId = null): Sale
    {
        return DB::transaction(function () use ($sale, $d, $userId) {
            $no = $sale->no_transaksi;
            $this->deleteSale($sale);

            return $this->createSale($d, $userId, $no);
        });
    }

    public function deleteSale(Sale $sale): void
    {
        DB::transaction(function () use ($sale) {
            $sale = Sale::lockForUpdate()->findOrFail($sale->id);
            if ($sale->returns()->exists()) {
                $this->fail('sale', 'Faktur penjualan sudah memiliki retur.');
            }
            $manual = ReceivablePaymentItem::where('sale_id', $sale->id)
                ->whereHas('payment', fn ($q) => $q->whereNull('source_sale_id'))
                ->exists();
            if ($manual) {
                $this->fail('sale', 'Faktur sudah memiliki pembayaran piutang; hapus pembayarannya terlebih dahulu.');
            }

            foreach ($sale->items as $it) {
                if ($it->serials) {
                    ItemSerial::where('item_id', $it->item_id)
                        ->whereIn('serial_number', $it->serials)
                        ->update(['status' => 'available']);
                }
                if ($it->sales_order_item_id) {
                    SalesOrderItem::whereKey($it->sales_order_item_id)->decrement('qty_terkirim_base', $it->qty_base);
                }
            }

            if ((float) $sale->point_earned > 0) {
                Customer::whereKey($sale->customer_id)->decrement('total_poin', (float) $sale->point_earned);
                CustomerPointTransaction::where('sale_id', $sale->id)->delete();
            }

            StockMovement::where('no_transaksi', $sale->no_transaksi)->where('tipe', 'JUAL')->delete();
            ReceivablePayment::where('source_sale_id', $sale->id)->get()->each(fn ($p) => $p->delete());
            $so = $sale->salesOrder;
            $customerId = $sale->customer_id;
            $sale->delete();

            if ($so) {
                $this->refreshSOStatus($so->fresh());
            }
            $this->syncCustomerPiutang($customerId);
        });
    }

    // ------------------------------------------------------------------ Retur Penjualan

    public function createReturn(array $d, ?int $userId = null, ?string $forceNo = null): SaleReturn
    {
        return DB::transaction(function () use ($d, $userId, $forceNo) {
            $kantor = $d['kantor'] ?? 'UTM';
            $sale = null;
            if (! empty($d['sale_id'])) {
                $sale = Sale::lockForUpdate()->findOrFail($d['sale_id']);
                if ((int) $sale->customer_id !== (int) $d['customer_id']) {
                    $this->fail('customer_id', 'Pelanggan tidak sama dengan faktur penjualan.');
                }
            }

            $lines = $this->buildLines($d['lines']);
            $total = round(array_sum(array_column($lines, 'subtotal')), 2);

            $ret = SaleReturn::create([
                'no_transaksi' => $forceNo ?: $this->numbers->next('RJ', $kantor),
                'tanggal' => $d['tanggal'],
                'customer_id' => $d['customer_id'],
                'warehouse_id' => $d['warehouse_id'],
                'sale_id' => $sale?->id,
                'kantor' => $kantor,
                'keterangan' => $d['keterangan'] ?? null,
                'total' => $total,
                'created_by' => $userId,
                'updated_by' => $userId,
            ]);

            foreach ($lines as $l) {
                $item = $l['item'];
                if ($l['ref_id']) {
                    $si = SaleItem::lockForUpdate()->where('sale_id', $sale?->id)->find($l['ref_id'])
                        ?? $this->fail('lines', 'Baris faktur penjualan tidak valid.');
                    if ($l['qty_base'] > (float) $si->qty_base - (float) $si->qty_retur_base + 1e-6) {
                        $this->fail('lines', "Jumlah retur melebihi sisa yang dapat diretur untuk {$item->kode}.");
                    }
                    $si->increment('qty_retur_base', $l['qty_base']);
                }

                $serials = null;
                if ($item->is_serial) {
                    $serials = array_values(array_filter(array_map('trim', (array) $l['serials'])));
                    if (count($serials) !== (int) round($l['qty_base'])) {
                        $this->fail('lines', "Pilih {$l['qty_base']} nomor serial untuk {$item->kode}.");
                    }
                    ItemSerial::where('item_id', $item->id)
                        ->whereIn('serial_number', $serials)
                        ->update(['status' => 'available']);
                }

                $ret->items()->create([
                    'sale_item_id' => $l['ref_id'],
                    'item_id' => $item->id,
                    'unit_id' => $l['unit_id'],
                    'qty' => $l['qty'],
                    'qty_base' => $l['qty_base'],
                    'harga' => $l['harga'],
                    'diskon' => $l['diskon'],
                    'subtotal' => $l['subtotal'],
                    'serials' => $serials,
                ]);

                if ($item->tipe === 'barang') {
                    $this->move([
                        'item_id' => $item->id,
                        'warehouse_id' => $d['warehouse_id'],
                        'no_transaksi' => $ret->no_transaksi,
                        'kantor' => $kantor,
                        'tanggal' => $d['tanggal'],
                        'tipe' => 'RETUR_JUAL',
                        'keterangan' => $d['keterangan'] ?? null,
                        'qty_masuk' => $l['qty_base'],
                        'relasi_nama' => $ret->customer?->nama,
                    ]);
                }
            }

            if ($sale) {
                $this->recalc([$sale->id]);
            }

            return $ret->fresh(['items']);
        });
    }

    public function updateReturn(SaleReturn $ret, array $d, ?int $userId = null): SaleReturn
    {
        return DB::transaction(function () use ($ret, $d, $userId) {
            $no = $ret->no_transaksi;
            $this->deleteReturn($ret);

            return $this->createReturn($d, $userId, $no);
        });
    }

    public function deleteReturn(SaleReturn $ret): void
    {
        DB::transaction(function () use ($ret) {
            $ret = SaleReturn::lockForUpdate()->findOrFail($ret->id);
            foreach ($ret->items as $it) {
                if ($it->sale_item_id) {
                    SaleItem::whereKey($it->sale_item_id)->decrement('qty_retur_base', $it->qty_base);
                }
                if ($it->serials) {
                    ItemSerial::where('item_id', $it->item_id)
                        ->whereIn('serial_number', $it->serials)
                        ->update(['status' => 'sold']);
                }
            }
            StockMovement::where('no_transaksi', $ret->no_transaksi)->where('tipe', 'RETUR_JUAL')->delete();
            $sid = $ret->sale_id;
            $ret->delete();
            if ($sid) {
                $this->recalc([$sid]);
            }
        });
    }

    // ------------------------------------------------------------------ Piutang & BG/Cek

    public function allocatable(Sale $s): float
    {
        $pending = (float) ReceivablePaymentItem::where('sale_id', $s->id)
            ->whereHas('payment', fn ($q) => $q->where('status', 'Pending'))
            ->sum('jumlah');

        return max(0, round((float) $s->total - (float) $s->retur_total - (float) $s->terbayar - $pending, 2));
    }

    public function makePayment(array $d, ?int $userId = null, ?ReceivablePayment $existing = null): ReceivablePayment
    {
        return DB::transaction(function () use ($d, $userId, $existing) {
            $kantor = $d['kantor'] ?? 'UTM';
            $cara = $d['cara_bayar'] ?? 'TUNAI';
            $allocs = array_values(array_filter($d['allocations'] ?? [], fn ($a) => (float) ($a['jumlah'] ?? 0) > 0));
            if (empty($allocs)) {
                $this->fail('allocations', 'Pilih minimal satu faktur dengan jumlah bayar > 0.');
            }

            $oldIds = [];
            if ($existing) {
                $pay = ReceivablePayment::lockForUpdate()->findOrFail($existing->id);
                if ($pay->source_sale_id) {
                    $this->fail('payment', 'Pembayaran otomatis dari faktur harus diubah lewat faktur penjualan.');
                }
                if ($pay->status === 'Cair') {
                    $this->fail('payment', 'BG/Cek yang sudah cair tidak dapat diubah.');
                }
                $oldIds = $pay->items()->pluck('sale_id')->all();
                $pay->items()->delete();
            }

            $sales = Sale::lockForUpdate()
                ->whereIn('id', collect($allocs)->pluck('sale_id'))
                ->get()
                ->keyBy('id');

            foreach ($allocs as $a) {
                $s = $sales[$a['sale_id']] ?? $this->fail('allocations', 'Faktur penjualan tidak ditemukan.');
                if ((int) $s->customer_id !== (int) $d['customer_id']) {
                    $this->fail('allocations', "Faktur {$s->no_transaksi} bukan milik pelanggan ini.");
                }
                $avail = $this->allocatable($s);
                if ((float) $a['jumlah'] > $avail + 0.005) {
                    $this->fail('allocations', "Pembayaran {$s->no_transaksi} melebihi sisa piutang ({$avail}).");
                }
            }

            $total = round(array_sum(array_column($allocs, 'jumlah')), 2);
            $status = $cara === 'BG_CEK' ? 'Pending' : 'Lunas';

            $fields = [
                'tanggal' => $d['tanggal'],
                'customer_id' => $d['customer_id'],
                'cara_bayar' => $cara,
                'bank_id' => in_array($cara, ['TRANSFER', 'BG_CEK'], true) ? ($d['bank_id'] ?? null) : null,
                'e_money_id' => $cara === 'EMONEY' ? ($d['e_money_id'] ?? null) : null,
                'no_bg' => $cara === 'BG_CEK' ? ($d['no_bg'] ?? null) : null,
                'tgl_jatuh_tempo_bg' => $cara === 'BG_CEK' ? ($d['tgl_jatuh_tempo_bg'] ?? null) : null,
                'status' => $status,
                'total' => $total,
                'keterangan' => $d['keterangan'] ?? null,
            ];

            if ($existing) {
                $pay->update($fields + ['updated_by' => $userId]);
            } else {
                $pay = ReceivablePayment::create($fields + [
                    'no_transaksi' => $this->numbers->next('PP', $kantor),
                    'kantor' => $kantor,
                    'source_sale_id' => $d['source_sale_id'] ?? null,
                    'created_by' => $userId,
                    'updated_by' => $userId,
                ]);
            }

            foreach ($allocs as $a) {
                $pay->items()->create(['sale_id' => $a['sale_id'], 'jumlah' => round((float) $a['jumlah'], 2)]);
            }

            $this->recalc(array_unique(array_merge($oldIds, array_column($allocs, 'sale_id'))));

            return $pay->fresh(['items']);
        });
    }

    public function deletePayment(ReceivablePayment $pay): void
    {
        DB::transaction(function () use ($pay) {
            $pay = ReceivablePayment::lockForUpdate()->findOrFail($pay->id);
            if ($pay->source_sale_id) {
                $this->fail('payment', 'Hapus pembayaran ini melalui faktur penjualan asalnya.');
            }
            if ($pay->status === 'Cair') {
                $this->fail('payment', 'BG/Cek yang sudah cair tidak dapat dihapus.');
            }
            $ids = $pay->items()->pluck('sale_id')->all();
            $pay->delete();
            $this->recalc($ids);
        });
    }

    public function setBgStatus(ReceivablePayment $pay, string $status, ?string $tglCair = null): ReceivablePayment
    {
        if (! in_array($status, ['Cair', 'Tolak'], true)) {
            $this->fail('status', 'Status BG/Cek harus Cair atau Tolak.');
        }

        return DB::transaction(function () use ($pay, $status, $tglCair) {
            $pay = ReceivablePayment::lockForUpdate()->findOrFail($pay->id);
            if ($pay->cara_bayar !== 'BG_CEK' || $pay->status !== 'Pending') {
                $this->fail('status', 'Hanya BG/Cek berstatus Pending yang dapat diproses.');
            }
            $pay->update([
                'status' => $status,
                'tgl_cair' => $status === 'Cair' ? ($tglCair ?: now()->toDateString()) : null,
            ]);
            $this->recalc($pay->items()->pluck('sale_id')->all());

            return $pay->fresh();
        });
    }

    public function recalc(array $saleIds): void
    {
        $customerIds = [];
        foreach (Sale::lockForUpdate()->whereIn('id', $saleIds)->get() as $s) {
            $ret = (float) SaleReturn::where('sale_id', $s->id)->sum('total');
            $paid = (float) ReceivablePaymentItem::where('sale_id', $s->id)
                ->whereHas('payment', fn ($q) => $q->whereIn('status', ['Lunas', 'Cair']))
                ->sum('jumlah');
            $pending = (float) ReceivablePaymentItem::where('sale_id', $s->id)
                ->whereHas('payment', fn ($q) => $q->where('status', 'Pending'))
                ->sum('jumlah');

            $sisa = max(0, round((float) $s->total - $ret - $paid, 2));
            $status = $sisa <= 0.005 ? 'Lunas' : ($pending > 0 ? 'Pending' : 'Piutang');

            $s->update([
                'retur_total' => $ret,
                'terbayar' => $paid,
                'sisa_piutang' => $sisa,
                'status_bayar' => $status,
            ]);
            $customerIds[] = $s->customer_id;
        }

        foreach (array_unique($customerIds) as $cid) {
            $this->syncCustomerPiutang((int) $cid);
        }
    }

    private function syncCustomerPiutang(int $customerId): void
    {
        $saldo = (float) Sale::where('customer_id', $customerId)->sum('sisa_piutang');
        Customer::whereKey($customerId)->update(['saldo_piutang' => round($saldo, 2)]);
    }

    private function awardPoints(Sale $sale, float $eligibleAmount, ?int $userId): float
    {
        $setting = PointSetting::first();
        if (! $setting || $setting->nominal_per_point <= 0 || $eligibleAmount <= 0) {
            return 0.0;
        }

        $customer = Customer::find($sale->customer_id);
        if (! $customer) {
            return 0.0;
        }

        if (! $setting->non_member_dapat_point && strtoupper($customer->kode) === strtoupper((string) $setting->non_member_kode)) {
            return 0.0;
        }

        $points = floor($eligibleAmount / (float) $setting->nominal_per_point);
        if ($points <= 0) {
            return 0.0;
        }

        CustomerPointTransaction::create([
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'no_transaksi' => $sale->no_transaksi,
            'tipe' => 'EARN',
            'tanggal' => $sale->tanggal,
            'total_transaksi' => $eligibleAmount,
            'points' => $points,
            'keterangan' => "Point transaksi {$sale->no_transaksi}",
            'created_by' => $userId,
        ]);

        $customer->increment('total_poin', $points);

        return (float) $points;
    }
}
