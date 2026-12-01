<?php

namespace App\Services\Pricing;

use App\Enums\TaxMode;
use App\Models\Customer;
use App\Models\Tenant;
use App\Models\TenantSetting;

/** Tenant pricing rules for one calculation (currency, tax mode, limits). */
final class PricingContext
{
    public function __construct(
        public readonly string $currencyCode,
        public readonly int $decimals,
        public readonly TaxMode $taxMode,
        public readonly bool $pricesIncludeTax,
        public readonly bool $roundOff,
        public readonly bool $interState,
        public readonly string $maxLineDiscountPct = '100',
        public readonly string $maxOrderDiscountPct = '100',
    ) {}

    /** Build from the current tenant's settings (call inside the tenant context). */
    public static function forTenant(Tenant $tenant, ?Customer $customer = null): self
    {
        $interState = $tenant->tax_mode === TaxMode::GstIndia
            && filled($customer?->state) && filled($tenant->state)
            && strcasecmp(trim($customer->state), trim($tenant->state)) !== 0;

        return new self(
            currencyCode: $tenant->currency_code,
            decimals: $tenant->currencyDecimals(),
            taxMode: $tenant->tax_mode,
            pricesIncludeTax: TenantSetting::bool('prices_include_tax'),
            roundOff: TenantSetting::bool('round_off'),
            interState: $interState,
            maxLineDiscountPct: (string) TenantSetting::get('max_line_discount_pct', '100'),
            maxOrderDiscountPct: (string) TenantSetting::get('max_order_discount_pct', '100'),
        );
    }
}
