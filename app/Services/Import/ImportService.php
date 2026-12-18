<?php

namespace App\Services\Import;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Import data (Fase 8B): langkah 1 PREVIEW (baca + validasi, tanpa menulis), langkah 2 COMMIT (validasi ulang
 * lalu tulis semua dalam satu transaksi; gagal = rollback penuh). File disimpan sementara dengan token acak.
 */
class ImportService
{
    /** Urutan commit: master dulu, saldo awal sesudahnya. */
    public const ORDER = ['supplier', 'pelanggan', 'item', 'saldo_hutang', 'saldo_piutang', 'saldo_item'];

    private const DIR = 'imports';

    public function __construct(private readonly TableReader $reader = new TableReader) {}

    /** @return array<string,ImportDefinition> */
    public function definitions(): array
    {
        $defs = [new PartnerImport(false), new PartnerImport(true), new ItemImport, new OpeningBalanceImport(false), new OpeningBalanceImport(true), new OpeningStockImport];

        return collect($defs)->keyBy(fn (ImportDefinition $d) => $d->key())->all();
    }

    public function definition(string $key): ImportDefinition
    {
        return $this->definitions()[$key] ?? throw ValidationException::withMessages(['entity' => 'Jenis impor tidak dikenal.']);
    }

    /** Isi file contoh (CSV titik-koma, UTF-8 BOM) agar langsung terbuka benar di Excel Indonesia. */
    public function templateCsv(string $entity): string
    {
        $cols = $this->definition($entity)->columns();
        $out = fopen('php://temp', 'r+');
        fputcsv($out, array_column($cols, 'label'), ';', '"', '');
        fputcsv($out, array_column($cols, 'sample'), ';', '"', '');
        rewind($out);

        return "\xEF\xBB\xBF".stream_get_contents($out);
    }

    /**
     * @param  array<int,string>  $entities  CSV: tepat satu jenis; SQL: satu atau lebih jenis
     */
    public function preview(UploadedFile $file, array $entities): array
    {
        $entities = $this->normalizeEntities($entities);
        $ext = strtolower($file->getClientOriginalExtension());
        if ($ext === 'csv' && count($entities) !== 1) {
            throw ValidationException::withMessages(['entities' => 'File CSV hanya berisi satu jenis data. Pilih satu jenis.']);
        }
        $token = bin2hex(random_bytes(20));
        $path = $file->storeAs(self::DIR, "{$token}.{$ext}", 'local');

        try {
            $result = $this->analyse(Storage::disk('local')->path($path), $ext, $entities);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }
        $result['token'] = $token;
        $result['can_commit'] = collect($result['sections'])->sum('error_count') === 0 && collect($result['sections'])->sum('valid_count') > 0;

        return $result;
    }

    public function commit(string $token, array $entities, ?User $user = null): array
    {
        $entities = $this->normalizeEntities($entities);
        [$path, $ext] = $this->locate($token);
        $analysis = $this->analyse($path, $ext, $entities, true);

        $errors = collect($analysis['sections'])->sum('error_count');
        $valid = collect($analysis['sections'])->sum('valid_count');
        if ($errors > 0 || $valid === 0) {
            throw ValidationException::withMessages(['file' => $errors > 0 ? "Masih ada {$errors} baris yang tidak valid. Perbaiki file lalu ulangi preview." : 'Tidak ada baris yang dapat diimpor.']);
        }

        $counts = DB::transaction(function () use ($analysis, $user) {
            $counts = [];
            foreach (self::ORDER as $key) {
                if (isset($analysis['_valid'][$key])) {
                    $counts[$key] = $this->definition($key)->commit($analysis['_valid'][$key], $user);
                }
            }

            return $counts;
        });
        Storage::disk('local')->delete(self::DIR.'/'.basename($path));

        return $counts;
    }

    public function discard(string $token): void
    {
        try {
            [$path] = $this->locate($token);
            Storage::disk('local')->delete(self::DIR.'/'.basename($path));
        } catch (ValidationException) {
        }
    }

    // ---------------------------------------------------------------- internals

    private function normalizeEntities(array $entities): array
    {
        $entities = array_values(array_unique(array_filter($entities)));
        if (! $entities) {
            throw ValidationException::withMessages(['entities' => 'Pilih minimal satu jenis data.']);
        }
        foreach ($entities as $e) {
            $this->definition($e);
        }

        return array_values(array_intersect(self::ORDER, $entities));
    }

