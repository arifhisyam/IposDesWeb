<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\PointSetting;
use Illuminate\Database\Seeder;

class MasterRelasiSeeder extends Seeder
{
    public function run(): void
    {
        $general = CustomerGroup::query()->updateOrCreate(
            ['kode' => 'General'],
            ['nama' => 'General', 'potongan_persen' => 0, 'level_harga' => 1]
        );

        foreach ([
            ['kode' => 'Bronze', 'nama' => 'Bronze', 'potongan_persen' => 6, 'level_harga' => 1],
            ['kode' => 'Silver', 'nama' => 'Silver', 'potongan_persen' => 8, 'level_harga' => 2],
            ['kode' => 'Gold', 'nama' => 'Gold', 'potongan_persen' => 10, 'level_harga' => 3],
        ] as $group) {
            CustomerGroup::query()->updateOrCreate(['kode' => $group['kode']], $group);
        }

        Customer::query()->firstOrCreate(
            ['kode' => 'UMUM'],
            [
                'mata_uang' => 'IDR',
                'nama' => 'UMUM',
                'customer_group_id' => $general->id,
                'negara' => 'Indonesia',
                'is_active' => true,
            ]
        );

        if (! PointSetting::query()->exists()) {
            PointSetting::query()->create([
                'mode' => 'none',
                'nominal_per_point' => 10000,
                'non_member_kode' => 'UMUM',
                'non_member_dapat_point' => false,
                'keterangan_hadiah' => 'Point Transaksi : [PNT], Periode penukaran Point dari [TTD] s/d [TTS]. Kumpulkan sebanyak banyaknya dapatkan hadiahnya.',
                'nilai_tukar_per_point' => 100,
                'masa_berlaku_hari' => 15,
                'keterangan_potongan' => 'Nilai Point Nominal [PNT], Tukarkan sebagai Voucher belanja, sampai tanggal [TBP]',
            ]);
        }
    }
}
