<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    // NOTE: do NOT use WithoutModelEvents — the tenancy guard (BelongsToTenant)
    // relies on model events to stamp and protect tenant_id.

    public function run(): void
    {
        $this->call(PlatformSeeder::class);

        if (! app()->isProduction() && config('oms.demo_mode')) {
            $this->call(DemoSeeder::class);
        }
    }
}
