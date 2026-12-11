<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RbacSeeder::class,
            MasterPendukungSeeder::class,
            MasterRelasiSeeder::class,
            AccountSeeder::class,
        ]);
    }
}
