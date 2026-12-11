<?php

namespace App\Http\Controllers\Akuntansi;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\AccountLink;
use Database\Seeders\AccountSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Setting Perkiraan: pemetaan akun otomatis yang dipakai JournalPostingService,
 * dikelompokkan sesuai tab Data Item, Pembelian, Penjualan, Hutang Piutang, Lain-lain.
 */
class AccountSettingController extends Controller
{
    public function index(Request $request): Response
    {
        $links = AccountLink::query()->get()->keyBy('kunci');
        $order = array_flip(array_column(AccountSeeder::LINKS, 0));

        $groups = collect(AccountSeeder::LINK_GROUPS)->map(function ($label, $grup) use ($links, $order) {
            $rows = $links->filter(fn ($l) => $l->grup === $grup)
                ->sortBy(fn ($l) => $order[$l->kunci] ?? 999)
                ->map(fn ($l) => ['kunci' => $l->kunci, 'keterangan' => $l->keterangan, 'account_kode' => $l->account_kode])
                ->values();

            return ['key' => $grup, 'label' => $label, 'links' => $rows];
        })->values();

        return Inertia::render('Akuntansi/SettingAkun', [
            'groups' => $groups,
            'accounts' => Account::query()->detail()->orderBy('kode')->get(['kode', 'nama', 'kelompok']),
            'can' => ['edit' => (bool) $request->user()?->hasPermission('akuntansi.setting', 'edit')],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'links' => ['required', 'array'],
            'links.*' => ['required', 'string', 'max:30'],
        ], ['links.*.required' => 'Semua akun wajib dipilih.']);

        $valid = Account::query()->detail()->whereIn('kode', array_values($data['links']))->pluck('kode')->flip();
        $known = AccountLink::query()->pluck('kunci')->flip();

        foreach ($data['links'] as $kunci => $kode) {
            if (! isset($known[$kunci])) {
                throw ValidationException::withMessages(['links' => "Pengaturan '{$kunci}' tidak dikenal."]);
            }
            if (! isset($valid[$kode])) {
                throw ValidationException::withMessages(["links.{$kunci}" => "Akun {$kode} untuk '{$kunci}' harus akun detail yang aktif."]);
            }
        }

        DB::transaction(function () use ($data) {
            foreach ($data['links'] as $kunci => $kode) {
                AccountLink::query()->where('kunci', $kunci)->update(['account_kode' => $kode, 'updated_at' => now()]);
            }
        });

        return back()->with('success', 'Setting perkiraan tersimpan. Transaksi berikutnya memakai akun baru.');
    }
}
