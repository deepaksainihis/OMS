<?php

namespace Tests\Unit;

use App\Enums\TaxMode;
use App\Exceptions\DomainException;
use App\Models\Product;
use App\Models\TaxRate;
use App\Services\Pricing\PricingContext;
use App\Services\Pricing\PricingService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Hand-calculated expectations for the documented calculation order
 * (docs/architecture.md §5). No database needed.
 */
class PricingServiceTest extends TestCase
{
    private PricingService $pricing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pricing = new PricingService;
    }

    private function product(int $id, string $price, string $rate = '0', string $unit = 'pcs'): Product
    {
        $p = new Product;
        $p->forceFill(['id' => $id, 'name' => "P{$id}", 'sku' => "SKU{$id}", 'unit' => $unit, 'selling_price' => $price]);
        $p->setRelation('taxRate', $rate === '0' ? null : (new TaxRate)->forceFill(['name' => "Tax {$rate}%", 'rate' => $rate]));

        return $p;
    }

    private function ctx(TaxMode $mode = TaxMode::GstIndia, bool $inclusive = false, bool $roundOff = false, bool $inter = false, int $decimals = 2, string $maxLine = '100', string $maxOrder = '100'): PricingContext
    {
        return new PricingContext('INR', $decimals, $mode, $inclusive, $roundOff, $inter, $maxLine, $maxOrder);
    }

    public function test_exclusive_gst_intra_state_splits_cgst_and_sgst(): void
    {
        $q = $this->pricing->quote([['product' => $this->product(1, '14999', '18'), 'quantity' => 2]], $this->ctx());

        $this->assertSame('29998.00', $q->subtotal);
        $this->assertSame('29998.00', $q->taxableTotal);
        $this->assertSame('5399.64', $q->taxAmount);
        $this->assertSame('2699.82', $q->cgstTotal);
        $this->assertSame('2699.82', $q->sgstTotal);
        $this->assertSame('0.00', $q->igstTotal);
        $this->assertSame('35397.64', $q->totalAmount);
    }

    public function test_inter_state_uses_igst(): void
    {
        $q = $this->pricing->quote([['product' => $this->product(1, '1000', '18'), 'quantity' => 1]], $this->ctx(inter: true));

        $this->assertSame('180.00', $q->igstTotal);
        $this->assertSame('0.00', $q->cgstTotal);
        $this->assertSame('1180.00', $q->totalAmount);
    }

    public function test_line_and_order_discounts_are_applied_and_allocated_before_tax(): void
    {
        $q = $this->pricing->quote([
            ['product' => $this->product(1, '1000', '18'), 'quantity' => 1, 'discount_type' => 'percentage', 'discount_value' => 10],
            ['product' => $this->product(2, '300', '18'), 'quantity' => 1],
        ], $this->ctx(), 'fixed', '120');

        // nets 900 + 300 = 1200; order discount 120 → shares 90 / 30
        $this->assertSame('1200.00', $q->subtotal);
        $this->assertSame('120.00', $q->discountAmount);
        $this->assertSame('100.00', $q->lines[0]['discount_amount']);
        $this->assertSame('90.00', $q->lines[0]['order_discount_share']);
        $this->assertSame('30.00', $q->lines[1]['order_discount_share']);
        $this->assertSame('810.00', $q->lines[0]['taxable_amount']);
        $this->assertSame('145.80', $q->lines[0]['tax_amount']);
        $this->assertSame('48.60', $q->lines[1]['tax_amount']);
        $this->assertSame('1274.40', $q->totalAmount);
    }

    public function test_allocation_remainder_goes_to_the_largest_line_and_sums_exactly(): void
    {
        $q = $this->pricing->quote([
            ['product' => $this->product(1, '100'), 'quantity' => 1],
            ['product' => $this->product(2, '100'), 'quantity' => 1],
            ['product' => $this->product(3, '100'), 'quantity' => 1],
        ], $this->ctx(TaxMode::None), 'fixed', '100');

        $shares = array_column($q->lines, 'order_discount_share');
        $this->assertSame(['33.34', '33.33', '33.33'], $shares);
        $this->assertSame('200.00', $q->totalAmount);
    }

    public function test_tax_inclusive_prices_extract_tax(): void
    {
        $q = $this->pricing->quote([['product' => $this->product(1, '27.50', '5'), 'quantity' => 2]], $this->ctx(TaxMode::Standard, inclusive: true));

        $this->assertSame('2.62', $q->taxAmount);   // 55 × 5 / 105
        $this->assertSame('52.38', $q->taxableTotal);
        $this->assertSame('55.00', $q->totalAmount);
        $this->assertSame('0.00', $q->cgstTotal);   // standard mode: no GST split
    }

    public function test_decimal_quantities_for_weighed_items(): void
    {
        $q = $this->pricing->quote([['product' => $this->product(1, '5.50', '0', 'kg'), 'quantity' => '1.250']], $this->ctx(TaxMode::Standard));

        $this->assertSame('1.250', $q->lines[0]['quantity']);
        $this->assertSame('6.88', $q->totalAmount); // 6.875 → half-up
    }

    public function test_whole_unit_products_reject_fractions(): void
    {
        $this->expectException(DomainException::class);
        $this->pricing->quote([['product' => $this->product(1, '10'), 'quantity' => '1.5']], $this->ctx());
    }

    public function test_round_off_to_whole_currency_units(): void
    {
        $q = $this->pricing->quote([['product' => $this->product(1, '14999', '18'), 'quantity' => 2]], $this->ctx(roundOff: true));

        $this->assertSame('35398.00', $q->totalAmount);
        $this->assertSame('0.36', $q->roundOff);
    }

    public function test_currency_minor_units_are_respected(): void
    {
        $kwd = $this->pricing->quote([['product' => $this->product(1, '0.125'), 'quantity' => 3]], $this->ctx(TaxMode::None, decimals: 3));
        $this->assertSame('0.375', $kwd->totalAmount);

        $jpy = $this->pricing->quote([['product' => $this->product(1, '199.5'), 'quantity' => 1]], $this->ctx(TaxMode::None, decimals: 0));
        $this->assertSame('200', $jpy->totalAmount);
    }

    #[DataProvider('invalidDiscounts')]
    public function test_invalid_discounts_are_rejected(?string $lineType, mixed $lineValue, ?string $orderType, mixed $orderValue): void
    {
        $this->expectException(DomainException::class);

        $this->pricing->quote(
            [['product' => $this->product(1, '100'), 'quantity' => 1, 'discount_type' => $lineType, 'discount_value' => $lineValue]],
            $this->ctx(TaxMode::None, maxLine: '20', maxOrder: '50'), $orderType, $orderValue,
        );
    }

    public static function invalidDiscounts(): array
    {
        return [
            'negative line discount' => ['fixed', '-5', null, null],
            'line % above maximum' => ['percentage', '25', null, null],
            'fixed line above amount' => ['fixed', '150', null, null],
            'order % above maximum' => [null, null, 'percentage', '60'],
            'fixed order above subtotal' => [null, null, 'fixed', '101'],
            'unknown type' => ['bogus', '5', null, null],
        ];
    }

    public function test_full_percentage_discount_gives_zero_total_not_negative(): void
    {
        $q = $this->pricing->quote([['product' => $this->product(1, '100', '18'), 'quantity' => 1]], $this->ctx(), 'percentage', '100');

        $this->assertSame('0.00', $q->totalAmount);
    }
}
