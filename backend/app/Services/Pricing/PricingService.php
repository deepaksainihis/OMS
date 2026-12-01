<?php

namespace App\Services\Pricing;

use App\Enums\DiscountType;
use App\Enums\TaxMode;
use App\Exceptions\DomainException;
use App\Models\Product;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * The ONE place where order money is calculated (docs/architecture.md §5).
 * Client-side totals are never trusted; the APK and the portal display
 * numbers produced here.
 *
 * Order of calculation:
 *  1. line_gross  = unit_price × quantity
 *  2. line discount (fixed ≤ gross, or 0–max %)
 *  3. line_net    = gross − line discount;  subtotal = Σ line_net
 *  4. order discount on subtotal, allocated to lines ∝ line_net
 *     (rounding remainder → largest line)
 *  5. tax per line on (line_net − share): exclusive or inclusive;
 *     GST India split CGST/SGST (intra-state) or IGST (inter-state)
 *  6. totals; optional round-off to whole currency units
 * Rounding: half-up to the currency's minor units at every step.
 */
class PricingService
{
    /**
     * @param  array<int, array{product: Product, quantity: string|int|float, discount_type?: ?string, discount_value?: string|int|float|null}>  $lines
     */
    public function quote(array $lines, PricingContext $ctx, ?string $orderDiscountType = null, string|int|float|null $orderDiscountValue = null): OrderQuote
    {
        if ($lines === []) {
            throw new DomainException('Add at least one product.', 'EMPTY_ORDER');
        }

        $d = $ctx->decimals;
        $priced = [];

        // 1–3: gross, line discount, net
        foreach ($lines as $i => $line) {
            /** @var Product $product */
            $product = $line['product'];
            $qty = $this->quantity($product, $line['quantity']);
            $unitPrice = BigDecimal::of((string) $product->selling_price)->toScale($d, RoundingMode::HalfUp);
            $gross = $unitPrice->multipliedBy($qty)->toScale($d, RoundingMode::HalfUp);

            [$discountType, $discountValue, $discount] = $this->discount(
                $line['discount_type'] ?? null, $line['discount_value'] ?? null, $gross, $ctx->maxLineDiscountPct, $d, "line ".($i + 1),
            );

            $taxRate = $ctx->taxMode === TaxMode::None ? BigDecimal::zero() : BigDecimal::of((string) ($product->taxRate?->rate ?? '0'));

            $priced[$i] = [
                'product_id' => $product->id,
                'product_name' => $product->name,
                'sku' => $product->sku,
                'unit' => $product->unit,
                'hsn_code' => $product->hsn_code,
                'unit_price' => $unitPrice,
                'quantity' => $qty,
                'line_gross' => $gross,
                'discount_type' => $discountType,
                'discount_value' => $discountValue,
                'discount_amount' => $discount,
                'line_net' => $gross->minus($discount),
                'tax_name' => $ctx->taxMode === TaxMode::None ? null : $product->taxRate?->name,
                'tax_rate' => $taxRate,
            ];
        }

        $subtotal = $this->sum(array_column($priced, 'line_net'), $d);

        // 4: order discount + proportional allocation
        [$orderDiscountType, $orderDiscountValue, $orderDiscount] = $this->discount(
            $orderDiscountType, $orderDiscountValue, $subtotal, $ctx->maxOrderDiscountPct, $d, 'order',
        );
        $shares = $this->allocate($orderDiscount, array_column($priced, 'line_net'), $d);

        // 5: tax per line
        foreach ($priced as $i => &$line) {
            $amount = $line['line_net']->minus($shares[$i]);
            $rate = $line['tax_rate'];

            if ($rate->isZero()) {
                $tax = BigDecimal::zero()->toScale($d);
                $taxable = $amount;
            } elseif ($ctx->pricesIncludeTax) {
                $tax = $amount->multipliedBy($rate)->dividedBy($rate->plus(100), $d, RoundingMode::HalfUp);
                $taxable = $amount->minus($tax);
            } else {
                $taxable = $amount;
                $tax = $amount->multipliedBy($rate)->dividedBy(100, $d, RoundingMode::HalfUp);
            }

            [$cgst, $sgst, $igst] = [BigDecimal::zero()->toScale($d), BigDecimal::zero()->toScale($d), BigDecimal::zero()->toScale($d)];
            if ($ctx->taxMode === TaxMode::GstIndia && ! $tax->isZero()) {
                if ($ctx->interState) {
                    $igst = $tax;
                } else {
                    $cgst = $tax->dividedBy(2, $d, RoundingMode::HalfUp);
                    $sgst = $tax->minus($cgst);
                }
            }

            $line['order_discount_share'] = $shares[$i];
            $line['taxable_amount'] = $taxable;
            $line['tax_amount'] = $tax;
            $line['cgst_amount'] = $cgst;
            $line['sgst_amount'] = $sgst;
            $line['igst_amount'] = $igst;
            $line['line_total'] = $taxable->plus($tax);
        }
        unset($line);

        // 6: totals + optional round-off
        $taxableTotal = $this->sum(array_column($priced, 'taxable_amount'), $d);
        $taxTotal = $this->sum(array_column($priced, 'tax_amount'), $d);
        $grand = $taxableTotal->plus($taxTotal);
        $total = $ctx->roundOff ? $grand->toScale(0, RoundingMode::HalfUp)->toScale($d) : $grand;

        if ($total->isNegative()) {
            throw new DomainException('Order total cannot be negative.', 'INVALID_DISCOUNT');
        }

        return new OrderQuote(
            lines: array_values(array_map(fn (array $l) => array_map(fn ($v) => $v instanceof BigDecimal ? (string) $v : $v, $l), $priced)),
            subtotal: (string) $subtotal,
            discountType: $orderDiscountType,
            discountValue: $orderDiscountValue,
            discountAmount: (string) $orderDiscount,
            taxableTotal: (string) $taxableTotal,
            taxAmount: (string) $taxTotal,
            cgstTotal: (string) $this->sum(array_column($priced, 'cgst_amount'), $d),
            sgstTotal: (string) $this->sum(array_column($priced, 'sgst_amount'), $d),
            igstTotal: (string) $this->sum(array_column($priced, 'igst_amount'), $d),
            roundOff: (string) $total->minus($grand),
            totalAmount: (string) $total,
            currencyCode: $ctx->currencyCode,
            interState: $ctx->interState,
        );
    }