    private function locate(string $token): array
    {
        if (! preg_match('/^[a-f0-9]{40}$/', $token)) {
            throw ValidationException::withMessages(['file' => 'Token impor tidak valid.']);
        }
        foreach (['csv', 'sql', 'txt'] as $ext) {
            $p = Storage::disk('local')->path(self::DIR."/{$token}.{$ext}");
            if (is_file($p)) {
                return [$p, $ext];
            }
        }
        throw ValidationException::withMessages(['file' => 'File impor sudah kedaluwarsa. Unggah ulang file Anda.']);
    }

    private function analyse(string $path, string $ext, array $entities, bool $keepValid = false): array
    {
        $tables = $this->reader->read($path, $ext);
        $sections = $validBy = [];
        $ctx = [];

        foreach ($entities as $key) { // urutan ORDER: master dulu agar kode barunya dikenal saldo awal
            $def = $this->definition($key);
            $table = $this->pickTable($tables, $def, $ext);
            $mapped = $this->mapRows($def, $table['headers'], $table['rows']);
            if (isset($mapped['error'])) {
                $sections[] = ['entity' => $key, 'title' => $def->title(), 'total' => count($table['rows']), 'valid_count' => 0, 'error_count' => 1,
                    'errors' => [['row' => 1, 'message' => $mapped['error']]], 'preview' => [], 'columns' => array_column($def->columns(), 'label')];

                continue;
            }
            $res = $def->validate($mapped['rows'], $ctx);
            $ctx[$key] = $def->providedCodes($res['valid']);
            $validBy[$key] = $res['valid'];
            $labels = array_column($def->columns(), 'label');
            $sections[] = [
                'entity' => $key, 'title' => $def->title(), 'total' => count($mapped['rows']), 'valid_count' => count($res['valid']), 'error_count' => count($res['errors']),
                'errors' => array_slice($res['errors'], 0, 200), 'columns' => $labels,
                'preview' => array_map(fn ($r) => array_map(fn ($k) => $r[$k] ?? '', array_keys($def->columns())), array_slice($mapped['rows'], 0, 20)),
            ];
        }
        $out = ['sections' => $sections];
        $keepValid && $out['_valid'] = $validBy;

        return $out;
    }

    private function pickTable(array $tables, ImportDefinition $def, string $ext): array
    {
        if ($ext !== 'sql') {
            return reset($tables);
        }
        foreach ($tables as $name => $t) {
            foreach ($def->tableHints() as $hint) {
                if (str_contains($name, $hint)) {
                    // "supplier" tidak boleh menangkap tabel hutang/piutang dan sebaliknya
                    if (in_array($def->key(), ['supplier', 'pelanggan'], true) && (str_contains($name, 'hutang') || str_contains($name, 'piutang'))) {
                        continue;
                    }

                    return $t;
                }
            }
        }

        return ['headers' => [], 'rows' => []];
    }

    /** Petakan header file → key kolom (cocok pada label, key, atau alias; abaikan huruf/spasi/simbol). */
    private function mapRows(ImportDefinition $def, array $headers, array $rows): array
    {
        $norm = fn ($s) => preg_replace('/[^a-z0-9]/', '', strtolower((string) $s));
        $lookup = [];
        foreach ($def->columns() as $key => $c) {
            foreach (array_merge([$key, $c['label']], $c['aliases'] ?? []) as $name) {
                $lookup[$norm($name)] = $key;
            }
        }
        $index = [];
        foreach ($headers as $i => $h) {
            if (isset($lookup[$norm($h)]) && ! isset($index[$lookup[$norm($h)]])) {
                $index[$lookup[$norm($h)]] = $i;
            }
        }
        $missing = collect($def->columns())->filter(fn ($c, $k) => $c['required'] && ! isset($index[$k]))->pluck('label');
        if ($missing->isNotEmpty()) {
            return ['error' => 'Kolom wajib tidak ditemukan di file: '.$missing->implode(', ').'. Gunakan Contoh File sebagai acuan.'];
        }
        $out = [];
        foreach ($rows as $n => $r) {
            $row = ['_row' => $n + 2];
            foreach ($index as $key => $i) {
                $row[$key] = $r[$i] ?? null;
            }
            $out[] = $row;
        }

        return ['rows' => $out];
    }
}
