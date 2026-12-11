<?php

namespace App\Services;

use App\Models\AccountingPeriod;
use App\Models\ClosingLog;
use App\Models\FiscalYear;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Penguncian periode akuntansi (CLAUDE.md bagian 3).
 *
 * Transaksi bertanggal di bulan yang sudah dikunci (Proses Bulanan) atau di tahun yang sudah
 * ditutup (Proses Tahunan) TIDAK boleh dibuat, diubah, maupun dihapus. Pengecekan dilakukan di
 * pintu tulis jurnal (JournalPostingService) dan pergerakan stok (StockMovementService), sehingga
 * berlaku untuk semua modul, bukan hanya di UI.
 *
 * Satu-satunya jalur bypass adalah {@see runAsClosing()}: hanya boleh dipanggil oleh service
 * closing (MonthlyClosingService / YearEndClosingService) agar jurnal tutup bisa diposting ke
 * periode yang sedang ditutup. Bypass bukan flag yang bisa dikirim dari request.
 */
class PeriodLockService
{
    public const MONTHS = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
        7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    private int $closingDepth = 0;

    // ------------------------------------------------------------------ cek

    /** Format "YYYY-MM" dari tanggal apa pun. */
    public static function periodeOf(mixed $date): string
    {
        return Carbon::parse($date)->format('Y-m');
    }

    public static function label(string $periode): string
    {
        [$y, $m] = array_map('intval', explode('-', $periode));

        return (self::MONTHS[$m] ?? $m).' '.$y;
    }

    public function isLocked(mixed $date): bool
    {
        if ($this->closingDepth > 0) {
            return false;
        }
        $d = Carbon::parse($date);

        return AccountingPeriod::query()->where('periode', $d->format('Y-m'))->where('status', AccountingPeriod::LOCKED)->exists()
            || FiscalYear::query()->where('tahun', $d->year)->where('status', FiscalYear::CLOSED)->exists();
    }

    /** Tolak bila tanggal berada di periode terkunci / tahun tertutup. */
    public function assertOpen(mixed $date, string $field = 'tanggal'): void
    {
        if ($date === null || ! $this->isLocked($date)) {
            return;
        }
        $d = Carbon::parse($date);

        throw ValidationException::withMessages([
            $field => 'Periode '.self::label($d->format('Y-m')).' sudah dikunci (Proses Bulanan/Tahunan). '
                .'Transaksi tanggal '.$d->format('d/m/Y').' tidak boleh dibuat, diubah, atau dihapus.',
        ]);
    }

    /**
     * Jalur bypass eksplisit untuk service closing. Pemanggil harus service closing yang sah.
     *
     * @template T
     *
     * @param  callable():T  $callback
     * @return T
     */
    public function runAsClosing(object $caller, callable $callback): mixed
    {
        if (! ($caller instanceof MonthlyClosingService || $caller instanceof YearEndClosingService)) {
            throw new InvalidArgumentException('Bypass penguncian periode hanya untuk service closing.');
        }

        $this->closingDepth++;
        try {
            return $callback();
        } finally {
            $this->closingDepth--;
        }
    }

    // ------------------------------------------------------------------ status

    /** Daftar periode terkunci (YYYY-MM) berurutan naik. */
    public function lockedPeriods(): array
    {
        return AccountingPeriod::query()->where('status', AccountingPeriod::LOCKED)->orderBy('periode')->pluck('periode')->all();
    }

    public function lastLocked(): ?string
    {
        $all = $this->lockedPeriods();

        return $all ? end($all) : null;
    }

    /** Bulan (YYYY-MM) transaksi paling awal (jurnal atau pergerakan stok); null bila belum ada data. */
    public function firstDataPeriod(): ?string
    {
        $dates = array_filter([
            DB::table('journals')->min('tanggal'),
            DB::table('stock_movements')->min('tanggal'),
        ]);

        return $dates ? self::periodeOf(min($dates)) : null;
    }

    /** Tahun transaksi paling awal; null bila belum ada data. */
    public function firstDataYear(): ?int
    {
        $p = $this->firstDataPeriod();

        return $p ? (int) substr($p, 0, 4) : null;
    }

    // ------------------------------------------------------------------ kunci / buka kunci