    /** Validates and normalises a quantity for the product's unit. */
    public function quantity(Product $product, string|int|float $quantity): BigDecimal
    {
        $qty = BigDecimal::of((string) $quantity);

        if ($qty->getScale() > 3) {
            throw DomainException::invalidQuantity("Quantity for {$product->name} can have at most 3 decimal places.");
        }

        if (! $qty->isPositive()) {
            throw DomainException::invalidQuantity("Quantity for {$product->name} must be greater than zero.");
        }

        if (! $product->allowsDecimalQuantity() && $qty->strippedOfTrailingZeros()->getScale() > 0) {
            throw DomainException::invalidQuantity("{$product->name} is sold in whole units only.");
        }

        return $qty->toScale(3);
    }

    /**
     * @return array{0: ?string, 1: ?string, 2: BigDecimal} [type, value, amount]
     */
    private function discount(?string $type, string|int|float|null $value, BigDecimal $base, string $maxPct, int $d, string $where): array
    {
        if ($type === null || $type === '' || $value === null || $value === '' || BigDecimal::of((string) $value)->isZero()) {
            return [null, null, BigDecimal::zero()->toScale($d)];
        }

        $type = DiscountType::tryFrom($type) ?? throw new DomainException("Invalid discount type on {$where}.", 'INVALID_DISCOUNT');
        $value = BigDecimal::of((string) $value);

        if ($value->isNegative()) {
            throw new DomainException("Discount on {$where} cannot be negative.", 'INVALID_DISCOUNT');
        }

        if ($type === DiscountType::Percentage) {
            if ($value->isGreaterThan($maxPct)) {
                throw new DomainException("Discount on {$where} cannot exceed {$maxPct}%.", 'INVALID_DISCOUNT');
            }
            $amount = $base->multipliedBy($value)->dividedBy(100, $d, RoundingMode::HalfUp);
        } else {
            $amount = $value->toScale($d, RoundingMode::HalfUp);
            if ($amount->isGreaterThan($base)) {
                throw new DomainException("Discount on {$where} cannot exceed the amount ({$base}).", 'INVALID_DISCOUNT');
            }
        }

        return [$type->value, (string) $value->toScale(3, RoundingMode::HalfUp), $amount];
    }

    /**
     * Splits $amount across $weights proportionally; the rounding remainder
     * goes to the largest weight so the shares always sum exactly.
     *
     * @param  array<int, BigDecimal>  $weights
     * @return array<int, BigDecimal>
     */
    private function allocate(BigDecimal $amount, array $weights, int $d): array
    {
        $zero = BigDecimal::zero()->toScale($d);
        $total = $this->sum($weights, $d);
        $shares = array_map(fn () => $zero, $weights);

        if ($amount->isZero() || $total->isZero()) {
            return $shares;
        }

        $largest = array_key_first($weights);
        foreach ($weights as $i => $w) {
            if ($w->isGreaterThan($weights[$largest])) {
                $largest = $i;
            }
        }

        foreach ($weights as $i => $w) {
            if ($i !== $largest) {
                $shares[$i] = $amount->multipliedBy($w)->dividedBy($total, $d, RoundingMode::HalfUp);
            }
        }
        $shares[$largest] = $amount->minus($this->sum($shares, $d));

        return $shares;
    }

    /** @param  array<int, BigDecimal>  $values */
    private function sum(array $values, int $d): BigDecimal
    {
        return array_reduce($values, fn (BigDecimal $carry, BigDecimal $v) => $carry->plus($v), BigDecimal::zero()->toScale($d));
    }
}
