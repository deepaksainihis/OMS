<?php

namespace App\Services;

use App\Enums\InventoryTransactionType as Type;
use App\Exceptions\DomainException;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The ONLY code allowed to change stock.
 *
 * Every movement writes an append-only ledger row and updates the cached
 * products.stock balance inside one transaction, with the product row locked
 * (SELECT ... FOR UPDATE) so concurrent movements cannot oversell.
 */
class InventoryService
{
    /** Types that must increase (+) or decrease (−) stock. Adjustment may be either. */
    private const INBOUND = [Type::Opening, Type::Addition, Type::SaleCancellation, Type::SalesReturn];

    private const OUTBOUND = [Type::Deduction, Type::Sale];

    /**
     * @param  string|BigDecimal  $quantity  signed quantity (+ in, − out)
     */
    public function record(
        Product $product,
        Type $type,
        string|BigDecimal $quantity,
        ?Model $reference = null,
        ?string $remarks = null,
        ?User $by = null,
    ): InventoryTransaction {
        $qty = BigDecimal::of((string) $quantity)->toScale(3, RoundingMode::HalfUp);

        $this->assertValidQuantity($product, $type, $qty);

        return DB::transaction(function () use ($product, $type, $qty, $reference, $remarks, $by): InventoryTransaction {
            /** @var Product $locked */
            $locked = Product::query()->whereKey($product->getKey())->lockForUpdate()->firstOrFail();

            $balance = BigDecimal::of((string) $locked->stock)->plus($qty);

            if ($balance->isNegative()) {
                throw DomainException::insufficientStock($locked->name, (string) $locked->stock);
            }

            $transaction = (new InventoryTransaction)->forceFill([
                'product_id' => $locked->getKey(),
                'transaction_type' => $type,
                'quantity' => (string) $qty,
                'balance_after' => (string) $balance,
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'remarks' => $remarks,
                'created_by' => $by?->getKey(),
            ]);
            $transaction->save();

            $locked->forceFill(['stock' => (string) $balance])->save();
            $product->setRawAttributes($locked->getAttributes(), true);

            return $transaction;
        });
    }

    public function opening(Product $product, string $quantity, ?User $by = null): InventoryTransaction
    {
        return $this->record($product, Type::Opening, $quantity, remarks: 'Opening stock', by: $by);
    }

    public function add(Product $product, string $quantity, ?string $remarks = null, ?User $by = null): InventoryTransaction
    {
        return $this->record($product, Type::Addition, $quantity, remarks: $remarks, by: $by);
    }

    public function deduct(Product $product, string $quantity, ?string $remarks = null, ?User $by = null): InventoryTransaction
    {
        return $this->record($product, Type::Deduction, BigDecimal::of($quantity)->negated(), remarks: $remarks, by: $by);
    }

    /** Sets stock to a physically counted quantity, recording the difference. */
    public function adjustTo(Product $product, string $countedQuantity, string $remarks, ?User $by = null): ?InventoryTransaction
    {
        $difference = BigDecimal::of($countedQuantity)->minus((string) $product->fresh()->stock);

        if ($difference->isZero()) {
            return null;
        }

        return $this->record($product, Type::Adjustment, $difference, remarks: $remarks, by: $by);
    }

    /** Ledger total for a product — used to verify the cached balance. */
    public function ledgerBalance(Product $product): BigDecimal
    {
        return BigDecimal::of((string) (InventoryTransaction::query()
            ->where('product_id', $product->getKey())
            ->sum('quantity') ?: '0'));
    }

    private function assertValidQuantity(Product $product, Type $type, BigDecimal $qty): void
    {
        if ($qty->isZero()) {
            throw DomainException::invalidQuantity('Quantity must not be zero.');
        }

        if (in_array($type, self::INBOUND, true) && $qty->isNegative()) {
            throw DomainException::invalidQuantity("{$type->getLabel()} must increase stock.");
        }

        if (in_array($type, self::OUTBOUND, true) && $qty->isPositive()) {
            throw DomainException::invalidQuantity("{$type->getLabel()} must decrease stock.");
        }

        if (! $product->allowsDecimalQuantity() && $qty->strippedOfTrailingZeros()->getScale() > 0) {
            throw DomainException::invalidQuantity("{$product->name} is sold in whole units only.");
        }
    }
}
