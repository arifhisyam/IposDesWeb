<?php

namespace App\Services\Import;

use App\Models\User;

/** Satu jenis impor: kolom, validasi baris, dan commit. Validasi murni (tidak menulis); commit dipanggil dalam transaksi. */
abstract class ImportDefinition
{
    abstract public function key(): string;

    abstract public function title(): string;

    /** @return array<string, array{label:string, required:bool, aliases?:array<int,string>, sample:string}> */
    abstract public function columns(): array;

    /** Fragmen nama tabel (SQL lama) yang dipetakan ke jenis impor ini. */
    abstract public function tableHints(): array;

    /**
     * @param  array<int,array<string,?string>>  $rows  baris sudah dipetakan ke key kolom, dengan kunci '_row' (nomor baris di file)
     * @param  array<string,mixed>  $ctx  konteks batch (mis. kode supplier yang ikut diimpor)
     * @return array{valid: array<int,array<string,mixed>>, errors: array<int,array{row:int,message:string}>}
     */
    abstract public function validate(array $rows, array $ctx = []): array;

    /** @param  array<int,array<string,mixed>>  $valid */
    abstract public function commit(array $valid, ?User $user = null): int;

    /** Kode yang akan dibuat oleh batch ini (untuk validasi referensi silang). */
    public function providedCodes(array $valid): array
    {
        return [];
    }

    // ---------------------------------------------------------------- helpers

    protected static function num(?string $v): ?float
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        $v = str_replace([' ', 'Rp', 'rp'], '', $v);
        if (str_contains($v, ',') && str_contains($v, '.')) {
            $v = strrpos($v, ',') > strrpos($v, '.') ? str_replace(',', '.', str_replace('.', '', $v)) : str_replace(',', '', $v);
        } elseif (str_contains($v, ',')) {
            $v = str_replace(',', '.', $v);
        }

        return is_numeric($v) ? (float) $v : null;
    }

    protected static function bool(?string $v): ?bool
    {
        $v = strtolower(trim((string) $v));
        if ($v === '') {
            return null;
        }

        return match ($v) {
            'ya', 'y', '1', 'true', 'yes', 't' => true,
            'tidak', 'n', '0', 'false', 'no', 'f' => false,
            default => null,
        };
    }

    protected static function date(?string $v): ?string
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'Y/m/d', 'd.m.Y'] as $f) {
            $d = \DateTimeImmutable::createFromFormat('!'.$f, $v);
            if ($d && $d->format($f) === $v) {
                return $d->format('Y-m-d');
            }
        }

        return null;
    }

    protected static function norm(?string $v): string
    {
        return strtolower(trim((string) $v));
    }
}
