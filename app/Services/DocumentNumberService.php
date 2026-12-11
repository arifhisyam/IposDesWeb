<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Penomoran dokumen. Bawaan iPos 4.0: 0001/BL/UTM/1226 (urut/prefix/kantor/bulanTahun, reset bulanan).
 * Format dapat diubah per modul + dept/gudang lewat Pengaturan Nomor Transaksi (TransactionNumberService).
 * Counter dinaikkan di dalam transaksi dengan lockForUpdate; indeks unik (prefix, kantor, periode) menjaga keunikan.
 */
class DocumentNumberService
{
    public function __construct(private readonly TransactionNumberService $formats = new TransactionNumberService) {}

    public function peek(string $prefix, ?string $kantor = null, ?Carbon $date = null): string
    {
        $kantor = $kantor ?: 'UTM';
        $date ??= now();
        $s = $this->formats->settings($prefix, $kantor);
        $periode = TransactionNumberService::periodKey($s['reset'], $date);
        $last = (int) DB::table('document_counters')->where(compact('prefix', 'kantor', 'periode'))->value('last');

        return $this->formats->render($s['parts'], $s['digit'], $last + 1, $kantor, $date);
    }

    public function next(string $prefix, ?string $kantor = null, ?Carbon $date = null): string
    {
        $kantor = $kantor ?: 'UTM';
        $date ??= now();

        return DB::transaction(function () use ($prefix, $kantor, $date) {
            $s = $this->formats->settings($prefix, $kantor);
            $periode = TransactionNumberService::periodKey($s['reset'], $date);
            $row = DB::table('document_counters')->where(compact('prefix', 'kantor', 'periode'))->lockForUpdate()->first();
            if (! $row) {
                DB::table('document_counters')->insert(compact('prefix', 'kantor', 'periode') + ['last' => 1, 'created_at' => now(), 'updated_at' => now()]);
                $n = 1;
            } else {
                $n = $row->last + 1;
                DB::table('document_counters')->where('id', $row->id)->update(['last' => $n, 'updated_at' => now()]);
            }

            return $this->formats->render($s['parts'], $s['digit'], $n, $kantor, $date);
        });
    }
}
