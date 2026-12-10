<?php

namespace Database\Seeders;

use App\Models\Bank;
use App\Models\Brand;
use App\Models\EMoney;
use App\Models\ItemType;
use App\Models\MasterNumberSetting;
use App\Models\PriceCipher;
use App\Models\Region;
use App\Models\Unit;
use App\Models\Warehouse;
use Illuminate\Database\Seeder;

class MasterPendukungSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['kode' => 'PCS', 'keterangan' => 'PCS'],
            ['kode' => 'DUS', 'keterangan' => 'DUS'],
            ['kode' => 'PAK', 'keterangan' => 'PAK'],
        ] as $unit) {
            Unit::query()->updateOrCreate(['kode' => $unit['kode']], $unit);
        }

        foreach ([
            ['kode' => 'UMUM', 'nama' => 'Umum', 'keterangan' => 'Jenis barang umum'],
        ] as $type) {
            ItemType::query()->updateOrCreate(['kode' => $type['kode']], $type);
        }

        foreach ([
            ['kode' => 'UMUM', 'nama' => 'Umum', 'keterangan' => 'Merek umum'],
        ] as $brand) {
            Brand::query()->updateOrCreate(['kode' => $brand['kode']], $brand);
        }

        foreach ([
            ['kode' => 'UTM', 'fungsi' => 'Utama', 'keterangan' => 'Utama', 'is_active' => true],
            ['kode' => 'GD', 'fungsi' => 'Gudang', 'keterangan' => 'Gudang', 'is_active' => true],
        ] as $warehouse) {
            Warehouse::query()->updateOrCreate(['kode' => $warehouse['kode']], $warehouse);
        }

        foreach ([
            ['kode' => 'BCA', 'nama_bank' => 'Bank Central Asia', 'biaya_admin' => 0],
            ['kode' => 'Mandiri', 'nama_bank' => 'Mandiri', 'biaya_admin' => 0],
        ] as $bank) {
            Bank::query()->updateOrCreate(['kode' => $bank['kode']], $bank);
        }

        foreach ([
            ['kode' => 'GO-PAY', 'keterangan' => 'PT Dompet Anak Bangsa', 'biaya_admin' => 0],
            ['kode' => 'OVO', 'keterangan' => 'PT Visionet Internasional', 'biaya_admin' => 0],
        ] as $emoney) {
            EMoney::query()->updateOrCreate(['kode' => $emoney['kode']], $emoney);
        }

        Region::query()->updateOrCreate(
            ['kode' => 'UMUM'],
            ['nama' => 'Wilayah Umum', 'parent_id' => null]
        );

        for ($digit = 0; $digit <= 9; $digit++) {
            PriceCipher::query()->firstOrCreate(
                ['digit' => $digit],
                ['huruf' => '', 'keterangan' => null]
            );
        }

        foreach ([
            ['entity' => 'supplier', 'label' => 'Format No. Supplier', 'prefix' => 'SP', 'separator' => '', 'digit_count' => 4, 'last_number' => 0],
            ['entity' => 'pelanggan', 'label' => 'Format No. Pelanggan', 'prefix' => 'PL', 'separator' => '', 'digit_count' => 4, 'last_number' => 0],
            ['entity' => 'sales', 'label' => 'Format No. Sales', 'prefix' => 'SL', 'separator' => '', 'digit_count' => 4, 'last_number' => 0],
            ['entity' => 'item', 'label' => 'Format No. Item', 'prefix' => 'ITM', 'separator' => '-', 'digit_count' => 4, 'last_number' => 0],
        ] as $setting) {
            MasterNumberSetting::query()->firstOrCreate(['entity' => $setting['entity']], $setting);
        }
    }
}