    /**
     * Bulan M hanya boleh dikunci bila seluruh bulan sebelumnya sudah terkunci (berurutan).
     * Memproses ulang bulan yang sudah terkunci diizinkan (idempoten).
     */
    public function assertCanLock(string $periode): void
    {
        $this->assertFormat($periode);

        if (Carbon::createFromFormat('Y-m-d', $periode.'-01')->startOfDay()->gt(now())) {
            throw ValidationException::withMessages(['periode' => 'Periode '.self::label($periode).' belum berjalan, tidak dapat diproses.']);
        }

        $locked = $this->lockedPeriods();
        if (in_array($periode, $locked, true)) {
            return;
        }

        if (! $locked) {
            $first = $this->firstDataPeriod();
            if ($first !== null && $periode > $first) {
                throw ValidationException::withMessages(['periode' => 'Proses harus berurutan: mulai dari '.self::label($first).' (bulan transaksi pertama).']);
            }

            return;
        }

        $expected = Carbon::createFromFormat('Y-m-d', end($locked).'-01')->addMonth()->format('Y-m');
        if ($periode !== $expected) {
            throw ValidationException::withMessages([
                'periode' => $periode < $expected
                    ? 'Periode '.self::label($periode).' tidak dapat dikunci: urutan penguncian harus berurutan tanpa bulan terlewat.'
                    : 'Bulan '.self::label($expected).' belum dikunci. Kunci bulan secara berurutan.',
            ]);
        }
    }

    public function lock(string $periode, ?int $userId): AccountingPeriod
    {
        $this->assertCanLock($periode);

        $row = AccountingPeriod::query()->firstOrNew(['periode' => $periode]);
        $wasLocked = $row->exists && $row->status === AccountingPeriod::LOCKED;
        if (! $wasLocked) {
            $row->fill(['status' => AccountingPeriod::LOCKED, 'locked_at' => now(), 'locked_by' => $userId])->save();
            $this->log('BULAN', $periode, 'LOCK', $userId);
        }

        return $row;
    }

    /** Buka kunci hanya dari bulan terkunci terakhir (mundur berurutan). */
    public function unlock(string $periode, ?int $userId, string $alasan): AccountingPeriod
    {
        $this->assertFormat($periode);

        return DB::transaction(function () use ($periode, $userId, $alasan) {
            $last = $this->lastLocked();
            if ($last === null || ! in_array($periode, $this->lockedPeriods(), true)) {
                throw ValidationException::withMessages(['periode' => 'Periode '.self::label($periode).' tidak dalam keadaan terkunci.']);
            }
            if ($periode !== $last) {
                throw ValidationException::withMessages(['periode' => 'Buka kunci harus mundur berurutan: buka '.self::label($last).' terlebih dahulu.']);
            }
            $tahun = (int) substr($periode, 0, 4);
            if (FiscalYear::query()->where('tahun', $tahun)->where('status', FiscalYear::CLOSED)->exists()) {
                throw ValidationException::withMessages(['periode' => "Tahun {$tahun} sudah ditutup. Buka tutup tahun terlebih dahulu."]);
            }

            $row = AccountingPeriod::query()->where('periode', $periode)->firstOrFail();
            $row->update(['status' => AccountingPeriod::OPEN, 'unlocked_at' => now(), 'unlocked_by' => $userId, 'alasan_buka' => $alasan]);

            // Snapshot bulan ini tidak lagi berlaku; dihitung ulang saat diproses kembali.
            DB::table('account_period_balances')->where('periode', $periode)->delete();
            DB::table('stock_period_balances')->where('periode', $periode)->delete();
            $this->log('BULAN', $periode, 'UNLOCK', $userId, $alasan);

            return $row;
        });
    }

    public function log(string $tipe, string $periode, string $aksi, ?int $userId, ?string $alasan = null): void
    {
        ClosingLog::query()->create(['tipe' => $tipe, 'periode' => $periode, 'aksi' => $aksi, 'user_id' => $userId, 'alasan' => $alasan]);
    }

    private function assertFormat(string $periode): void
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periode)) {
            throw ValidationException::withMessages(['periode' => 'Format periode tidak valid.']);
        }
    }
}
