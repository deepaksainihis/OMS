<?php

namespace App\Support;

use App\Tenancy\TenantContext;
use Illuminate\Support\Number;

/** Formats amounts in the business's currency with its decimal places. */
final class Money
{
    public static function currency(): string
    {
        return TenantContext::tenant()?->currency_code ?? 'INR';
    }

    public static function format(string|int|float|null $amount, ?string $currency = null): string
    {
        $currency ??= self::currency();
        $decimals = (int) config("oms.currencies.{$currency}.decimals", 2);

        return (string) Number::currency((float) ($amount ?? 0), $currency, precision: $decimals);
    }
}
