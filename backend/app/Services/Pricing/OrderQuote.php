<?php

namespace App\Services\Pricing;

/** Result of PricingService::quote(). All money values are decimal strings. */
final class OrderQuote
{
    /**
     * @param  array<int, array<string, mixed>>  $lines
     */
    public function __construct(
        public readonly array $lines,
        public readonly string $subtotal,
        public readonly ?string $discountType,
        public readonly ?string $discountValue,
        public readonly string $discountAmount,
        public readonly string $taxableTotal,
        public readonly string $taxAmount,
        public readonly string $cgstTotal,
        public readonly string $sgstTotal,
        public readonly string $igstTotal,
        public readonly string $roundOff,
        public readonly string $totalAmount,
        public readonly string $currencyCode,
        public readonly bool $interState,
    ) {}

    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
