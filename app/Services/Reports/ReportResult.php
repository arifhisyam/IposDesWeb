<?php

namespace App\Services\Reports;

/**
 * Hasil laporan yang netral terhadap format: dipakai oleh preview tabel, cetak, dan CSV.
 *
 * columns : [{key,label,type(text|date|money|qty|int|pct),sum?}]
 * sections: [{title|null, rows:[...], subtotal:{key:val}|null}]
 * grand   : {key:val}|null
 * chart   : {type(bar|hbar|line), labels:[], series:[{name,data:[]}] }|null
 */
class ReportResult
{
    public function __construct(
        public array $columns,
        public array $sections,
        public ?array $grand = null,
        public ?array $chart = null,
        public array $notes = [],
    ) {}

    /**
     * @param  array<int,array>  $rows
     * @param  string|null  $groupBy  kunci baris yang dipakai sebagai judul seksi (baris sudah harus terurut per grup)
     */
    public static function table(array $columns, iterable $rows, ?string $groupBy = null, ?callable $groupTitle = null): self
    {
        $sumKeys = array_values(array_map(fn ($c) => $c['key'], array_filter($columns, fn ($c) => ! empty($c['sum']))));
        $sections = [];
        $grand = array_fill_keys($sumKeys, 0.0);
        $current = null;

        foreach ($rows as $row) {
            $row = (array) $row;
            $title = $groupBy === null ? null : (string) ($groupTitle ? $groupTitle($row) : ($row[$groupBy] ?? ''));
            if ($current === null || $current['title'] !== $title) {
                if ($current !== null) {
                    $sections[] = $current;
                }
                $current = ['title' => $title, 'rows' => [], 'subtotal' => $sumKeys ? array_fill_keys($sumKeys, 0.0) : null];
            }
            foreach ($sumKeys as $k) {
                $v = (float) ($row[$k] ?? 0);
                $current['subtotal'][$k] += $v;
                $grand[$k] += $v;
            }
            $current['rows'][] = $row;
        }
        if ($current !== null) {
            $sections[] = $current;
        }
        if ($groupBy === null) {
            // tanpa grup: subtotal seksi tunggal tidak ditampilkan (cukup grand total)
            foreach ($sections as &$s) {
                $s['subtotal'] = null;
            }
            unset($s);
        }
        foreach ($sections as &$s) {
            if ($s['subtotal']) {
                $s['subtotal'] = array_map(fn ($v) => round($v, 4), $s['subtotal']);
            }
        }
        unset($s);

        return new self($columns, $sections, $sumKeys ? array_map(fn ($v) => round($v, 4), $grand) : null);
    }

    public function withChart(array $chart): self
    {
        $this->chart = $chart;

        return $this;
    }

    public function toArray(): array
    {
        return [
            'columns' => $this->columns,
            'sections' => $this->sections,
            'grand' => $this->grand,
            'chart' => $this->chart,
            'notes' => $this->notes,
            'row_count' => array_sum(array_map(fn ($s) => count($s['rows']), $this->sections)),
        ];
    }

    /** Baris datar (judul seksi + baris + subtotal + grand total) untuk CSV. */
    public function flatRows(): array
    {
        $out = [];
        $keys = array_column($this->columns, 'key');
        foreach ($this->sections as $s) {
            if ($s['title'] !== null && $s['title'] !== '') {
                $out[] = array_merge([$s['title']], array_fill(0, count($keys) - 1, ''));
            }
            foreach ($s['rows'] as $r) {
                $out[] = array_map(fn ($k) => $r[$k] ?? '', $keys);
            }
            if ($s['subtotal'] && $s['title'] !== null) {
                $out[] = array_map(fn ($k, $i) => $i === 0 ? 'Subtotal' : ($s['subtotal'][$k] ?? ''), $keys, array_keys($keys));
            }
        }
        if ($this->grand) {
            $out[] = array_map(fn ($k, $i) => $i === 0 ? 'Grand Total' : ($this->grand[$k] ?? ''), $keys, array_keys($keys));
        }

        return $out;
    }
}
