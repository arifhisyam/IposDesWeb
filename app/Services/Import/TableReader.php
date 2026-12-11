<?php

namespace App\Services\Import;

use Illuminate\Validation\ValidationException;

/** Pembaca file impor: CSV (pemisah , ; atau tab) dan dump SQL (INSERT INTO ... VALUES ...). */
class TableReader
{
    public const MAX_BYTES = 5 * 1024 * 1024;

    public const MAX_ROWS = 20000;

    /** @return array<string, array{headers:array<int,string>, rows:array<int,array<int,?string>>}> nama tabel => data (CSV: satu tabel "csv") */
    public function read(string $path, string $ext): array
    {
        if (! is_file($path) || filesize($path) > self::MAX_BYTES) {
            $this->fail('File tidak ditemukan atau lebih besar dari 5 MB.');
        }
        $raw = (string) file_get_contents($path);
        $raw = $this->utf8($raw);

        return match (strtolower($ext)) {
            'csv', 'txt' => ['csv' => $this->csv($raw)],
            'sql' => $this->sql($raw, true),
            default => $this->fail('Format file tidak didukung. Gunakan CSV atau SQL (hasil simpan Excel sebagai CSV).'),
        };
    }

    private function utf8(string $raw): string
    {
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;

        return mb_check_encoding($raw, 'UTF-8') ? $raw : (string) mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
    }

    private function csv(string $raw): array
    {
        $firstLine = strtok($raw, "\n") ?: '';
        $delims = [';' => substr_count($firstLine, ';'), ',' => substr_count($firstLine, ','), "\t" => substr_count($firstLine, "\t")];
        arsort($delims);
        $delim = array_key_first($delims);

        $h = fopen('php://temp', 'r+');
        fwrite($h, $raw);
        rewind($h);
        $headers = null;
        $rows = [];
        while (($r = fgetcsv($h, 0, $delim, '"', '')) !== false) {
            if ($r === [null] || ! array_filter($r, fn ($v) => trim((string) $v) !== '')) {
                continue;
            }
            $r = array_map(fn ($v) => $v === null ? null : trim((string) $v), $r);
            if ($headers === null) {
                $headers = $r;

                continue;
            }
            $rows[] = $r;
            if (count($rows) > self::MAX_ROWS) {
                $this->fail('Jumlah baris melebihi '.self::MAX_ROWS.'.');
            }
        }
        fclose($h);
        if ($headers === null) {
            $this->fail('File kosong.');
        }

        return ['headers' => $headers, 'rows' => $rows];
    }

    /** @param  bool  $backslash  true = gaya MySQL (\\ sebagai escape); false = SQLite (hanya '' sebagai escape) */
    public function sql(string $raw, bool $backslash = true): array
    {
        $tables = [];
        $len = strlen($raw);
        $pos = 0;
        while (preg_match('/INSERT\s+(?:IGNORE\s+)?INTO\s+[`"\[]?([\w.]+)[`"\]]?\s*\(([^)]*)\)\s*VALUES\s*/i', $raw, $m, PREG_OFFSET_CAPTURE, $pos)) {
            $table = strtolower($m[1][0]);
            $cols = array_map(fn ($c) => trim($c, " `\"[]\t\r\n"), explode(',', $m[2][0]));
            $pos = $m[0][1] + strlen($m[0][0]);
            $tables[$table]['headers'] ??= $cols;
            while ($pos < $len) {
                while ($pos < $len && ctype_space($raw[$pos])) {
                    $pos++;
                }
                if ($pos >= $len || $raw[$pos] !== '(') {
                    break;
                }
                $pos++;
                $row = [];
                while ($pos < $len) {
                    while ($pos < $len && ctype_space($raw[$pos])) {
                        $pos++;
                    }
                    if ($raw[$pos] === "'") {
                        $pos++;
                        $v = '';
                        while ($pos < $len) {
                            $c = $raw[$pos];
                            if ($backslash && $c === '\\' && $pos + 1 < $len) {
                                $v .= $raw[$pos + 1];
                                $pos += 2;
                            } elseif ($c === "'" && ($raw[$pos + 1] ?? '') === "'") {
                                $v .= "'";
                                $pos += 2;
                            } elseif ($c === "'") {
                                $pos++;
                                break;
                            } else {
                                $v .= $c;
                                $pos++;
                            }
                        }
                        $row[] = $v;
                    } else {
                        $start = $pos;
                        while ($pos < $len && $raw[$pos] !== ',' && $raw[$pos] !== ')') {
                            $pos++;
                        }
                        $tok = trim(substr($raw, $start, $pos - $start));
                        $row[] = strtoupper($tok) === 'NULL' ? null : $tok;
                    }
                    while ($pos < $len && ctype_space($raw[$pos])) {
                        $pos++;
                    }
                    if (($raw[$pos] ?? ')') === ',') {
                        $pos++;

                        continue;
                    }
                    $pos++; // ')'
                    break;
                }
                $tables[$table]['rows'][] = array_pad(array_slice($row, 0, count($tables[$table]['headers'])), count($tables[$table]['headers']), null);
                if (count($tables[$table]['rows']) > self::MAX_ROWS) {
                    $this->fail('Jumlah baris melebihi '.self::MAX_ROWS.'.');
                }
                while ($pos < $len && ctype_space($raw[$pos])) {
                    $pos++;
                }
                if (($raw[$pos] ?? '') === ',') {
                    $pos++;

                    continue;
                }
                break;
            }
        }
        if (! $tables) {
            $this->fail('Tidak ada perintah INSERT INTO ... (kolom) VALUES ... pada file SQL.');
        }

        return array_map(fn ($t) => ['headers' => $t['headers'], 'rows' => $t['rows'] ?? []], $tables);
    }

    private function fail(string $msg): never
    {
        throw ValidationException::withMessages(['file' => $msg]);
    }
}
