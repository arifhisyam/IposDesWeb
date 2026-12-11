<?php

namespace App\Services;

use App\Models\TransactionNumberFormat;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Pengaturan Nomor Transaksi (Fase 8A, Pengaturan/17): format per modul + dept/gudang.
 * Counter disimpan di document_counters (satu baris per modul/kantor/periode) dan dinaikkan di dalam
 * transaksi dengan lockForUpdate oleh DocumentNumberService, sehingga aman dari race condition.
 */
class TransactionNumberService
{
    public const MAX_LENGTH = 32; // sesuai lebar kolom no_transaksi

    public const SLOTS = 7;

    /** Kode modul = prefix dokumen. */
    public const MODULES = [
        'PO' => 'Pesanan Pembelian',
        'BL' => 'Pembelian',
        'RB' => 'Retur Pembelian',
        'BH' => 'Pembayaran Hutang',
        'SO' => 'Pesanan Penjualan',
        'JL' => 'Penjualan',
        'KSR' => 'Kasir',
        'RJ' => 'Retur Penjualan',
        'SP' => 'Pembayaran Piutang',
        'PN' => 'Item Masuk',
        'PG' => 'Item Keluar',
        'TF' => 'Transfer Item',
        'OP' => 'Opname Stok',
        'SA' => 'Saldo Awal Item',
        'KM' => 'Kas Masuk',
        'KK' => 'Kas Keluar',
        'KT' => 'Kas Transfer',
        'JU' => 'Jurnal Umum',
    ];

    public const TOKENS = ['[BLN]', '[THN]', '[BLNTHN]', '[CNT]', '[DEPT]'];

    public const RESET_MODES = ['monthly' => 'Reset Tiap Bulan', 'yearly' => 'Reset Tiap Tahun', 'never' => 'Tanpa Reset'];

    /** Format bawaan = format iPos 4.0: 0001/BL/UTM/1226. */
    public static function defaultParts(string $prefix): array
    {
        return ['[CNT]', '/', $prefix, '/', '[DEPT]', '/', '[BLNTHN]'];
    }

    /** @return array{parts:array<int,string>,digit:int,reset:string} */
    public function settings(string $prefix, string $kantor): array
    {
        $row = TransactionNumberFormat::query()->where(['kantor' => $kantor, 'prefix' => $prefix])->first();

        return $row
            ? ['parts' => $row->format_parts, 'digit' => $row->digit_count, 'reset' => $row->reset_mode]
            : ['parts' => self::defaultParts($prefix), 'digit' => 4, 'reset' => 'monthly'];
    }

    public static function periodKey(string $reset, Carbon $date): string
    {
        return match ($reset) {
            'yearly' => 'Y'.$date->format('y'),
            'never' => 'ALL',
            default => $date->format('my'),
        };
    }

    public function render(array $parts, int $digit, int $n, string $kantor, Carbon $date): string
    {
        $map = [
            '[BLNTHN]' => $date->format('my'),
            '[BLN]' => $date->format('m'),
            '[THN]' => $date->format('y'),
            '[CNT]' => str_pad((string) $n, max(1, $digit), '0', STR_PAD_LEFT),
            '[DEPT]' => $kantor,
        ];

        return strtr(implode('', $parts), $map);
    }

    /** Validasi format; melempar ValidationException (field "format"). */
    public function validate(array $parts, int $digit, string $reset, string $kantor, string $prefix): array
    {
        $parts = array_slice(array_map(fn ($p) => trim((string) $p), array_values($parts)), 0, self::SLOTS);
        $joined = implode('', $parts);
        $fail = fn (string $msg) => throw ValidationException::withMessages(['format' => $msg]);

        if (! isset(self::RESET_MODES[$reset])) {
            $fail('Mode reset nomor tidak dikenal.');
        }
        if ($digit < 1 || $digit > 10) {
            $fail('Digit Cnt harus antara 1 dan 10.');
        }
        if (! str_contains($joined, '[CNT]')) {
            $fail('Format wajib memuat kode [CNT] agar nomor berurutan dan unik.');
        }
        if (substr_count($joined, '[CNT]') > 1) {
            $fail('Kode [CNT] hanya boleh dipakai satu kali.');
        }
        $hasMonth = str_contains($joined, '[BLN]') || str_contains($joined, '[BLNTHN]');
        $hasYear = str_contains($joined, '[THN]') || str_contains($joined, '[BLNTHN]');
        if ($reset === 'monthly' && ! $hasMonth) {
            $fail('Reset bulanan mewajibkan format memuat [BLN] atau [BLNTHN] (kode bulan) agar tidak terjadi nomor ganda.');
        }
        if ($reset === 'monthly' && ! $hasYear) {
            $fail('Reset bulanan mewajibkan format memuat tahun ([THN] atau [BLNTHN]) agar tidak terjadi nomor ganda.');
        }
        if ($reset === 'yearly' && ! $hasYear) {
            $fail('Reset tahunan mewajibkan format memuat [THN] atau [BLNTHN] agar tidak terjadi nomor ganda.');
        }

        // Contoh terpanjang (counter penuh) harus muat di kolom nomor transaksi.
        $longest = $this->render($parts, $digit, (int) str_repeat('9', $digit), $kantor, Carbon::create(2026, 12, 31));
        if (mb_strlen($longest) > self::MAX_LENGTH) {
            $fail('Hasil nomor transaksi tidak boleh lebih dari '.self::MAX_LENGTH.' karakter (sekarang '.mb_strlen($longest).').');
        }

        // Dua modul pada dept yang sama tidak boleh menghasilkan nomor yang bisa sama.
        $sample = $this->render($parts, $digit, 1, $kantor, Carbon::create(2026, 12, 31));
        foreach (array_keys(self::MODULES) as $other) {
            if ($other === $prefix) {
                continue;
            }
            $o = $this->settings($other, $kantor);
            if ($o['digit'] === $digit && $this->render($o['parts'], $o['digit'], 1, $kantor, Carbon::create(2026, 12, 31)) === $sample) {
                $fail('Format yang sama sudah dipakai modul '.self::MODULES[$other].'. Beri kode pembeda.');
            }
        }

        return $parts;
    }

