<?php

namespace App\Services\Orders;

use App\Enums\OnlineChannel;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordStatus;
use App\Enums\PaymentRecordType;
use App\Exceptions\DomainException;
use App\Models\Order;
use App\Models\PaymentRecord;
use App\Models\SalesReturn;
use App\Models\User;
use App\Tenancy\TenantContext;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * Customer payments and refunds against orders.
 *
 *  cash   → no reference needed
 *  cheque → cheque number, bank and cheque date required; PENDING until cleared
 *  online → channel (UPI / card / bank transfer / other) + transaction reference required
 *
 * Records are append-only; a bounced cheque is marked "bounced", never deleted.
 */
class PaymentService
{
    /**
     * @param  array{method: string, amount: string|int|float, channel?: ?string, reference?: ?string, cheque_bank?: ?string, cheque_date?: ?string, notes?: ?string}  $data
     */
    public function record(Order $order, array $data, User $by, PaymentRecordType $type = PaymentRecordType::Payment, ?SalesReturn $salesReturn = null): PaymentRecord
    {
        $method = PaymentMethod::tryFrom((string) ($data['method'] ?? '')) ?? throw new DomainException('Choose a payment method: cash, cheque or online.', 'INVALID_PAYMENT');
        $decimals = TenantContext::tenant()?->currencyDecimals() ?? 2;
        $amount = BigDecimal::of((string) ($data['amount'] ?? '0'))->toScale($decimals, RoundingMode::HalfUp);

        if (! $amount->isPositive()) {
            throw new DomainException('Payment amount must be greater than zero.', 'INVALID_PAYMENT');
        }

        [$channel, $reference, $bank, $chequeDate] = $this->validateMethodDetails($method, $data);

        return DB::transaction(function () use ($order, $type, $method, $amount, $channel, $reference, $bank, $chequeDate, $data, $by, $salesReturn): PaymentRecord {
            /** @var Order $locked */
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($type === PaymentRecordType::Payment && $locked->order_status === OrderStatus::Cancelled) {
                throw new DomainException('Cannot take payment for a cancelled order.', 'ORDER_CANCELLED');
            }

            $balance = $type === PaymentRecordType::Payment ? $this->balanceDue($locked) : $this->netPaid($locked);
            if ($amount->isGreaterThan($balance)) {
                throw new DomainException($type === PaymentRecordType::Payment
                    ? "Amount exceeds the balance due ({$balance})."
                    : "Refund exceeds the amount paid ({$balance}).", 'INVALID_PAYMENT');
            }

            $record = (new PaymentRecord)->forceFill([
                'order_id' => $locked->id,
                'sales_return_id' => $salesReturn?->id,
                'type' => $type,
                'amount' => (string) $amount,
                'payment_method' => $method,
                'online_channel' => $channel,
                'reference' => $reference,
                'cheque_bank' => $bank,
                'cheque_date' => $chequeDate,
                // A received cheque is pending until it clears; refunds by cheque are issued (completed).
                'payment_status' => $method === PaymentMethod::Cheque && $type === PaymentRecordType::Payment ? PaymentRecordStatus::Pending : PaymentRecordStatus::Completed,
                'notes' => $data['notes'] ?? null,
                'received_by' => $by->id,
            ]);
            $record->save();

            $this->recalculate($locked);
            $order->setRawAttributes($locked->getAttributes(), true);

            return $record;
        });
    }

    /** Cheque cleared (pending → completed) or bounced (pending → bounced). */
    public function settleCheque(PaymentRecord $record, bool $cleared): PaymentRecord
    {
        return DB::transaction(function () use ($record, $cleared): PaymentRecord {
            $locked = PaymentRecord::query()->lockForUpdate()->findOrFail($record->id);

            if ($locked->payment_status !== PaymentRecordStatus::Pending) {
                throw new DomainException('Only pending cheques can be cleared or marked bounced.', 'INVALID_PAYMENT');
            }

            $locked->forceFill(['payment_status' => $cleared ? PaymentRecordStatus::Completed : PaymentRecordStatus::Bounced])->save();
            $this->recalculate(Order::query()->lockForUpdate()->findOrFail($locked->order_id));

            return $locked;
        });
    }

