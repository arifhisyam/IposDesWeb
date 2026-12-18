<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerPointTransaction;
use App\Models\Item;
use App\Models\ItemSerial;
use App\Models\ItemUnit;
use App\Models\PointSetting;
use App\Models\ReceivablePayment;
use App\Models\ReceivablePaymentItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\SaleReturn;
use App\Models\SaleSalesperson;
use App\Models\Salesperson;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalesService
{
    public function __construct(
        private readonly DocumentNumberService $numbers,
        private readonly ItemPricingService $pricing,
        private readonly StockMovementService $stock,
        private readonly JournalPostingService $journal,
        private readonly PointService $points,
    ) {}

    private function fail(string $field, string $msg): never
    {
        throw ValidationException::withMessages([$field => $msg]);
    }

    /** Stok item di gudang (delegasi ke StockMovementService). */
    public function onHand(int $itemId, int $warehouseId): float
    {
        return $this->stock->onHand($itemId, $warehouseId);
    }

    /** Batas jumlah sales dalam satu faktur. */
    public const MAX_SALES = 4;

    /**
     * Harga jual otomatis (Multi Harga Jual) untuk item + satuan + qty + pelanggan:
     * mode qty (grosir bertingkat), level (grup/level harga pelanggan), satuan, atau harga default x konversi.
     * Diskon bertingkat item (per grup pelanggan / umum) ikut dikembalikan sebagai "10+5".
     *
     * @return array{harga: float, diskon: ?string, sumber: string}
     */
    public function resolvePrice(Item $item, int $unitId, float $qty, ?Customer $customer = null): array
    {
        $group = $customer?->customerGroup;
        $r = $this->pricing->resolveSellingPrice(
            $item, $qty, $unitId, $group?->id, $group ? (string) $group->level_harga : null,
        );
        $item->loadMissing('unitConversions');
        $default = round((float) $item->harga_jual_default * $this->pricing->getConversionFactor($item, $unitId), 2);
        $sumber = abs($r['gross_price'] - $default) < 0.005 ? 'DEFAULT' : match ($item->price_mode) {
            'qty' => 'QTY', 'level' => 'LEVEL', 'unit' => 'SATUAN', default => 'DEFAULT',
        };
        $steps = array_map(fn ($v) => rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.'), $r['discount_steps']);

        return ['harga' => $r['gross_price'], 'diskon' => $steps ? implode('+', $steps) : null, 'sumber' => $sumber];
    }

    public function buildLines(array $rows, ?Customer $customer = null): array
    {
        if (empty($rows)) {
            $this->fail('lines', 'Detail item tidak boleh kosong.');
        }

        $items = Item::with(['unitConversions', 'assemblyComponents.componentItem', 'prices', 'discounts'])
            ->whereIn('id', collect($rows)->pluck('item_id'))
            ->get()
            ->keyBy('id');

        $out = [];
        foreach ($rows as $r) {
            $item = $items[$r['item_id']] ?? $this->fail('lines', 'Item tidak ditemukan.');
            $qty = (float) $r['qty'];
            $unitId = (int) $r['unit_id'];
            $qtyBase = $this->pricing->convertToBaseQty($item, $unitId, $qty);
            $diskon = $r['diskon'] ?? null;
            $sumber = $r['sumber_harga'] ?? null;
            $gift = ! empty($r['tukar_poin']);
            if ($gift) {
                // Tukar point dengan barang: harga 0, point dipotong sebesar poin_tukar x qty dasar.
                if ((float) $item->poin_tukar <= 0) {
                    $this->fail('lines', "Item {$item->kode} tidak dapat ditukar dengan point.");
                }
                $harga = 0.0;
                $diskon = null;
                $sumber = 'POINT';
            } elseif (! isset($r['harga']) || $r['harga'] === '' || $r['harga'] === null) {
                // Harga kosong = terapkan Multi Harga Jual otomatis (qty / level pelanggan / satuan).
                $auto = $this->resolvePrice($item, $unitId, $qty, $customer);
                $harga = $auto['harga'];
                $sumber = $auto['sumber'];
                if (! array_key_exists('diskon', $r)) {
                    $diskon = $auto['diskon'];
                }
            } else {
                $harga = (float) $r['harga'];
            }
            $diskon = is_string($diskon) && trim($diskon) === '' ? null : $diskon;
            $gross = $qty * $harga;
            $calc = $this->pricing->calculateTieredDiscount($gross, $diskon);

            $out[] = [
                'item' => $item,
                'item_id' => $item->id,
                'unit_id' => $unitId,
                'qty' => $qty,
                'qty_base' => $qtyBase,
                'harga' => $harga,
                'sumber_harga' => $sumber ?: (! empty($r['ref_id']) ? 'SO' : 'MANUAL'),
                'diskon' => $diskon,
                'subtotal' => $calc['net_amount'],
                'serials' => $r['serials'] ?? null,
                'ref_id' => $r['ref_id'] ?? null,
                'tukar_poin' => $gift,
                'poin_dipakai' => $gift ? round($qtyBase * (float) $item->poin_tukar, 2) : 0.0,
            ];
        }

        return $out;
    }

    public function totals(array $lines, array $h): array
    {
        $sub = round(array_sum(array_column($lines, 'subtotal')), 2);
        $diskonNota = trim((string) ($h['diskon_nota'] ?? ''));
        if ($diskonNota !== '') {
            // Diskon nota bertingkat, mis. "5+2" => potongan = subtotal - (subtotal x 95% x 98%)
            $potongan = $this->pricing->calculateTieredDiscount($sub, $diskonNota)['discount_amount'];
        } else {
            $potongan = min(round((float) ($h['potongan'] ?? 0), 2), $sub);
        }
        $pajakPersen = (float) ($h['pajak_persen'] ?? 0);
        $pajakNominal = round(($sub - $potongan) * $pajakPersen / 100, 2);
        $biayaLain = round((float) ($h['biaya_lain'] ?? 0), 2);

        return [
            'subtotal' => $sub,
            'diskon_nota' => $diskonNota !== '' ? $diskonNota : null,
            'potongan' => $potongan,
            'pajak_persen' => $pajakPersen,
            'pajak_nominal' => $pajakNominal,
            'biaya_lain' => $biayaLain,
            'total' => round($sub - $potongan + $pajakNominal + $biayaLain, 2),
        ];
    }

    private function move(array $attrs): void
    {
        $this->stock->record($attrs);
    }

    // ------------------------------------------------------------------ Pesanan Penjualan (SO)

    public function saveSO(array $d, ?int $userId = null, ?SalesOrder $existing = null): SalesOrder
    {
        return DB::transaction(function () use ($d, $userId, $existing) {
            $customer = Customer::with('customerGroup')->find($d['customer_id']);
            $lines = $this->buildLines($d['lines'], $customer);
            $tot = $this->totals($lines, $d) + $this->soDownPayment($d);
            if ($tot['dp'] > $tot['total'] + 0.005) {
                $this->fail('dp', 'DP tidak boleh melebihi total pesanan.');
            }
            $tot['berlaku_sampai'] = $d['berlaku_sampai'] ?? null;
            $kantor = $d['kantor'] ?? 'UTM';

            if ($existing) {
                $so = SalesOrder::lockForUpdate()->findOrFail($existing->id);
                if ($so->status !== 'Open') {
                    $this->fail('status', 'SO yang sudah diproses atau dibatalkan tidak dapat diubah.');
                }
                if ($tot['dp'] + 0.005 < (float) $so->dp_terpakai) {
                    $this->fail('dp', 'DP tidak boleh lebih kecil dari DP yang sudah dipotong di faktur.');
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

            $this->journal->postSalesOrderDp($so->fresh(), $userId);

            return $so->load('items');
        });
    }

    /** Normalisasi input DP pesanan (TUNAI / TRANSFER / EMONEY). */
    private function soDownPayment(array $d): array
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

    /** Sisa DP SO yang belum dipotongkan ke faktur penjualan. */
    public function soDpRemaining(SalesOrder $so): float
    {
        return max(0, round((float) $so->dp - (float) $so->dp_terpakai, 2));
    }

    /**
     * Normalisasi tim sales (maks. 4). Input: sales = [['salesperson_id' => .., 'porsi_persen' => ..], ...]
     * atau salesperson_id tunggal (porsi 100%). Porsi kosong dibagi rata; total porsi harus 100%.
     *
     * @return array<int, array{salesperson_id: int, porsi_persen: float}>
     */
    public function normalizeSalesTeam(array $d): array
    {
        $rows = array_values(array_filter($d['sales'] ?? [], fn ($r) => ! empty($r['salesperson_id'])));
        if (! $rows && ! empty($d['salesperson_id'])) {
            $rows = [['salesperson_id' => $d['salesperson_id'], 'porsi_persen' => 100]];
        }
        if (! $rows) {
            return [];
        }
        if (count($rows) > self::MAX_SALES) {
            $this->fail('sales', 'Maksimal '.self::MAX_SALES.' sales dalam satu transaksi.');
        }
        $ids = array_map(fn ($r) => (int) $r['salesperson_id'], $rows);
        if (count(array_unique($ids)) !== count($ids)) {
            $this->fail('sales', 'Sales yang sama tidak boleh dipilih lebih dari sekali.');
        }

        $allEmpty = collect($rows)->every(fn ($r) => ! isset($r['porsi_persen']) || $r['porsi_persen'] === '' || $r['porsi_persen'] === null);
        if ($allEmpty) {
            $even = floor(10000 / count($rows)) / 100;
            foreach ($rows as $i => &$r) {
                $r['porsi_persen'] = $i === count($rows) - 1 ? round(100 - $even * (count($rows) - 1), 2) : $even;
            }
            unset($r);
        }

        $out = [];
        foreach ($rows as $r) {
            $p = round((float) ($r['porsi_persen'] ?? 0), 2);
            if ($p < 0 || $p > 100) {
                $this->fail('sales', 'Porsi komisi sales harus 0 - 100%.');
            }
            $out[] = ['salesperson_id' => (int) $r['salesperson_id'], 'porsi_persen' => $p];
        }
        if (abs(array_sum(array_column($out, 'porsi_persen')) - 100) > 0.01) {
            $this->fail('sales', 'Total porsi pembagian komisi sales harus 100%.');
        }

        return $out;
    }

    /** Komisi item per baris: komisi satuan (bila diisi) x qty, selain itu komisi item x qty dasar. */
    private function lineCommission(Item $item, array $l): float
    {
        $unitKomisi = (int) $l['unit_id'] !== (int) $item->base_unit_id
            ? (float) ($item->unitConversions->firstWhere('unit_id', $l['unit_id'])?->komisi_sales ?? 0)
            : 0.0;

        return round($unitKomisi > 0 ? $unitKomisi * $l['qty'] : (float) $item->komisi_sales * $l['qty_base'], 2);
    }

    /** Nilai pokok (HPP) baris saat jual: barang = qty dasar x HPP rata-rata; rakitan = HPP komponen. */
    private function lineCost(Item $item, float $qtyBase): ?float
    {
        return match ($item->tipe) {
            'barang' => round($qtyBase * (float) $item->harga_pokok, 2),
            'rakitan' => round($item->assemblyComponents->sum(
                fn ($c) => round($qtyBase * (float) $c->qty * (float) ($c->componentItem?->harga_pokok ?? 0), 2)
            ), 2),
            default => null,
        };
    }

    public function cancelSO(SalesOrder $so): void
    {
        DB::transaction(function () use ($so) {
            $so = SalesOrder::lockForUpdate()->findOrFail($so->id);
            if (in_array($so->status, ['Sebagian', 'Selesai'], true)) {
                $this->fail('status', 'SO sudah dikirim (sebagian/seluruhnya), tidak dapat dibatalkan.');
            }
            $so->update(['status' => 'Batal']);
            $this->journal->postSalesOrderCancel($so->fresh());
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

            $customer = Customer::with('customerGroup')->find($d['customer_id']);
            $lines = $this->buildLines($d['lines'], $customer);
            $tot = $this->totals($lines, $d);
            $team = $this->normalizeSalesTeam($d);

            // Tukar point: jadi diskon (potongan nota) dan/atau barang hadiah (baris tukar_poin).
            $discountPoints = round((float) ($d['tukar_poin'] ?? 0), 2);
            $giftPoints = round(array_sum(array_column($lines, 'poin_dipakai')), 2);
            $pointValue = 0.0;
            if ($discountPoints > 0 || $giftPoints > 0) {
                $this->points->assertBalance((int) $customer->id, $discountPoints + $giftPoints);
                if ($discountPoints > 0) {
                    $pointValue = $this->points->discountValue($customer, $discountPoints, $d['tanggal']);
                    if ($pointValue > round($tot['subtotal'] - $tot['potongan'], 2) + 0.005) {
                        $this->fail('tukar_poin', 'Nilai tukar point melebihi total belanja.');
                    }
                    $tot = $this->withExtraDiscount($tot, $pointValue);
                }
                if ($giftPoints > 0) {
                    $this->points->assertCanRedeem($customer, $this->points->setting(), $d['tanggal'], 'gift');
                }
            }

            // DP pesanan otomatis dipotong (maks. sisa DP & total faktur); bisa diisi manual lebih kecil.
            $dpSo = 0.0;
            if ($so) {
                $maxDp = min($this->soDpRemaining($so), $tot['total']);
                $dpSo = array_key_exists('dp_so', $d) && $d['dp_so'] !== null && $d['dp_so'] !== ''
                    ? round((float) $d['dp_so'], 2) : $maxDp;
                if ($dpSo < 0 || $dpSo > $maxDp + 0.005) {
                    $this->fail('dp_so', 'Potongan DP melebihi sisa DP pesanan.');
                }
            }
            $tagihan = round($tot['total'] - $dpSo, 2);

            $soItems = $so ? $so->items()->lockForUpdate()->get()->keyBy('id') : collect();
            foreach ($lines as $l) {
                if ($l['ref_id']) {
                    $si = $soItems[$l['ref_id']] ?? $this->fail('lines', 'Baris SO tidak valid.');
                    if ($l['qty_base'] > (float) $si->qty_base - (float) $si->qty_terkirim_base + 1e-6) {
                        $this->fail('lines', "Jumlah melebihi sisa SO untuk item {$l['item']->kode}.");
                    }
                }
            }

            $payRows = [];
            if (array_key_exists('payments', $d) && is_array($d['payments'])) {
                // Kasir: multi-metode / split payment (Tunai, Debit, Kredit, E-Money, Transfer).
                if ((float) ($d['kredit'] ?? 0) > 0 && strtoupper((string) Customer::whereKey($d['customer_id'])->value('kode')) === 'UMUM') {
                    $this->fail('payments', 'Transaksi kredit memerlukan pelanggan terdaftar (bukan UMUM).');
                }
                $pp = $this->normalizePayments($d['payments'], $tagihan, round((float) ($d['kredit'] ?? 0), 2));
                $payRows = $pp['rows'];
                $cara = $pp['cara'];
                $bayarInput = $pp['bayar'];
                $kembalian = $pp['kembalian'];
                $allocatedPayment = $pp['applied'];
            } else {
                $bayarInput = $cara === 'KREDIT' ? 0.0 : round((float) ($d['bayar'] ?? $tagihan), 2);
                if ($bayarInput < 0) {
                    $this->fail('bayar', 'Jumlah bayar tidak valid.');
                }
                if ($cara !== 'TUNAI' && $bayarInput > $tagihan + 0.005) {
                    $this->fail('bayar', 'Jumlah bayar non-tunai tidak boleh melebihi total tagihan.');
                }
                if ($cara === 'TUNAI' && $channel === 'KASIR' && $bayarInput + 0.005 < $tagihan) {
                    $this->fail('bayar', 'Pembayaran tunai kasir kurang dari total tagihan.');
                }

                $allocatedPayment = min($bayarInput, $tagihan);
                $kembalian = $cara === 'TUNAI' ? max(0.0, round($bayarInput - $tagihan, 2)) : 0.0;
            }
            $tempo = (int) ($d['tempo_hari'] ?? 0);

            $sale = Sale::create([
                'no_transaksi' => $forceNo ?: $this->numbers->next($prefix, $kantor),
                'tanggal' => $d['tanggal'],
                'channel' => $channel,
                'customer_id' => $d['customer_id'],
                'salesperson_id' => $team[0]['salesperson_id'] ?? null,
                'warehouse_id' => $d['warehouse_id'],
                'sales_order_id' => $so?->id,
                'dp_so' => $dpSo,
                'kantor' => $kantor,
                'no_faktur_pajak' => $d['no_faktur_pajak'] ?? null,
                'keterangan' => $d['keterangan'] ?? null,
                'tempo_hari' => $tempo,
                'cara_bayar' => $cara,
                'bayar' => $bayarInput,
                'kembalian' => $kembalian,
                'jatuh_tempo' => $allocatedPayment + 0.005 < $tagihan ? Carbon::parse($d['tanggal'])->addDays($tempo) : null,
                'sisa_piutang' => $tagihan,
                'status_bayar' => 'Piutang',
                'point_redeemed' => round($discountPoints + $giftPoints, 2),
                'point_redeem_value' => $pointValue,
                'komputer' => $d['komputer'] ?? gethostname(),
                'created_by' => $userId,
                'updated_by' => $userId,
            ] + $tot);

            if ($so && $dpSo > 0) {
                SalesOrder::whereKey($so->id)->increment('dp_terpakai', $dpSo);
            }

            $customerName = $sale->customer?->nama;
            $pointEligibleAmount = 0.0;
            $totalHpp = 0.0;
            $komisiItem = 0.0;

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
                        ->where(fn ($w) => $w->whereNull('warehouse_id')->orWhere('warehouse_id', $d['warehouse_id']))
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

                if (! $item->no_point && ! $l['tukar_poin']) {
                    $pointEligibleAmount += $l['subtotal'];
                }

                $hpp = $this->lineCost($item, $l['qty_base']);
                $komisi = $this->lineCommission($item, $l);
                $totalHpp += (float) $hpp;
                $komisiItem += $komisi;

                $sale->items()->create([
                    'sales_order_item_id' => $l['ref_id'],
                    'item_id' => $item->id,
                    'unit_id' => $l['unit_id'],
                    'qty' => $l['qty'],
                    'qty_base' => $l['qty_base'],
                    'harga' => $l['harga'],
                    'sumber_harga' => $l['sumber_harga'],
                    'diskon' => $l['diskon'],
                    'subtotal' => $l['subtotal'],
                    'harga_pokok_saat_jual' => (float) $item->harga_pokok,
                    'hpp_total' => $hpp,
                    'komisi_sales' => $komisi,
                    'serials' => $serials,
                    'tukar_poin' => $l['tukar_poin'],
                    'poin_dipakai' => $l['poin_dipakai'],
                ]);

                if ($l['tukar_poin']) {
                    $this->points->redeemForSale(
                        $sale, (float) $l['poin_dipakai'], 0.0,
                        'Tukar point dengan barang '.$item->kode.' x '.rtrim(rtrim(number_format($l['qty'], 4, '.', ''), '0'), '.'), $userId,
                    );
                }

                if ($l['ref_id']) {
                    SalesOrderItem::whereKey($l['ref_id'])->increment('qty_terkirim_base', $l['qty_base']);
                }
            }

            if ($so) {
                $this->refreshSOStatus($so->fresh());
            }

            // Tim sales: komisi = porsi% x (komisi item + DPP x komisi% sales)
            $dpp = round($tot['subtotal'] - $tot['potongan'], 2);
            $people = Salesperson::whereIn('id', array_column($team, 'salesperson_id'))->get()->keyBy('id');
            $totalKomisi = 0.0;
            foreach ($team as $i => $t) {
                $sp = $people[$t['salesperson_id']] ?? $this->fail('sales', 'Sales tidak ditemukan.');
                $komisi = round($t['porsi_persen'] / 100 * ($komisiItem + $dpp * (float) $sp->komisi_persen / 100), 2);
                $totalKomisi += $komisi;
                SaleSalesperson::create([
                    'sale_id' => $sale->id, 'salesperson_id' => $sp->id, 'urutan' => $i + 1,
                    'porsi_persen' => $t['porsi_persen'], 'komisi' => $komisi,
                ]);
            }
            $sale->update(['total_hpp' => round($totalHpp, 2), 'total_komisi' => round($totalKomisi, 2)]);

            // Tukar point jadi diskon, lalu point transaksi pelanggan (bagian yang dibayar point tidak ikut dapat point)
            if ($discountPoints > 0) {
                $this->points->redeemForSale($sale, $discountPoints, $pointValue, "Tukar point jadi diskon {$sale->no_transaksi}", $userId);
            }
            $pointsEarned = $this->awardPoints($sale, max(0.0, $pointEligibleAmount - $pointValue), $userId);
            if ($pointsEarned > 0) {
                $sale->update(['point_earned' => $pointsEarned]);
            }

            // Pembayaran langsung jika bukan kredit penuh
            foreach ($payRows as $i => $pr) {
                SalePayment::create([
                    'sale_id' => $sale->id, 'urutan' => $i + 1, 'metode' => $pr['metode'],
                    'bank_id' => $pr['bank_id'], 'e_money_id' => $pr['e_money_id'], 'no_ref' => $pr['no_ref'],
                    'diterima' => $pr['diterima'], 'jumlah' => $pr['jumlah'],
                ]);
                if ($pr['jumlah'] > 0) {
                    $this->makePayment([
                        'tanggal' => $d['tanggal'],
                        'customer_id' => $d['customer_id'],
                        'cara_bayar' => $pr['cara'],
                        'bank_id' => $pr['bank_id'],
                        'e_money_id' => $pr['e_money_id'],
                        'kantor' => $kantor,
                        'keterangan' => 'Pembayaran '.$pr['metode'].' faktur '.$sale->no_transaksi,
                        'source_sale_id' => $sale->id,
                        'allocations' => [['sale_id' => $sale->id, 'jumlah' => $pr['jumlah']]],
                    ], $userId);
                }
            }
            if (! $payRows && $allocatedPayment > 0) {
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
            $this->journal->postSale($sale->fresh(), $userId);

            return $sale->fresh(['items', 'customer', 'salesperson', 'warehouse', 'salesTeam']);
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
            if ((float) $sale->dp_so > 0 && $sale->salesOrder?->status === 'Batal') {
                $this->fail('sale', 'Pesanan asal sudah dibatalkan; DP tidak dapat dikembalikan ke pesanan.');
            }
            if ((float) $sale->dp_so > 0 && $sale->sales_order_id) {
                SalesOrder::whereKey($sale->sales_order_id)->decrement('dp_terpakai', (float) $sale->dp_so);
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

            $this->points->reverseForSale($sale);

            $this->stock->removeTransaction($sale->no_transaksi, 'JUAL');
            ReceivablePayment::where('source_sale_id', $sale->id)->get()->each(function ($p) {
                $this->journal->remove(JournalPostingService::SRC_RECEIVABLE_PAYMENT, $p->id);
                $p->delete();
            });
            $this->journal->remove(JournalPostingService::SRC_SALE, $sale->id);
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
            $cara = in_array($d['cara_refund'] ?? 'TUNAI', ['TUNAI', 'TRANSFER', 'EMONEY'], true) ? ($d['cara_refund'] ?? 'TUNAI') : 'TUNAI';

            $ret = SaleReturn::create([
                'no_transaksi' => $forceNo ?: $this->numbers->next('RJ', $kantor),
                'tanggal' => $d['tanggal'],
                'customer_id' => $d['customer_id'],
                'warehouse_id' => $d['warehouse_id'],
                'sale_id' => $sale?->id,
                'kantor' => $kantor,
                'keterangan' => $d['keterangan'] ?? null,
                'cara_refund' => $cara,
                'bank_id' => $cara === 'TRANSFER' ? ($d['bank_id'] ?? null) : null,
                'e_money_id' => $cara === 'EMONEY' ? ($d['e_money_id'] ?? null) : null,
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

            $this->journal->postSaleReturn($ret->fresh(), $userId);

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
            $this->stock->removeTransaction($ret->no_transaksi, 'RETUR_JUAL');
            $sid = $ret->sale_id;
            $this->journal->remove(JournalPostingService::SRC_SALE_RETURN, $ret->id);
            $ret->delete();
            if ($sid) {
                $this->recalc([$sid]);
            }
        });
    }

    // ------------------------------------------------------------------ Saldo Awal Piutang

    /** Simpan (baru/ubah) faktur saldo awal piutang: tanpa barang, langsung menjadi piutang pelanggan. */
    public function saveOpeningReceivable(array $d, ?int $userId = null, ?Sale $existing = null): Sale
    {
        return DB::transaction(function () use ($d, $userId, $existing) {
            $total = round((float) $d['total'], 2);
            if ($total <= 0) {
                $this->fail('total', 'Jumlah saldo awal piutang harus lebih dari 0.');
            }
            $kantor = $d['kantor'] ?? 'UTM';
            $attrs = [
                'tanggal' => $d['tanggal'], 'customer_id' => $d['customer_id'],
                'warehouse_id' => $d['warehouse_id'] ?? \App\Models\Warehouse::orderBy('id')->value('id'),
                'jatuh_tempo' => $d['jatuh_tempo'] ?? null, 'no_faktur_ref' => $d['no_faktur_ref'] ?? null,
                'keterangan' => $d['keterangan'] ?? null, 'subtotal' => $total, 'total' => $total,
                'cara_bayar' => 'KREDIT', 'bayar' => 0, 'updated_by' => $userId,
            ];

            if ($existing) {
                $s = Sale::lockForUpdate()->findOrFail($existing->id);
                if (! $s->is_saldo_awal) {
                    $this->fail('sale', 'Bukan faktur saldo awal piutang.');
                }
                $paid = (float) ReceivablePaymentItem::where('sale_id', $s->id)->sum('jumlah');
                if ($total + 0.005 < $paid) {
                    $this->fail('total', 'Jumlah tidak boleh lebih kecil dari yang sudah dibayar ('.number_format($paid, 2, ',', '.').').');
                }
                if ((int) $s->customer_id !== (int) $d['customer_id'] && $paid > 0) {
                    $this->fail('customer_id', 'Pelanggan tidak dapat diubah karena sudah ada pembayaran.');
                }
                $oldCustomer = (int) $s->customer_id;
                $s->update($attrs);
                if ($oldCustomer !== (int) $s->customer_id) {
                    $this->syncCustomerPiutang($oldCustomer);
                }
            } else {
                $s = Sale::create($attrs + [
                    'no_transaksi' => $this->numbers->next('SP', $kantor), 'kantor' => $kantor, 'channel' => 'BACKOFFICE',
                    'is_saldo_awal' => true, 'sisa_piutang' => $total, 'status_bayar' => 'Piutang', 'created_by' => $userId,
                ]);
            }
            $this->recalc([$s->id]);
            $this->journal->postSale($s->fresh(), $userId);

            return $s->fresh();
        });
    }

    public function deleteOpeningReceivable(Sale $s): void
    {
        DB::transaction(function () use ($s) {
            $s = Sale::lockForUpdate()->findOrFail($s->id);
            if (! $s->is_saldo_awal) {
                $this->fail('sale', 'Bukan faktur saldo awal piutang.');
            }
            if (ReceivablePaymentItem::where('sale_id', $s->id)->exists()) {
                $this->fail('sale', 'Saldo awal piutang sudah memiliki pembayaran; hapus pembayarannya terlebih dahulu.');
            }
            $this->journal->remove(JournalPostingService::SRC_SALE, $s->id);
            $customerId = (int) $s->customer_id;
            $s->delete();
            $this->syncCustomerPiutang($customerId);
        });
    }

    // ------------------------------------------------------------------ Piutang & BG/Cek

    public function allocatable(Sale $s): float
    {
        $pending = (float) ReceivablePaymentItem::where('sale_id', $s->id)
            ->whereHas('payment', fn ($q) => $q->where('status', 'Pending'))
            ->sum('jumlah');

        return max(0, round((float) $s->total - (float) $s->dp_so - (float) $s->retur_total - (float) $s->terbayar - $pending, 2));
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

            $this->journal->postReceivablePayment($pay->fresh(), $userId);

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
            $this->journal->remove(JournalPostingService::SRC_RECEIVABLE_PAYMENT, $pay->id);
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
            $this->journal->postReceivablePayment($pay->fresh());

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

            $sisa = max(0, round((float) $s->total - (float) $s->dp_so - $ret - $paid, 2));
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

    /** Tambah potongan nota (mis. hasil tukar point) lalu hitung ulang pajak & total. */
    private function withExtraDiscount(array $tot, float $extra): array
    {
        $tot['potongan'] = round($tot['potongan'] + $extra, 2);
        $tot['pajak_nominal'] = round(($tot['subtotal'] - $tot['potongan']) * $tot['pajak_persen'] / 100, 2);
        $tot['total'] = round($tot['subtotal'] - $tot['potongan'] + $tot['pajak_nominal'] + $tot['biaya_lain'], 2);

        return $tot;
    }

    /**
     * Normalisasi pembayaran kasir (split payment).
     * Non-tunai tidak boleh melebihi tagihan; tunai menutup sisa dan menghasilkan kembalian.
     *
     * @return array{rows: array<int, array>, cara: string, bayar: float, kembalian: float, applied: float}
     */
    public function normalizePayments(array $payments, float $tagihan, float $kredit = 0.0): array
    {
        $noncash = [];
        $cashTendered = 0.0;
        foreach ($payments as $p) {
            $metode = strtoupper((string) ($p['metode'] ?? ''));
            $amount = round((float) ($p['jumlah'] ?? 0), 2);
            if ($amount <= 0) {
                continue;
            }
            if (! in_array($metode, ['TUNAI', 'DEBIT', 'KREDIT', 'EMONEY', 'TRANSFER'], true)) {
                $this->fail('payments', "Metode pembayaran {$metode} tidak dikenal.");
            }
            if ($metode === 'TUNAI') {
                $cashTendered += $amount;
                continue;
            }
            if ($metode === 'EMONEY' && empty($p['e_money_id'])) {
                $this->fail('payments', 'Pilih E-Money untuk pembayaran E-Money.');
            }
            if ($metode !== 'EMONEY' && empty($p['bank_id'])) {
                $this->fail('payments', 'Pilih Bank untuk pembayaran '.($metode === 'TRANSFER' ? 'transfer' : 'kartu').'.');
            }
            $noncash[] = [
                'metode' => $metode, 'cara' => $metode === 'EMONEY' ? 'EMONEY' : 'TRANSFER',
                'bank_id' => $metode === 'EMONEY' ? null : (int) $p['bank_id'],
                'e_money_id' => $metode === 'EMONEY' ? (int) $p['e_money_id'] : null,
                'no_ref' => $p['no_ref'] ?? null, 'diterima' => $amount, 'jumlah' => $amount,
            ];
        }

        $nonCashSum = round(array_sum(array_column($noncash, 'jumlah')), 2);
        if ($nonCashSum > $tagihan + 0.005) {
            $this->fail('payments', 'Pembayaran non-tunai melebihi total tagihan.');
        }
        // Kredit kasir (iPos): sebagian tagihan dicatat sebagai piutang pelanggan.
        if ($kredit > 0 && $kredit > round($tagihan - $nonCashSum, 2) + 0.005) {
            $this->fail('payments', 'Nilai kredit melebihi sisa tagihan.');
        }
        $cashNeeded = max(0.0, round($tagihan - $nonCashSum - max(0.0, $kredit), 2));
        $cashTendered = round($cashTendered, 2);
        if ($cashTendered + 0.005 < $cashNeeded) {
            $this->fail('payments', 'Pembayaran kurang dari total tagihan.');
        }
        $cashApplied = min($cashTendered, $cashNeeded);
        $rows = $noncash;
        if ($cashTendered > 0) {
            array_unshift($rows, [
                'metode' => 'TUNAI', 'cara' => 'TUNAI', 'bank_id' => null, 'e_money_id' => null, 'no_ref' => null,
                'diterima' => $cashTendered, 'jumlah' => $cashApplied,
            ]);
        }

        $cara = match (true) {
            count($rows) > 1 => 'SPLIT',
            count($rows) === 1 => $rows[0]['cara'],
            $kredit > 0 => 'KREDIT',
            default => 'TUNAI',
        };

        return [
            'rows' => $rows, 'cara' => $cara,
            'bayar' => round($cashTendered + $nonCashSum, 2),
            'kembalian' => round($cashTendered - $cashApplied, 2),
            'applied' => round($cashApplied + $nonCashSum, 2),
        ];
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
