<?php

namespace App\Services;

use App\Services\AccountAccessService;
use App\Models\Account;
use App\Models\AccountLink;
use App\Models\Bank;
use App\Models\CashTransaction;
use App\Models\EMoney;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Kas Masuk, Kas Keluar dan Transfer Kas. Setiap transaksi otomatis diposting menjadi jurnal
 * seimbang dengan referensi ke dokumen sumber (source_type = cash_transaction, source_id = id).
 *
 *  - Kas Masuk : Dr Kas/Bank,  Kr akun lawan (per baris).
 *  - Kas Keluar: Dr akun lawan (per baris), Kr Kas/Bank.
 *  - Transfer  : Dr akun tujuan, Kr akun asal (tidak boleh sama).
 */
class CashTransactionService
{
    public const PREFIX = [CashTransaction::MASUK => 'KM', CashTransaction::KELUAR => 'KK', CashTransaction::TRANSFER => 'KT'];

    public const JURNAL = [CashTransaction::MASUK => 'KAS_MASUK', CashTransaction::KELUAR => 'KAS_KELUAR', CashTransaction::TRANSFER => 'KAS_TRANSFER'];

    public function __construct(
        private readonly JournalPostingService $journal,
        private readonly DocumentNumberService $numbers,
        private readonly PeriodLockService $locks,
    ) {}

    /**
     * Akun yang boleh dipakai sebagai kas/bank: akun kas & bank bawaan (1-11xx, 1-12xx), pemetaan
     * kas/bank/e-money, dan akun yang dipasang pada master Bank / E-Money.
     *
     * @return array<int,string> kode akun
     */
    public function cashAccountCodes(): array
    {
        $codes = Account::query()->detail()->where('kelompok', 'ASET')
            ->where(fn ($q) => $q->where('kode', 'like', '1-11%')->orWhere('kode', 'like', '1-12%'))
            ->pluck('kode')->all();

        $linked = AccountLink::query()->whereIn('kunci', ['kas', 'bank', 'emoney'])->pluck('account_kode')->all();
        $banks = Bank::query()->whereNotNull('account_kode')->pluck('account_kode')->all();
        $emoney = EMoney::query()->whereNotNull('account_kode')->pluck('account_kode')->all();

        $all = array_values(array_unique([...$codes, ...$linked, ...$banks, ...$emoney]));

        return Account::query()->detail()->whereIn('kode', $all)->orderBy('kode')->pluck('kode')->all();
    }

    /**
     * @param  array{tanggal:string, account_kode:string, account_tujuan?:?string, keterangan?:?string, jumlah?:mixed, lines?:array}  $data
     */
    public function save(string $jenis, array $data, ?User $user = null, ?CashTransaction $existing = null): CashTransaction
    {
        if (! isset(self::PREFIX[$jenis])) {
            throw ValidationException::withMessages(['jenis' => 'Jenis transaksi kas tidak dikenal.']);
        }
        if ($existing && $existing->jenis !== $jenis) {
            abort(404);
        }

        $tanggal = Carbon::parse($data['tanggal'])->startOfDay();
        $cash = $this->cashAccountCodes();
        $akun = (string) ($data['account_kode'] ?? '');
        if (! in_array($akun, $cash, true)) {
            throw ValidationException::withMessages(['account_kode' => 'Akun kas/bank tidak valid.']);
        }

        $tujuan = null;
        $lines = [];
        if ($jenis === CashTransaction::TRANSFER) {
            $tujuan = (string) ($data['account_tujuan'] ?? '');
            if (! in_array($tujuan, $cash, true)) {
                throw ValidationException::withMessages(['account_tujuan' => 'Akun tujuan tidak valid.']);
            }
            if ($tujuan === $akun) {
                throw ValidationException::withMessages(['account_tujuan' => 'Akun asal dan akun tujuan tidak boleh sama.']);
            }
            $total = round((float) ($data['jumlah'] ?? 0), 2);
            if ($total <= 0) {
                throw ValidationException::withMessages(['jumlah' => 'Jumlah transfer harus lebih dari nol.']);
            }
        } else {
            $lines = $this->normalizeLines($data['lines'] ?? [], $akun);
            $total = round(array_sum(array_column($lines, 'jumlah')), 2);
        }

        // Akses Akun Buku Besar (Fase 8A): akun kas/bank dan akun lawan harus boleh dipakai user ini.
        $access = app(AccountAccessService::class);
        $access->assertAllowed($user, array_filter([$akun, $tujuan, ...array_column($lines, 'account_kode'), $existing?->account_kode, $existing?->account_tujuan]), 'account_kode');

        return DB::transaction(function () use ($jenis, $data, $user, $existing, $tanggal, $akun, $tujuan, $lines, $total) {
            // Periode terkunci: tanggal lama (yang diubah) maupun baru harus terbuka.
            $this->locks->assertOpen($tanggal);
            if ($existing) {
                $this->locks->assertOpen($existing->tanggal);
            }

            $kantor = $user?->location_code ?: 'UTM';
            $attrs = [
                'tanggal' => $tanggal->toDateString(), 'account_kode' => $akun, 'account_tujuan' => $tujuan,
                'keterangan' => $data['keterangan'] ?? null, 'mata_uang' => 'IDR', 'total' => $total,
            ];

            if ($existing) {
                $existing->update($attrs + ['updated_by' => $user?->id]);
                $tx = $existing;
                $tx->lines()->delete();
            } else {
                $tx = CashTransaction::query()->create($attrs + [
                    'jenis' => $jenis, 'kantor' => $kantor, 'created_by' => $user?->id,
                    'no_transaksi' => $this->numbers->next(self::PREFIX[$jenis], $kantor, $tanggal),
                ]);
            }
            if ($lines) {
                $tx->lines()->createMany($lines);
            }

            $this->post($tx->fresh('lines'), $user?->id);

            return $tx->fresh(['lines', 'account', 'destination']);
        });
    }

