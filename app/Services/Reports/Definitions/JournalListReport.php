<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\ReportDefinition;
use App\Services\Reports\ReportResult;
use Illuminate\Support\Facades\DB;

/** Daftar Jurnal (Laporan/68) dan Analisa Jurnal yang Tidak Seimbang (Laporan/69). */
class JournalListReport extends ReportDefinition
{
    public function __construct(public readonly bool $unbalanced = false) {}

    public function key(): string { return $this->unbalanced ? 'jurnal-tidak-seimbang' : 'daftar-jurnal'; }
    public function title(): string { return $this->unbalanced ? 'Analisa Jurnal yang Tidak Seimbang' : 'Daftar Jurnal'; }
    public function permission(): string { return 'laporan.keuangan'; }
    public function variants(): array { return [$this->unbalanced ? 'selisih' : 'daftar' => $this->title()]; }
    public function fields(): array
    {
        return $this->unbalanced
            ? array_merge(self::periodeFields(), [
                ['name' => 'no_dari', 'label' => 'No Transaksi', 'type' => 'text'],
                ['name' => 'no_sampai', 'label' => 's/d', 'type' => 'text', 'hidden_label' => true],
                ['name' => 'info', 'label' => '', 'type' => 'info', 'text' => 'Lakukan Proses Bulanan apabila Jurnal belum terposting. Apabila ada yang tidak seimbang silahkan hubungi administrator untuk konsultasi.']])
            : self::periodeFields();
    }

    public function build(array $f, string $variant): ReportResult
    {
        $q = DB::table('journals as j')->join('journal_lines as l', 'l.journal_id', '=', 'j.id')->join('accounts as a', 'a.kode', '=', 'l.account_kode');
        $this->periode($q, 'j.tanggal', $f);
        if ($this->unbalanced) {
            $this->rentang($q, 'j.no_transaksi', $f['no_dari'] ?? null, $f['no_sampai'] ?? null);
        }
        if (($boleh = $this->allowedAccounts($f)) !== null) {
            // Hanya jurnal yang menyentuh akun yang boleh dilihat; daftar menampilkan baris akun tersebut.
            $q->whereIn('j.id', DB::table('journal_lines')->whereIn('account_kode', $boleh)->select('journal_id'));
            $this->unbalanced || $q->whereIn('l.account_kode', $boleh);
        }

        if ($this->unbalanced) {
            $rows = $q->groupBy('j.id', 'j.no_transaksi', 'j.tanggal', 'j.jenis', 'j.keterangan')->havingRaw('ABS(SUM(l.debit) - SUM(l.kredit)) >= 0.005')
                ->orderBy('j.tanggal')->orderBy('j.no_transaksi')
                ->get(['j.no_transaksi', 'j.tanggal', 'j.jenis', 'j.keterangan', DB::raw('SUM(l.debit) as debit'), DB::raw('SUM(l.kredit) as kredit')])
                ->map(function ($r) {
                    $a = $this->castRow($r);
                    $a['selisih'] = round($a['debit'] - $a['kredit'], 2);

                    return $a;
                })->all();

            return ReportResult::table([
                ['key' => 'no_transaksi', 'label' => 'No Jurnal', 'type' => 'text'], ['key' => 'tanggal', 'label' => 'Tanggal', 'type' => 'date'],
                ['key' => 'jenis', 'label' => 'Jenis', 'type' => 'text'], ['key' => 'keterangan', 'label' => 'Keterangan', 'type' => 'text'],
                ['key' => 'debit', 'label' => 'Debit', 'type' => 'money', 'sum' => true], ['key' => 'kredit', 'label' => 'Kredit', 'type' => 'money', 'sum' => true],
                ['key' => 'selisih', 'label' => 'Selisih', 'type' => 'money', 'sum' => true],
            ], $rows);
        }

        $rows = $q->orderBy('j.tanggal')->orderBy('j.no_transaksi')->orderBy('l.id')
            ->get(['j.id', 'j.no_transaksi', 'j.tanggal', 'j.jenis', 'j.keterangan as ket_jurnal', 'l.account_kode', 'a.nama as akun', 'l.keterangan', 'l.debit', 'l.kredit'])
            ->map(fn ($r) => $this->castRow($r))->all();

        return ReportResult::table([
            ['key' => 'account_kode', 'label' => 'Kode Akun', 'type' => 'text'], ['key' => 'akun', 'label' => 'Nama Akun', 'type' => 'text'],
            ['key' => 'keterangan', 'label' => 'Keterangan', 'type' => 'text'],
            ['key' => 'debit', 'label' => 'Debit', 'type' => 'money', 'sum' => true], ['key' => 'kredit', 'label' => 'Kredit', 'type' => 'money', 'sum' => true],
        ], $rows, 'id', fn ($r) => $r['no_transaksi'].' - '.substr((string) $r['tanggal'], 0, 10).' - '.$r['jenis'].($r['ket_jurnal'] ? ' - '.$r['ket_jurnal'] : ''));
    }
}
