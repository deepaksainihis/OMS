<?php

namespace Database\Seeders;

use App\Enums\PlatformRole;
use App\Enums\RecordStatus;
use App\Models\PlatformSetting;
use App\Models\PlatformUser;
use App\Models\SubscriptionPlan;
use App\Services\PermissionCatalog;
use Illuminate\Database\Seeder;

/**
 * Platform baseline: settings, permission catalogue, plans, first Super Admin.
 * Safe to re-run (idempotent).
 */
class PlatformSeeder extends Seeder
{
    public function run(PermissionCatalog $permissions): void
    {
        foreach (config('oms.platform_defaults') as $key => $value) {
            PlatformSetting::query()->firstOrCreate(['key' => $key], ['value' => $value]);
        }

        $permissions->syncPermissions();

        SubscriptionPlan::query()->updateOrCreate(['name' => 'Monthly Plan'], [
            'description' => '30-day billing cycle for small shops.',
            'monthly_price' => '999.000',
            'yearly_price' => null,
            'billing_cycle_options' => ['monthly'],
            'product_limit' => 500,
            'employee_limit' => 5,
            'features' => ['inventory' => true, 'invoice' => true, 'excel_export' => true, 'product_import' => false, 'guest_mode' => false],
            'status' => RecordStatus::Active,
            'sort_order' => 1,
        ]);

        SubscriptionPlan::query()->updateOrCreate(['name' => 'Yearly Plan'], [
            'description' => '365-day billing cycle with higher limits.',
            'monthly_price' => null,
            'yearly_price' => '9999.000',
            'billing_cycle_options' => ['yearly'],
            'product_limit' => 2000,
            'employee_limit' => 20,
            'features' => ['inventory' => true, 'invoice' => true, 'excel_export' => true, 'product_import' => true, 'guest_mode' => true],
            'status' => RecordStatus::Active,
            'sort_order' => 2,
        ]);

        $email = env('SEED_SUPER_ADMIN_EMAIL', 'superadmin@oms.test');
        $password = env('SEED_SUPER_ADMIN_PASSWORD');

        if (app()->isProduction() && blank($password)) {
            throw new \RuntimeException('Set SEED_SUPER_ADMIN_PASSWORD before seeding production.');
        }

        PlatformUser::query()->firstOrCreate(['email' => $email], [
            'name' => 'Super Admin',
            'password' => $password ?: 'Admin@12345',
            'role' => PlatformRole::SuperAdmin,
            'status' => RecordStatus::Active,
        ]);

        // A non-super admin: can record payments but cannot approve them.
        if (! app()->isProduction()) {
            PlatformUser::query()->firstOrCreate(['email' => 'support@oms.test'], [
                'name' => 'Support Admin',
                'password' => 'Admin@12345',
                'role' => PlatformRole::Admin,
                'status' => RecordStatus::Active,
            ]);
        }
    }
}
