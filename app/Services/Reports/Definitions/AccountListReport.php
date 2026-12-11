<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\ReportDefinition;
use App\Services\Reports\ReportResult;
use Illuminate\Support\Facades\DB;

/** Daftar Perkiraan (Laporan/59): bagan akun, dapat dibatasi ke satu akun beserta turunannya. */
class AccountListReport extends ReportDefinition
{
    public function key(): string { return 'daftar-perkiraan'; }
    public function title(): string { return 'Daftar Perkiraan'; }
    public function permission(): string { return 'laporan.keuangan'; }
    public function variants(): array { return ['daftar' => 'Daftar Perkiraan']; }

    public function fields(): array
    {
        return [['name' => 'akun', 'label' => 'Akun', 'type' => 'select', 'source' => 'accounts', 'blank' => '(Semua)']];
    }

    public function build(array $f, string $variant): ReportResult
    {
        $all = DB::table('accounts')->orderBy('kode')->get();
        $keep = null;
        if (($f['akun'] ?? '') !== '') {
            $keep = [$f['akun'] => true];
            foreach ($all as $a) {   // urut kode: induk selalu sebelum turunan
                if ($a->parent_kode && isset($keep[$a->parent_kode])) {
                    $keep[$a->kode] = true;
                }
            }
        }
        $rows = [];
        foreach ($all as $a) {
            if ($keep !== null && ! isset($keep[$a->kode])) {
                continue;
            }
            $rows[] = ['kode' => $a->kode, 'nama' => $a->nama, 'kelompok' => $a->kelompok, 'saldo_normal' => $a->saldo_normal === 'D' ? 'Debit' : 'Kredit',
                'jenis' => $a->is_header ? 'Header' : 'Detail', 'status' => $a->is_active ? 'Aktif' : 'Nonaktif', 'induk' => $a->parent_kode ?? ''];
        }

        return ReportResult::table([
            ['key' => 'kode', 'label' => 'Kode Akun', 'type' => 'text'], ['key' => 'nama', 'label' => 'Nama Akun', 'type' => 'text'],
            ['key' => 'kelompok', 'label' => 'Kelompok', 'type' => 'text'], ['key' => 'saldo_normal', 'label' => 'Saldo Normal', 'type' => 'text'],
            ['key' => 'jenis', 'label' => 'Jenis', 'type' => 'text'], ['key' => 'induk', 'label' => 'Induk', 'type' => 'text'], ['key' => 'status', 'label' => 'Status', 'type' => 'text'],
        ], $rows);
    }
}
