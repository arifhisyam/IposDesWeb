<?php

namespace App\Services;

use App\Services\AccountAccessService;
use App\Models\Account;
use App\Models\Journal;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Jurnal Umum manual / penyesuaian (source_type = manual). Jurnal otomatis dari modul lain TIDAK
 * dapat diubah atau dihapus di sini; ubahlah lewat dokumen sumbernya.
 *
 * Keseimbangan Debit = Kredit dibandingkan dalam satuan sen (integer), bukan float mentah.
 */
class ManualJournalService
{
    public const PREFIX = 'JU';

    public function __construct(
        private readonly JournalPostingService $journal,
        private readonly DocumentNumberService $numbers,
        private readonly PeriodLockService $locks,
    ) {}

    public static function cents(mixed $v): int
    {
        return (int) round(((float) $v) * 100);
    }

    /**
     * @param  array{tanggal:string, keterangan?:?string, lines:array<int,array{account_kode:string,keterangan?:?string,debit?:mixed,kredit?:mixed}>}  $data
     */
    public function create(array $data, ?User $user = null): Journal
    {
        $lines = $this->normalize($data['lines'] ?? []);
        app(AccountAccessService::class)->assertAllowed($user, array_column($lines, 'account_kode'), 'lines');
        $tanggal = Carbon::parse($data['tanggal'])->startOfDay();

        return DB::transaction(function () use ($data, $user, $lines, $tanggal) {
            $kantor = $user?->location_code ?: 'UTM';

            return $this->store([
                'no_transaksi' => $this->numbers->next(self::PREFIX, $kantor, $tanggal),
                'tanggal' => $tanggal->toDateString(), 'kantor' => $kantor,
                'keterangan' => $data['keterangan'] ?? null, 'created_by' => $user?->id,
            ], $lines);
        });
    }

    public function update(Journal $journal, array $data, ?User $user = null): Journal
    {
        $this->assertManual($journal);
        $lines = $this->normalize($data['lines'] ?? []);
        $access = app(AccountAccessService::class);
        $access->assertAllowed($user, array_column($lines, 'account_kode'), 'lines');
        $access->assertAllowed($user, $journal->lines()->pluck('account_kode'), 'lines'); // jurnal lama juga harus boleh diakses
        $tanggal = Carbon::parse($data['tanggal'])->startOfDay();

        return DB::transaction(function () use ($journal, $data, $user, $lines, $tanggal) {
            $this->locks->assertOpen($journal->tanggal); // tanggal lama
            $header = [
                'no_transaksi' => $journal->no_transaksi, 'tanggal' => $tanggal->toDateString(), 'kantor' => $journal->kantor,
                'keterangan' => $data['keterangan'] ?? null, 'created_by' => $journal->created_by, 'updated_by' => $user?->id,
            ];
            $journal->delete();

            return $this->store($header, $lines);
        });
    }

    public function delete(Journal $journal): void
    {
        $this->assertManual($journal);
        DB::transaction(function () use ($journal) {
            $this->locks->assertOpen($journal->tanggal);
            $journal->delete();
        });
    }

    public function assertManual(Journal $journal): void
    {
        if ($journal->source_type !== JournalPostingService::SRC_MANUAL) {
            throw ValidationException::withMessages([
                'jurnal' => "Jurnal {$journal->no_transaksi} dibuat otomatis oleh modul lain. Ubah atau hapus lewat dokumen sumbernya.",
            ]);
        }
    }

    private function store(array $header, array $lines): Journal
    {
        $payload = array_map(fn ($l) => [
            'akun' => $l['account_kode'], 'debit' => $l['debit'], 'kredit' => $l['kredit'], 'keterangan' => $l['keterangan'],
        ], $lines);

        $journal = $this->journal->post($header + [
            'jenis' => 'MANUAL', 'source_type' => JournalPostingService::SRC_MANUAL, 'source_id' => 0,
        ], $payload) ?? throw ValidationException::withMessages(['lines' => 'Jurnal tidak boleh bernilai nol.']);

        // Jurnal manual menjadi sumbernya sendiri.
        $journal->update(['source_id' => $journal->id, 'updated_by' => $header['updated_by'] ?? null]);

        return $journal->fresh('lines');
    }

    /** @return array<int,array{account_kode:string,keterangan:?string,debit:float,kredit:float}> */
    private function normalize(array $raw): array
    {
        $lines = [];
        foreach ($raw as $l) {
            $kode = trim((string) ($l['account_kode'] ?? ''));
            $d = self::cents($l['debit'] ?? 0);
            $k = self::cents($l['kredit'] ?? 0);
            if ($kode === '' && $d === 0 && $k === 0) {
                continue;
            }
            $lines[] = ['account_kode' => $kode, 'keterangan' => ($l['keterangan'] ?? null) ?: null, 'd' => $d, 'k' => $k];
        }
        if (count($lines) < 2) {
            throw ValidationException::withMessages(['lines' => 'Jurnal minimal terdiri dari dua baris akun.']);
        }

        $valid = Account::query()->detail()->whereIn('kode', array_column($lines, 'account_kode'))->pluck('kode')->flip();
        foreach ($lines as $i => $l) {
            $n = $i + 1;
            if (! isset($valid[$l['account_kode']])) {
                throw ValidationException::withMessages(['lines' => "Baris {$n}: akun {$l['account_kode']} tidak ditemukan / bukan akun detail aktif."]);
            }
            if ($l['d'] < 0 || $l['k'] < 0) {
                throw ValidationException::withMessages(['lines' => "Baris {$n}: nilai tidak boleh negatif."]);
            }
            if (($l['d'] > 0) === ($l['k'] > 0)) {
                throw ValidationException::withMessages(['lines' => "Baris {$n}: isi salah satu sisi saja, Debit atau Kredit."]);
            }
        }

        $debit = array_sum(array_column($lines, 'd'));
        $kredit = array_sum(array_column($lines, 'k'));
        if ($debit !== $kredit) {
            throw ValidationException::withMessages([
                'lines' => 'Jurnal tidak seimbang: Total Debit '.number_format($debit / 100, 2, ',', '.').' tidak sama dengan Total Kredit '.number_format($kredit / 100, 2, ',', '.').'.',
            ]);
        }

        return array_map(fn ($l) => [
            'account_kode' => $l['account_kode'], 'keterangan' => $l['keterangan'], 'debit' => $l['d'] / 100, 'kredit' => $l['k'] / 100,
        ], $lines);
    }
}