    /** What the customer still owes: total − returns − (completed payments − refunds). */
    public function balanceDue(Order $order): BigDecimal
    {
        $due = BigDecimal::of((string) $order->total_amount)
            ->minus((string) $order->returned_total)
            ->minus($this->netPaid($order))
            ->minus($this->pendingCheques($order));

        // Always 3 decimals, like every stored amount (DECIMAL(15,3)).
        return $due->isNegative() ? BigDecimal::zero()->toScale(3) : $due->toScale(3);
    }

    public function netPaid(Order $order): BigDecimal
    {
        return BigDecimal::of((string) $order->paid_total)->minus((string) $order->refunded_total);
    }

    /** Recomputes paid/refunded totals and payment status from the records. */
    public function recalculate(Order $order): void
    {
        $sum = fn (PaymentRecordType $type) => (string) (PaymentRecord::query()
            ->where('order_id', $order->id)->where('type', $type)
            ->where('payment_status', PaymentRecordStatus::Completed)->sum('amount') ?: '0');

        $order->forceFill(['paid_total' => $sum(PaymentRecordType::Payment), 'refunded_total' => $sum(PaymentRecordType::Refund)]);

        $cancelled = $order->order_status === OrderStatus::Cancelled;
        $netDue = $cancelled ? BigDecimal::zero() : BigDecimal::of((string) $order->total_amount)->minus((string) $order->returned_total);
        $netPaid = $this->netPaid($order);
        $refunded = BigDecimal::of((string) $order->refunded_total)->isPositive();

        $order->payment_status = match (true) {
            // Nothing owed any more (cancelled / fully returned) and money was given back.
            $netDue->isZero() && $netPaid->isZero() && $refunded => OrderPaymentStatus::Refunded,
            $cancelled => OrderPaymentStatus::Unpaid,
            $netPaid->isGreaterThanOrEqualTo($netDue) => OrderPaymentStatus::Paid,
            $netPaid->isPositive() => OrderPaymentStatus::PartiallyPaid,
            default => OrderPaymentStatus::Unpaid,
        };

        $order->save();
    }

    private function pendingCheques(Order $order): BigDecimal
    {
        return BigDecimal::of((string) (PaymentRecord::query()->where('order_id', $order->id)
            ->where('type', PaymentRecordType::Payment)
            ->where('payment_status', PaymentRecordStatus::Pending)->sum('amount') ?: '0'));
    }

    /** @return array{0: ?OnlineChannel, 1: ?string, 2: ?string, 3: ?string} */
    private function validateMethodDetails(PaymentMethod $method, array $data): array
    {
        $reference = filled($data['reference'] ?? null) ? trim((string) $data['reference']) : null;

        return match ($method) {
            PaymentMethod::Cash => [null, $reference, null, null],
            PaymentMethod::Cheque => [
                null,
                $reference ?? throw new DomainException('Cheque number is required.', 'INVALID_PAYMENT'),
                filled($data['cheque_bank'] ?? null) ? trim((string) $data['cheque_bank']) : throw new DomainException('Cheque bank is required.', 'INVALID_PAYMENT'),
                filled($data['cheque_date'] ?? null) ? (string) $data['cheque_date'] : throw new DomainException('Cheque date is required.', 'INVALID_PAYMENT'),
            ],
            PaymentMethod::Online => [
                OnlineChannel::tryFrom((string) ($data['channel'] ?? '')) ?? throw new DomainException('Choose the online channel (UPI, card, bank transfer or other).', 'INVALID_PAYMENT'),
                $reference ?? throw new DomainException('Transaction reference is required for online payments.', 'INVALID_PAYMENT'),
                null,
                null,
            ],
        };
    }
}
