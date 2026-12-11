<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Format: 0001/BL/UTM/1226  (urut/prefix/kantor/bulanTahun) - sesuai iPos 4.0.
 * Counter di-reset tiap bulan per prefix + kantor.
 */
class DocumentNumberService
{
    public function peek(string $prefix, ?string $kantor = null, ?Carbon $date = null): string
    {
        [$kantor, $periode] = $this->keys($kantor, $date);
        $last = (int) DB::table('document_counters')->where(compact('prefix', 'kantor', 'periode'))->value('last');

        return $this->format($last + 1, $prefix, $kantor, $periode);
    }

    public function next(string $prefix, ?string $kantor = null, ?Carbon $date = null): string
    {
        [$kantor, $periode] = $this->keys($kantor, $date);

        return DB::transaction(function () use ($prefix, $kantor, $periode) {
            $row = DB::table('document_counters')->where(compact('prefix', 'kantor', 'periode'))->lockForUpdate()->first();
            if (! $row) {
                DB::table('document_counters')->insert(compact('prefix', 'kantor', 'periode') + ['last' => 1, 'created_at' => now(), 'updated_at' => now()]);
                $n = 1;
            } else {
                $n = $row->last + 1;
                DB::table('document_counters')->where('id', $row->id)->update(['last' => $n, 'updated_at' => now()]);
            }

            return $this->format($n, $prefix, $kantor, $periode);
        });
    }

    private function keys(?string $kantor, ?Carbon $date): array
    {
        return [$kantor ?: 'UTM', ($date ?? now())->format('my')];
    }

    private function format(int $n, string $prefix, string $kantor, string $periode): string
    {
        return sprintf('%04d/%s/%s/%s', $n, $prefix, $kantor, $periode);
    }
}
