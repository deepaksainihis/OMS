<?php

namespace App\Services;

use App\Models\PlatformSetting;
use App\Models\TenantSequence;
use App\Tenancy\TenantContext;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Race-free per-tenant document numbers, restarting each calendar year:
 *   ORD-2026-000001, INV-2026-000001, RET-2026-000001
 * The counter row is locked (SELECT ... FOR UPDATE), so concurrent orders can
 * never receive the same number. Must run for the current tenant.
 */
class NumberSequenceService
{
    public const ORDER = 'ORD';

    public const INVOICE = 'INV';

    public const SALES_RETURN = 'RET';

    public function next(string $prefix, ?CarbonInterface $at = null): string
    {
        $timezone = TenantContext::tenant()?->timezone ?? PlatformSetting::get('platform_timezone', 'UTC');
        $year = (int) ($at ?? now())->copy()->setTimezone($timezone)->format('Y');

        return DB::transaction(function () use ($prefix, $year): string {
            // Ensure the year's counter row exists. INSERT IGNORE (not createOrFirst): when several
            // requests create the first row at once, the losers must not fail. A plain re-select
            // inside their transaction would not see the winner's row (REPEATABLE READ snapshot),
            // whereas the locking read below always reads the latest committed version.
            TenantSequence::query()->insertOrIgnore([
                'tenant_id' => TenantContext::id(),
                'sequence_key' => $prefix,
                'year' => $year,
                'next_value' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $sequence = TenantSequence::query()
                ->where('sequence_key', $prefix)
                ->where('year', $year)
                ->lockForUpdate()
                ->firstOrFail();

            $value = $sequence->next_value;
            $sequence->forceFill(['next_value' => $value + 1])->save();

            return sprintf('%s-%d-%06d', $prefix, $year, $value);
        });
    }
}