    public function lastNumber(string $prefix, string $kantor, ?Carbon $date = null): int
    {
        $s = $this->settings($prefix, $kantor);

        return (int) DB::table('document_counters')
            ->where(['prefix' => $prefix, 'kantor' => $kantor, 'periode' => self::periodKey($s['reset'], $date ?? now())])->value('last');
    }

    /** Simpan format dan "No Terakhir" (counter periode berjalan) secara atomik. */
    public function save(string $kantor, string $prefix, array $parts, int $digit, string $reset, ?int $lastNumber = null, ?Carbon $date = null): TransactionNumberFormat
    {
        $this->assertModule($prefix);
        $parts = $this->validate($parts, $digit, $reset, $kantor, $prefix);

        return DB::transaction(function () use ($kantor, $prefix, $parts, $digit, $reset, $lastNumber, $date) {
            $row = TransactionNumberFormat::query()->updateOrCreate(
                ['kantor' => $kantor, 'prefix' => $prefix],
                ['format_parts' => $parts, 'digit_count' => $digit, 'reset_mode' => $reset],
            );
            if ($lastNumber !== null) {
                $this->setCounter($prefix, $kantor, $reset, max(0, $lastNumber), $date);
            }

            return $row;
        });
    }

    /** "Reset No Terakhir": counter periode berjalan kembali ke 0 (hanya bila belum ada nomor dipakai lagi). */
    public function resetCounter(string $prefix, string $kantor, ?Carbon $date = null): void
    {
        $this->assertModule($prefix);
        $s = $this->settings($prefix, $kantor);
        DB::transaction(fn () => $this->setCounter($prefix, $kantor, $s['reset'], 0, $date));
    }

    private function setCounter(string $prefix, string $kantor, string $reset, int $value, ?Carbon $date): void
    {
        $periode = self::periodKey($reset, $date ?? now());
        $this->assertNextFree($prefix, $kantor, $reset, $value, $date ?? now());
        $row = DB::table('document_counters')->where(compact('prefix', 'kantor', 'periode'))->lockForUpdate()->first();
        if ($row) {
            DB::table('document_counters')->where('id', $row->id)->update(['last' => $value, 'updated_at' => now()]);
        } else {
            DB::table('document_counters')->insert(compact('prefix', 'kantor', 'periode') + ['last' => $value, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** Nomor berikutnya (value+1) tidak boleh sudah dipakai dokumen mana pun: cegah nomor ganda setelah reset. */
    private function assertNextFree(string $prefix, string $kantor, string $reset, int $value, Carbon $date): void
    {
        $s = $this->settings($prefix, $kantor);
        $no = $this->render($s['parts'], $s['digit'], $value + 1, $kantor, $date);
        foreach (Schema::getTableListing(null, false) as $table) {
            if (Schema::hasColumn($table, 'no_transaksi') && DB::table($table)->where('no_transaksi', $no)->exists()) {
                throw ValidationException::withMessages(['last_number' => "Nomor {$no} sudah dipakai pada dokumen yang ada. Isi No Terakhir dengan nilai yang lebih besar."]);
            }
        }
    }

    private function assertModule(string $prefix): void
    {
        if (! isset(self::MODULES[$prefix])) {
            throw ValidationException::withMessages(['modul' => 'Modul transaksi tidak dikenal.']);
        }
    }
}
