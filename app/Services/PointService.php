<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerPointTransaction;
use App\Models\PointSetting;
use App\Models\Sale;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Point pelanggan: info penukaran, penukaran saat kasir (diskon / barang) dan "Ambil Point" manual.
 *
 * Mode penukaran mengikuti Master > Point Pelanggan (satu pilihan): none | gift (barang) | discount (diskon).
 * Mutasi di tabel customer_point_transactions: EARN (+), REDEEM (- dari transaksi kasir), AMBIL (- manual).
 */
class PointService
{
    public const TIPE_EARN = 'EARN';
    public const TIPE_REDEEM = 'REDEEM';
    public const TIPE_AMBIL = 'AMBIL';

    private function fail(string $field, string $msg): never
    {
        throw ValidationException::withMessages([$field => $msg]);
    }

    public function setting(): ?PointSetting
    {
        return PointSetting::first();
    }

    public function isMember(Customer $c, ?PointSetting $s = null): bool
    {
        $s ??= $this->setting();

        return ! ($s && strtoupper($c->kode) === strtoupper((string) $s->non_member_kode));
    }

    /** Penukaran dibuka bila mode aktif dan tanggal masuk masa tukar (bila masa tukar diisi). */
    public function redeemWindow(?PointSetting $s, string $date): ?string
    {
        if (! $s || $s->mode === 'none') {
            return 'Penukaran point tidak diaktifkan (Master Data > Point Pelanggan).';
        }
        if ($s->tukar_dari && $date < $s->tukar_dari->toDateString()) {
            return 'Masa penukaran point belum dimulai.';
        }
        if ($s->tukar_sampai && $date > $s->tukar_sampai->toDateString()) {
            return 'Masa penukaran point sudah berakhir.';
        }

        return null;
    }

    /** Ringkasan untuk layar kasir. */
    public function info(Customer $c, ?string $date = null): array
    {
        $s = $this->setting();
        $date ??= now()->toDateString();
        $reason = $this->redeemWindow($s, $date);
        if (! $reason && ! $this->isMember($c, $s)) {
            $reason = 'Pelanggan non-member tidak dapat menukar point.';
        }

        return [
            'customer_id' => $c->id,
            'saldo' => (float) $c->total_poin,
            'mode' => $s?->mode ?? 'none',
            'nilai_tukar' => (float) ($s?->nilai_tukar_per_point ?? 0),
            'bisa_tukar' => $reason === null && (float) $c->total_poin > 0,
            'alasan' => $reason,
        ];
    }

    /** Nilai rupiah tukar point -> diskon, setelah semua aturan lolos. Menolak bila tidak diperbolehkan. */
    public function discountValue(Customer $c, float $points, string $date): float
    {
        if ($points <= 0) {
            return 0.0;
        }
        $s = $this->setting();
        $this->assertCanRedeem($c, $s, $date, 'discount');

        return round($points * (float) $s->nilai_tukar_per_point, 2);
    }

    public function assertCanRedeem(Customer $c, ?PointSetting $s, string $date, string $mode): void
    {
        if ($msg = $this->redeemWindow($s, $date)) {
            $this->fail('tukar_poin', $msg);
        }
        if ($s->mode !== $mode) {
            $this->fail('tukar_poin', $mode === 'discount'
                ? 'Mode point saat ini bukan tukar diskon.'
                : 'Mode point saat ini bukan tukar barang.');
        }
        if (! $this->isMember($c, $s)) {
            $this->fail('tukar_poin', 'Pelanggan non-member tidak dapat menukar point.');
        }
    }

    /** Pastikan saldo cukup (dengan kunci baris pelanggan agar aman dari transaksi bersamaan). */
    public function assertBalance(int $customerId, float $points): Customer
    {
        $c = Customer::lockForUpdate()->findOrFail($customerId);
        if ($points > (float) $c->total_poin + 0.0001) {
            $this->fail('tukar_poin', 'Point pelanggan tidak mencukupi (sisa '.rtrim(rtrim(number_format((float) $c->total_poin, 2, '.', ''), '0'), '.').').');
        }

        return $c;
    }

