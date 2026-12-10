<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\PointSetting;
use App\Models\Region;
use App\Models\Salesperson;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PhaseTwoBMasterRelasiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $kasir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::query()->where('username', 'admin')->firstOrFail();
        $this->kasir = User::query()->where('username', 'kasir')->firstOrFail();
    }

    public function test_rbac_enforcement_for_master_relasi(): void
    {
        // Kasir can view & create pelanggan, but cannot delete or access supplier/sales
        $this->actingAs($this->kasir)->get('/master/pelanggan')->assertStatus(200);
        $this->actingAs($this->kasir)->get('/master/supplier')->assertForbidden();
        $this->actingAs($this->kasir)->get('/master/sales')->assertForbidden();
        $this->actingAs($this->kasir)->get('/master/grup-pelanggan')->assertForbidden();
        $this->actingAs($this->kasir)->get('/master/point-pelanggan')->assertForbidden();

        $umum = Customer::query()->where('kode', 'UMUM')->firstOrFail();
        $this->actingAs($this->kasir)->delete("/master/pelanggan/{$umum->id}")->assertForbidden();
    }

    public function test_crud_grup_pelanggan_and_seeded_defaults(): void
    {
        $this->actingAs($this->admin);

        $this->get('/master/grup-pelanggan')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Master/Relasi/GrupPelanggan')
                ->has('rows', 4)
            );

        $this->post('/master/grup-pelanggan', [
            'kode' => 'VIP',
            'nama' => 'Member VIP',
            'potongan_persen' => 15,
            'level_harga' => 4,
            'keterangan' => 'Pelanggan prioritas',
        ])->assertRedirect();

        $vip = CustomerGroup::query()->where('kode', 'VIP')->firstOrFail();
        $this->put("/master/grup-pelanggan/{$vip->id}", [
            'kode' => 'VIP',
            'nama' => 'Member VIP Plus',
            'potongan_persen' => 18,
            'level_harga' => 4,
        ])->assertRedirect();

        $this->assertDatabaseHas('customer_groups', ['id' => $vip->id, 'nama' => 'Member VIP Plus']);
        $this->delete("/master/grup-pelanggan/{$vip->id}")->assertRedirect();
        $this->assertDatabaseMissing('customer_groups', ['id' => $vip->id]);
    }

    public function test_supplier_pelanggan_sales_crud_with_auto_numbering(): void
    {
        $this->actingAs($this->admin);

        $region = Region::query()->first();
        $gold = CustomerGroup::query()->where('kode', 'Gold')->firstOrFail();

        // Supplier (blank kode -> auto SP0001)
        $this->get('/master/supplier')->assertStatus(200)->assertInertia(fn (Assert $p) => $p->component('Master/Relasi/Supplier'));
        $this->post('/master/supplier', [
            'kode' => '',
            'nama' => 'PT Sumber Makmur',
            'kota' => 'Jakarta',
            'jatuh_tempo_hari' => 30,
        ])->assertRedirect();

        $supplier = Supplier::query()->where('nama', 'PT Sumber Makmur')->firstOrFail();
        $this->assertSame('SP0001', $supplier->kode);

        $this->put("/master/supplier/{$supplier->id}", [
            'kode' => $supplier->kode,
            'nama' => 'PT Sumber Makmur Jaya',
            'kota' => 'Surabaya',
        ])->assertRedirect();
        $this->assertDatabaseHas('suppliers', ['id' => $supplier->id, 'kota' => 'Surabaya']);
        $this->delete("/master/supplier/{$supplier->id}")->assertRedirect();

        // Pelanggan (blank kode -> auto PL0001)
        $this->post('/master/pelanggan', [
            'kode' => '',
            'nama' => 'Toko Berkah',
            'customer_group_id' => $gold->id,
            'region_id' => $region?->id,
            'limit_piutang' => 5000000,
        ])->assertRedirect();

        $customer = Customer::query()->where('nama', 'Toko Berkah')->firstOrFail();
        $this->assertSame('PL0001', $customer->kode);
        $this->assertSame($gold->id, $customer->customer_group_id);

        // Sales (blank kode -> auto SL0001)
        $this->post('/master/sales', [
            'kode' => '',
            'nama' => 'Budi Santoso',
            'region_id' => $region?->id,
            'komisi_persen' => 2.5,
            'komisi_nominal' => 10000,
        ])->assertRedirect();

        $sales = Salesperson::query()->where('nama', 'Budi Santoso')->firstOrFail();
        $this->assertSame('SL0001', $sales->kode);
        $this->assertSame(2.5, $sales->komisi_persen);
    }

    public function test_point_pelanggan_settings_update(): void
    {
        $this->actingAs($this->admin);

        $this->get('/master/point-pelanggan')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $p) => $p->component('Master/Relasi/PointPelanggan'));

        $this->put('/master/point-pelanggan', [
            'mode' => 'discount',
            'nominal_per_point' => 25000,
            'periode_dari' => '2026-01-01',
            'periode_sampai' => '2026-12-31',
            'non_member_kode' => 'UMUM',
            'non_member_dapat_point' => false,
            'nilai_tukar_per_point' => 250,
            'masa_berlaku_hari' => 30,
            'keterangan_potongan' => 'Voucher Rp250/point',
        ])->assertRedirect();

        $setting = PointSetting::query()->firstOrFail();
        $this->assertSame('discount', $setting->mode);
        $this->assertSame(25000.0, $setting->nominal_per_point);
        $this->assertSame(250.0, $setting->nilai_tukar_per_point);
        $this->assertSame(30, $setting->masa_berlaku_hari);
    }
}
