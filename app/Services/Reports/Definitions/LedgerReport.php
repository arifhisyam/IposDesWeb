<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\Ledger;
use App\Services\Reports\ReportDefinition;

/** Dasar laporan hutang/piutang (Fase 7B): memilih sisi (hutang = supplier, piutang = pelanggan). */
abstract class LedgerReport extends ReportDefinition
{
    protected Ledger $ledger;

    public function __construct(public readonly string $kind)
    {
        $this->ledger = new Ledger($kind);
    }

    abstract protected function slug(): string;

    public function key(): string
    {
        return $this->slug().'-'.$this->kind;
    }

    public function permission(): string
    {
        return 'laporan.hutang_piutang';
    }

    protected function h(): bool
    {
        return $this->kind === Ledger::HUTANG;
    }

    protected function pihakLabel(): string
    {
        return $this->ledger->partyLabel;
    }

    protected function pihakFields(): array
    {
        $src = $this->h() ? 'suppliers' : 'customers';

        return [
            ['name' => 'pihak_dari', 'label' => $this->pihakLabel(), 'type' => 'select', 'source' => $src, 'blank' => '(Semua)'],
            ['name' => 'pihak_sampai', 'label' => 's/d', 'type' => 'select', 'source' => $src, 'blank' => '(Semua)', 'hidden_label' => true],
        ];
    }

    protected function sampaiField(string $label = 'Sampai Tgl'): array
    {
        return ['name' => 'sampai', 'label' => $label, 'type' => 'date', 'default' => now()->toDateString(), 'note' => 'periode_akuntansi'];
    }

    protected function periodeDari(): array
    {
        return [
            ['name' => 'dari', 'label' => 'Periode', 'type' => 'date', 'default' => now()->startOfMonth()->toDateString()],
            ['name' => 'sampai', 'label' => 's/d', 'type' => 'date', 'default' => now()->toDateString(), 'hidden_label' => true],
        ];
    }

    protected function asOf(array $f): string
    {
        return Ledger::iso($f['sampai'] ?? null, now()->toDateString());
    }

    protected function pihakCols(): array
    {
        return [
            ['key' => 'pihak_kode', 'label' => 'Kode '.$this->pihakLabel(), 'type' => 'text'],
            ['key' => 'pihak_nama', 'label' => $this->pihakLabel(), 'type' => 'text'],
        ];
    }

    protected function judul(string $base): string
    {
        return $base.' '.($this->h() ? 'Hutang' : 'Piutang');
    }
}