    /** Potong point karena transaksi kasir. */
    public function redeemForSale(Sale $sale, float $points, float $nilai, string $ket, ?int $userId): void
    {
        if ($points <= 0) {
            return;
        }
        $this->assertBalance($sale->customer_id, $points);
        CustomerPointTransaction::create([
            'customer_id' => $sale->customer_id, 'sale_id' => $sale->id, 'no_transaksi' => $sale->no_transaksi,
            'tipe' => self::TIPE_REDEEM, 'tanggal' => $sale->tanggal, 'total_transaksi' => $nilai,
            'points' => -$points, 'keterangan' => $ket, 'created_by' => $userId,
        ]);
        Customer::whereKey($sale->customer_id)->decrement('total_poin', $points);
    }

    /** "Ambil Point" manual (Point Transaksi): potong saldo untuk hadiah / voucher di luar kasir. */
    public function takeManual(array $d, ?int $userId): CustomerPointTransaction
    {
        return DB::transaction(function () use ($d, $userId) {
            $points = round((float) $d['points'], 2);
            if ($points <= 0) {
                $this->fail('points', 'Jumlah point yang diambil harus lebih dari 0.');
            }
            $s = $this->setting();
            $tanggal = $d['tanggal'] ?? now()->toDateString();
            if ($msg = $this->redeemWindow($s, $tanggal)) {
                $this->fail('points', $msg);
            }
            $c = $this->assertBalance((int) $d['customer_id'], $points);
            if (! $this->isMember($c, $s)) {
                $this->fail('customer_id', 'Pelanggan non-member tidak dapat mengambil point.');
            }

            $no = 'AP-'.now()->format('ymd').'-'.str_pad((string) (CustomerPointTransaction::where('tipe', self::TIPE_AMBIL)->count() + 1), 4, '0', STR_PAD_LEFT);
            $trx = CustomerPointTransaction::create([
                'customer_id' => $c->id, 'sale_id' => null, 'no_transaksi' => $no, 'tipe' => self::TIPE_AMBIL,
                'tanggal' => $tanggal, 'total_transaksi' => 0, 'points' => -$points,
                'keterangan' => $d['keterangan'] ?: 'Ambil point', 'created_by' => $userId,
            ]);
            $c->decrement('total_poin', $points);

            return $trx;
        });
    }

    /** "Tutup Point" (Master Data > Point Pelanggan): ambil seluruh saldo point semua pelanggan; tiap pelanggan dicatat sebagai AMBIL. */
    public function closeAll(?int $userId): int
    {
        return DB::transaction(function () use ($userId) {
            $n = 0;
            $seq = CustomerPointTransaction::where('tipe', self::TIPE_AMBIL)->count();
            foreach (Customer::query()->where('total_poin', '>', 0)->lockForUpdate()->get() as $c) {
                $pts = round((float) $c->total_poin, 2);
                CustomerPointTransaction::create([
                    'customer_id' => $c->id, 'sale_id' => null,
                    'no_transaksi' => 'AP-'.now()->format('ymd').'-'.str_pad((string) (++$seq), 4, '0', STR_PAD_LEFT),
                    'tipe' => self::TIPE_AMBIL, 'tanggal' => now()->toDateString(), 'total_transaksi' => 0,
                    'points' => -$pts, 'keterangan' => 'Tutup Point', 'created_by' => $userId,
                ]);
                $c->decrement('total_poin', $pts);
                $n++;
            }

            return $n;
        });
    }

    /** "Hapus Ambil Point": kembalikan saldo. Hanya untuk pengambilan manual (bukan penukaran kasir). */
    public function deleteManual(CustomerPointTransaction $t): void
    {
        DB::transaction(function () use ($t) {
            $t = CustomerPointTransaction::lockForUpdate()->findOrFail($t->id);
            if ($t->tipe !== self::TIPE_AMBIL) {
                $this->fail('id', 'Hanya transaksi Ambil Point yang dapat dihapus. Penukaran kasir dibatalkan lewat penghapusan transaksinya.');
            }
            Customer::whereKey($t->customer_id)->increment('total_poin', abs((float) $t->points));
            $t->delete();
        });
    }

    /** Hapus transaksi penjualan: point earn dicabut, point yang ditukar dikembalikan. */
    public function reverseForSale(Sale $sale): void
    {
        $earned = (float) $sale->point_earned;
        $redeemed = (float) $sale->point_redeemed;
        if ($earned > 0) {
            Customer::whereKey($sale->customer_id)->decrement('total_poin', $earned);
        }
        if ($redeemed > 0) {
            Customer::whereKey($sale->customer_id)->increment('total_poin', $redeemed);
        }
        CustomerPointTransaction::where('sale_id', $sale->id)->delete();
    }
}
