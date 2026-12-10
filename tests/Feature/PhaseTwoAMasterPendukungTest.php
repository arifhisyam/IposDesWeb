<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Brand;
use App\Models\EMoney;
use App\Models\ItemType;
use App\Models\PriceCipher;
use App\Models\Region;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\MasterNumberingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PhaseTwoAMasterPendukungTest extends TestCase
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

    public function test_non_authorized_user_cannot_access_supporting_masters_or_number_settings(): void
    {
        $this->actingAs($this->kasir)->get('/master/satuan')->assertForbidden();
        $this->actingAs($this->kasir)->post('/master/satuan', ['kode' => 'BOX'])->assertForbidden();
        $this->actingAs($this->kasir)->get('/pengaturan/nomor-master')->assertForbidden();
    }

    public function test_crud_satuan_jenis_merek_gudang_bank_emoney(): void
    {
        $this->actingAs($this->admin);

        // Satuan
        $this->get('/master/satuan')->assertStatus(200)->assertInertia(fn (Assert $p) => $p->component('Master/Pendukung/Satuan'));
        $this->post('/master/satuan', ['kode' => 'lusin', 'keterangan' => '12 Pcs'])->assertRedirect();
        $unit = Unit::query()->where('kode', 'LUSIN')->firstOrFail();
        $this->put("/master/satuan/{$unit->id}", ['kode' => 'LSN', 'keterangan' => 'Lusin'])->assertRedirect();
        $this->assertDatabaseHas('units', ['id' => $unit->id, 'kode' => 'LSN']);
        $this->delete("/master/satuan/{$unit->id}")->assertRedirect();
        $this->assertDatabaseMissing('units', ['id' => $unit->id]);

        // Jenis
        $this->post('/master/jenis', ['kode' => 'ELK', 'nama' => 'Elektronik', 'keterangan' => 'Alat listrik'])->assertRedirect();
        $jenis = ItemType::query()->where('kode', 'ELK')->firstOrFail();
        $this->put("/master/jenis/{$jenis->id}", ['kode' => 'ELK', 'nama' => 'Elektronik Baru', 'keterangan' => 'Updated'])->assertRedirect();
        $this->assertDatabaseHas('item_types', ['id' => $jenis->id, 'nama' => 'Elektronik Baru']);
        $this->delete("/master/jenis/{$jenis->id}")->assertRedirect();

        // Merek
        $this->post('/master/merek', ['kode' => 'SNY', 'nama' => 'Sony'])->assertRedirect();
        $brand = Brand::query()->where('kode', 'SNY')->firstOrFail();
        $this->delete("/master/merek/{$brand->id}")->assertRedirect();

        // Gudang
        $this->post('/master/gudang', ['kode' => 'cb1', 'fungsi' => 'Toko', 'keterangan' => 'Cabang 1', 'is_active' => true])->assertRedirect();
        $wh = Warehouse::query()->where('kode', 'CB1')->firstOrFail();
        $this->put("/master/gudang/{$wh->id}", ['kode' => 'CB1', 'fungsi' => 'Gudang', 'keterangan' => 'Cabang Utama', 'is_active' => false])->assertRedirect();
        $this->assertDatabaseHas('warehouses', ['id' => $wh->id, 'is_active' => false]);
        $this->delete("/master/gudang/{$wh->id}")->assertRedirect();

        // Bank
        $this->post('/master/bank', ['kode' => 'BRI', 'nama_bank' => 'Bank Rakyat Indonesia', 'biaya_admin' => 2500])->assertRedirect();
        $bank = Bank::query()->where('kode', 'BRI')->firstOrFail();
        $this->delete("/master/bank/{$bank->id}")->assertRedirect();

        // E-Money
        $this->post('/master/emoney', ['kode' => 'DANA', 'keterangan' => 'PT Espay Debit Indonesia', 'biaya_admin' => 1000])->assertRedirect();
        $emoney = EMoney::query()->where('kode', 'DANA')->firstOrFail();
        $this->delete("/master/emoney/{$emoney->id}")->assertRedirect();
    }

    public function test_wilayah_hierarchy_and_sandi_cipher_update(): void
    {
        $this->actingAs($this->admin);

        $this->post('/master/wilayah', ['kode' => 'JABAR', 'nama' => 'Jawa Barat'])->assertRedirect();
        $parent = Region::query()->where('kode', 'JABAR')->firstOrFail();

        $this->post('/master/wilayah', ['kode' => 'BDG', 'nama' => 'Bandung', 'parent_id' => $parent->id])->assertRedirect();
        $child = Region::query()->where('kode', 'BDG')->firstOrFail();
        $this->assertSame($parent->id, $child->parent_id);

        // Sandi 0..9
        $ciphers = [];
        $letters = ['O', 'A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I'];
        for ($d = 0; $d <= 9; $d++) {
            $ciphers[] = ['digit' => $d, 'huruf' => $letters[$d], 'keterangan' => "Kode {$d}"];
        }

        $this->put('/master/sandi', ['ciphers' => $ciphers])->assertRedirect();
        $this->assertSame('A', PriceCipher::query()->where('digit', 1)->value('huruf'));
    }

    public function test_master_number_settings_validation_and_generation(): void
    {
        $this->actingAs($this->admin);

        // Duplicate prefix between supplier and pelanggan should fail
        $this->put('/pengaturan/nomor-master', [
            'settings' => [
                ['entity' => 'supplier', 'prefix' => 'XX', 'separator' => '-', 'digit_count' => 4, 'last_number' => 0],
                ['entity' => 'pelanggan', 'prefix' => 'XX', 'separator' => '-', 'digit_count' => 4, 'last_number' => 0],
                ['entity' => 'sales', 'prefix' => 'SL', 'separator' => '-', 'digit_count' => 4, 'last_number' => 0],
                ['entity' => 'item', 'prefix' => 'ITM', 'separator' => '-', 'digit_count' => 4, 'last_number' => 0],
            ],
        ])->assertSessionHasErrors('settings');

        // Valid update
        $this->put('/pengaturan/nomor-master', [
            'settings' => [
                ['entity' => 'supplier', 'prefix' => 'SUP', 'separator' => '-', 'digit_count' => 4, 'last_number' => 5],
                ['entity' => 'pelanggan', 'prefix' => 'PLG', 'separator' => '-', 'digit_count' => 4, 'last_number' => 0],
                ['entity' => 'sales', 'prefix' => 'SLS', 'separator' => '-', 'digit_count' => 4, 'last_number' => 0],
                ['entity' => 'item', 'prefix' => 'BRG', 'separator' => '-', 'digit_count' => 5, 'last_number' => 9],
            ],
        ])->assertRedirect();

        $service = app(MasterNumberingService::class);
        $this->assertSame('SUP-0006', $service->preview('supplier'));
        $this->assertSame('SUP-0006', $service->generateNext('supplier'));
        $this->assertSame('SUP-0007', $service->generateNext('supplier'));
        $this->assertSame('BRG-00010', $service->generateNext('item'));
    }
}
