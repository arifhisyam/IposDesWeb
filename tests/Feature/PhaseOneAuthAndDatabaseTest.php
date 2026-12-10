<?php

namespace Tests\Feature;

use App\Models\DatabaseConnection;
use App\Models\User;
use App\Services\DatabaseConnectionService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PhaseOneAuthAndDatabaseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
    }

    public function test_initial_visit_redirects_to_database_connection_before_login(): void
    {
        $this->flushSession();

        $this->get('/')->assertRedirect('/database-connection');
        $this->get('/login')->assertRedirect('/database-connection');

        $defaultProfile = DatabaseConnection::query()->where('name', 'dbkasir')->firstOrFail();

        $this->post('/database-connection/select', [
            'connection_id' => $defaultProfile->id,
        ])->assertRedirect('/login');

        $this->get('/login')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Login')
                ->where('activeConnection.name', 'dbkasir')
                ->missing('profiles')
            );
    }

    public function test_root_goes_to_login_after_database_selected(): void
    {
        $this->flushSession();

        $defaultProfile = DatabaseConnection::query()->where('name', 'dbkasir')->firstOrFail();

        $this->post('/database-connection/select', [
            'connection_id' => $defaultProfile->id,
        ])->assertRedirect('/login');

        $this->get('/')->assertRedirect('/login');
    }

    public function test_login_post_is_blocked_until_database_selected(): void
    {
        $this->flushSession();

        $this->post('/login', [
            'username' => 'admin',
            'password' => 'admin',
        ])->assertRedirect('/database-connection');

        $this->assertGuest();
    }

    public function test_authenticated_user_without_selected_database_is_sent_to_connection_form(): void
    {
        $admin = User::query()->where('username', 'admin')->firstOrFail();

        $this->flushSession();

        $this->actingAs($admin)->get('/')->assertRedirect('/database-connection');
    }

    public function test_database_connection_page_and_test_endpoint(): void
    {
        $this->flushSession();

        $this->get('/database-connection')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('DatabaseConnection')
                ->has('profiles', 1)
                ->where('hasSelectedDb', false)
            );

        $this->postJson('/database-connection/test', [
            'driver' => 'sqlite',
            'database' => ':memory:',
        ])->assertStatus(200)->assertJson([
            'ok' => true,
        ]);

        $this->postJson('/database-connection/test', [
            'driver' => 'sqlite',
            'database' => 'non_existent_file_12345.sqlite',
        ])->assertStatus(422)->assertJson([
            'ok' => false,
        ]);
    }

    public function test_database_profile_selection_persists_in_session(): void
    {
        $this->flushSession();

        $profile = DatabaseConnection::query()->create([
            'name' => 'db_cabang',
            'display_name' => 'db_cabang (Cabang)',
            'driver' => 'sqlite',
            'host' => '127.0.0.1',
            'database' => ':memory:',
            'is_default' => false,
            'is_active' => true,
        ]);

        $this->post('/database-connection/select', [
            'connection_id' => $profile->id,
        ])->assertRedirect('/login');

        $this->get('/login')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->where('activeConnection.name', 'db_cabang')
            );
    }

    public function test_admin_can_login_view_menu_utama_and_logout_preserving_db_connection(): void
    {
        $defaultProfile = DatabaseConnection::query()->where('name', 'dbkasir')->firstOrFail();

        $this->withSession([
            DatabaseConnectionService::SESSION_KEY => $defaultProfile->toSafeArray(),
        ]);

        $this->post('/login', [
            'username' => 'admin',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('username');

        $this->assertGuest();

        $this->post('/login', [
            'username' => 'admin',
            'password' => 'admin',
        ])->assertRedirect('/');

        $this->assertAuthenticated();

        $this->get('/')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('MenuUtama')
                ->where('auth.user.username', 'admin')
                ->where('auth.user.user_group.is_super_admin', true)
            );

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();

        // Setelah logout, database aktif tetap di session sehingga kembali langsung ke /login
        $this->get('/login')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page->component('Auth/Login'));
    }

    public function test_inactive_user_cannot_login(): void
    {
        $admin = User::query()->where('username', 'admin')->firstOrFail();
        $admin->update(['is_active' => false]);

        $this->post('/login', [
            'username' => 'admin',
            'password' => 'admin',
        ])->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_rbac_permissions_for_admin_and_kasir(): void
    {
        $admin = User::query()->where('username', 'admin')->firstOrFail();
        $kasir = User::query()->where('username', 'kasir')->firstOrFail();

        $this->assertTrue($admin->hasPermission('akuntansi.perkiraan', 'delete'));
        $this->assertTrue($kasir->hasPermission('penjualan.kasir', 'view'));
        $this->assertTrue($kasir->hasPermission('penjualan.kasir', 'create'));
        $this->assertTrue($kasir->hasPermission('penjualan.kasir', 'print'));
        $this->assertFalse($kasir->hasPermission('penjualan.kasir', 'delete'));
        $this->assertFalse($kasir->hasPermission('akuntansi.perkiraan', 'view'));

        $this->actingAs($kasir)
            ->get('/modul/akuntansi')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page->component('ModulePlaceholder'));
    }
}
