<?php

namespace Tests\Feature;

use App\Models\DatabaseConnection;
use App\Models\Permission;
use App\Models\UserGroup;
use App\Services\DatabaseConnectionService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tampilan Menu "Modul Kasir : Langsung Tampil Modul Kasir" (Pengaturan/13):
 * seperti user KASIR di iPos 4.0, setelah login langsung masuk layar Kasir.
 */
class KasirLangsungTampilTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $profile = DatabaseConnection::query()->where('name', 'dbkasir')->firstOrFail();
        $this->withSession([DatabaseConnectionService::SESSION_KEY => $profile->toSafeArray()]);
    }

    public function test_user_kasir_langsung_masuk_layar_kasir(): void
    {
        $this->post('/login', ['username' => 'kasir', 'password' => 'kasir'])
            ->assertRedirect(route('penjualan.kasir.terminal'));

        $this->get(route('penjualan.kasir.terminal'))->assertOk();
    }

    public function test_admin_tetap_ke_menu_utama(): void
    {
        $this->post('/login', ['username' => 'admin', 'password' => 'admin'])->assertRedirect('/');
    }

    public function test_tanpa_opsi_langsung_tampil_kasir_ke_menu_utama(): void
    {
        $group = UserGroup::query()->where('code', 'KASIR')->firstOrFail();
        $group->permissions()->detach(Permission::query()->where('key', 'menu.kasir')->value('id'));

        $this->post('/login', ['username' => 'kasir', 'password' => 'kasir'])->assertRedirect('/');
    }

    public function test_tanpa_hak_tambah_kasir_tidak_diarahkan_ke_layar_kasir(): void
    {
        $group = UserGroup::query()->where('code', 'KASIR')->firstOrFail();
        $group->permissions()->updateExistingPivot(
            Permission::query()->where('key', 'penjualan.kasir')->value('id'),
            ['can_create' => false]
        );

        $this->post('/login', ['username' => 'kasir', 'password' => 'kasir'])->assertRedirect('/');
    }
}