    public function delete(CashTransaction $tx): void
    {
        DB::transaction(function () use ($tx) {
            $this->locks->assertOpen($tx->tanggal);
            $this->journal->remove(JournalPostingService::SRC_CASH, $tx->id);
            $tx->delete(); // baris ikut terhapus (cascade)
        });
    }

    /** Posting ulang jurnal dokumen kas (hapus lalu buat kembali). */
    public function post(CashTransaction $tx, ?int $userId = null): void
    {
        $note = $tx->keterangan;
        $lines = match ($tx->jenis) {
            CashTransaction::MASUK => [
                ['akun' => $tx->account_kode, 'debit' => $tx->total, 'keterangan' => $note],
                ...$tx->lines->map(fn ($l) => ['akun' => $l->account_kode, 'kredit' => $l->jumlah, 'keterangan' => $l->keterangan ?: $note])->all(),
            ],
            CashTransaction::KELUAR => [
                ...$tx->lines->map(fn ($l) => ['akun' => $l->account_kode, 'debit' => $l->jumlah, 'keterangan' => $l->keterangan ?: $note])->all(),
                ['akun' => $tx->account_kode, 'kredit' => $tx->total, 'keterangan' => $note],
            ],
            default => [
                ['akun' => $tx->account_tujuan, 'debit' => $tx->total, 'keterangan' => $note],
                ['akun' => $tx->account_kode, 'kredit' => $tx->total, 'keterangan' => $note],
            ],
        };

        $this->journal->repost([
            'no_transaksi' => $tx->no_transaksi,
            'tanggal' => $tx->tanggal->toDateString(),
            'kantor' => $tx->kantor,
            'jenis' => self::JURNAL[$tx->jenis],
            'source_type' => JournalPostingService::SRC_CASH,
            'source_id' => $tx->id,
            'keterangan' => $note,
            'created_by' => $userId ?? $tx->created_by,
        ], $lines);
    }

    /** @return array<int,array{account_kode:string,keterangan:?string,jumlah:float}> */
    private function normalizeLines(array $raw, string $kasAkun): array
    {
        $lines = [];
        foreach ($raw as $l) {
            $jumlah = round((float) ($l['jumlah'] ?? 0), 2);
            $kode = trim((string) ($l['account_kode'] ?? ''));
            if ($kode === '' && $jumlah == 0.0) {
                continue; // baris kosong
            }
            $lines[] = ['account_kode' => $kode, 'keterangan' => ($l['keterangan'] ?? null) ?: null, 'jumlah' => $jumlah];
        }
        if (! $lines) {
            throw ValidationException::withMessages(['lines' => 'Isi minimal satu baris akun lawan.']);
        }

        $valid = Account::query()->detail()->whereIn('kode', array_column($lines, 'account_kode'))->pluck('kode')->flip();
        foreach ($lines as $i => $l) {
            $n = $i + 1;
            if (! isset($valid[$l['account_kode']])) {
                throw ValidationException::withMessages(['lines' => "Baris {$n}: akun {$l['account_kode']} tidak ditemukan / bukan akun detail aktif."]);
            }
            if ($l['account_kode'] === $kasAkun) {
                throw ValidationException::withMessages(['lines' => "Baris {$n}: akun lawan tidak boleh sama dengan akun kas/bank. Gunakan Kas Transfer untuk pindah dana."]);
            }
            if ($l['jumlah'] <= 0) {
                throw ValidationException::withMessages(['lines' => "Baris {$n}: jumlah harus lebih dari nol."]);
            }
        }

        return $lines;
    }
}
