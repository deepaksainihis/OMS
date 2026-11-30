<?php

namespace Tests\Feature\Services;

use App\Services\NumberSequenceService;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class NumberSequenceServiceTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    public function test_numbers_are_sequential_per_tenant_and_reset_each_calendar_year(): void
    {
        $a = $this->createTenant('SEQA');
        $b = $this->createTenant('SEQB');
        $service = app(NumberSequenceService::class);
        $y2026 = CarbonImmutable::parse('2026-06-15 10:00', 'UTC');
        $y2027 = CarbonImmutable::parse('2027-01-02 10:00', 'UTC');

        TenantContext::runAs($a, function () use ($service, $y2026, $y2027) {
            $this->assertSame('ORD-2026-000001', $service->next('ORD', $y2026));
            $this->assertSame('ORD-2026-000002', $service->next('ORD', $y2026));
            $this->assertSame('INV-2026-000001', $service->next('INV', $y2026));
            $this->assertSame('ORD-2027-000001', $service->next('ORD', $y2027));
        });

        // Tenant B has its own independent counter.
        TenantContext::runAs($b, fn () => $this->assertSame('ORD-2026-000001', $service->next('ORD', $y2026)));
    }
}
