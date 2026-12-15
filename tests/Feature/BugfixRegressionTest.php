<?php

namespace Tests\Feature;

use App\Models\CompanyProfile;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\AccountSeeder;
use Database\Seeders\MasterPendukungSeeder;
use Database\Seeders\MasterRelasiSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Regresi laporan uji: bahasa Indonesia, pesan sukses kas, jatuh tempo supplier, nama toko di POS. */
class BugfixRegressionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->seed([RbacSeeder::class, MasterPendukungSeeder::class, MasterRelasiSeeder::class, AccountSeeder::class]);
        $this->admin = User::query()->where('username', 'admin')->firstOrFail();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_pesan_validasi_dan_nama_bulan_berbahasa_indonesia(): void
    {
        $this->assertSame('id', app()->getLocale());
        $this->assertSame('Detail item wajib diisi.', __('validation.required', ['attribute' => __('validation.attributes.lines')]));
        $this->assertSame('Desember 2026', Carbon::parse('2026-12-01')->translatedFormat('F Y'));

        $this->actingAs($this->admin)->post('/akuntansi/kas-masuk', ['tanggal' => '2026-12-10', 'account_kode' => '1-1101'])
            ->assertSessionHasErrors('lines');
        $this->assertStringNotContainsString('The ', (string) session('errors')->first('lines'));
    }

    public function test_simpan_kas_masuk_mengirim_pesan_berhasil_ke_form(): void
    {
        $this->actingAs($this->admin)->followingRedirects()->post('/akuntansi/kas-masuk', [
            'tanggal' => '2026-12-10', 'account_kode' => '1-1101',
            'lines' => [['account_kode' => '4-2000', 'jumlah' => 1000]],
        ])->assertOk()->assertInertia(fn ($p) => $p->component('Akuntansi/Kas/Form')
            ->where('flash.success', fn ($m) => str_contains((string) $m, 'berhasil disimpan')));
    }

    public function test_form_pembelian_menerima_jatuh_tempo_supplier(): void
    {
        Supplier::query()->create(['kode' => 'SUP-T30', 'nama' => 'Supplier Tempo', 'jatuh_tempo_hari' => 30]);

        $this->actingAs($this->admin)->get('/pembelian/beli/baru')->assertOk()
            ->assertInertia(fn ($p) => $p->where('suppliers', fn ($list) => collect($list)->contains(fn ($s) => (int) $s['jatuh_tempo_hari'] === 30)));
    }

    public function test_kasir_memakai_nama_dari_data_perusahaan(): void
    {
        CompanyProfile::current()->update(['nama' => 'Toko Uji Coba']);

        $this->actingAs($this->admin)->get('/penjualan/kasir/terminal')->assertOk()
            ->assertInertia(fn ($p) => $p->where('toko', 'Toko Uji Coba'));
        $this->actingAs($this->admin)->get('/pos/customer-display')->assertOk()
            ->assertInertia(fn ($p) => $p->where('toko', 'Toko Uji Coba'));
    }
}
