<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentRecord;
use App\Services\Orders\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Order */
class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_number' => $this->order_number,
            'created_at' => $this->created_at?->toIso8601String(),
            'currency_code' => $this->currency_code,
            'customer' => $this->customer_snapshot,
            'created_by' => $this->whenLoaded('creator', fn () => $this->guest_name ? "{$this->guest_name} (guest)" : $this->creator?->name),
            'order_status' => $this->order_status->value,
            'order_status_label' => $this->order_status->getLabel(),
            'payment_status' => $this->payment_status->value,
            'payment_status_label' => $this->payment_status->getLabel(),
            'tax_mode' => $this->tax_mode?->value,
            'is_inter_state' => (bool) $this->is_inter_state,
            'subtotal' => (string) $this->subtotal,
            'discount_type' => $this->discount_type?->value,
            'discount_value' => $this->discount_value !== null ? (string) $this->discount_value : null,
            'discount_amount' => (string) $this->discount_amount,
            'taxable_total' => (string) $this->taxable_total,
            'tax_amount' => (string) $this->tax_amount,
            'cgst_total' => (string) $this->cgst_total,
            'sgst_total' => (string) $this->sgst_total,
            'igst_total' => (string) $this->igst_total,
            'round_off' => (string) $this->round_off,
            'total_amount' => (string) $this->total_amount,
            'paid_total' => (string) $this->paid_total,
            'refunded_total' => (string) $this->refunded_total,
            'returned_total' => (string) $this->returned_total,
            'balance_due' => (string) app(PaymentService::class)->balanceDue($this->resource),
            'notes' => $this->notes,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn (OrderItem $i) => [
                'id' => $i->id,
                'product_id' => $i->product_id,
                'product_name' => $i->product_name,
                'sku' => $i->sku,
                'unit' => $i->unit,
                'quantity' => (string) $i->quantity,
                'unit_price' => (string) $i->unit_price,
                'discount_type' => $i->discount_type?->value,
                'discount_value' => $i->discount_value !== null ? (string) $i->discount_value : null,
                'discount_amount' => (string) $i->discount_amount,
                'tax_name' => $i->tax_name,
                'tax_amount' => (string) $i->tax_amount,
                'line_total' => (string) $i->line_total,
                'returned_quantity' => (string) $i->returned_quantity,
                'returnable_quantity' => (string) round((float) $i->quantity - (float) $i->returned_quantity, 3),
            ])->all()),
            'payments' => $this->whenLoaded('payments', fn () => $this->payments->map(fn (PaymentRecord $p) => [
                'id' => $p->id,
                'type' => $p->type->value,
                'method' => $p->payment_method->value,
                'channel' => $p->online_channel?->value,
                'reference' => $p->reference,
                'amount' => (string) $p->amount,
                'status' => $p->payment_status->value,
                'created_at' => $p->created_at?->toIso8601String(),
            ])->all()),
            'returns' => $this->whenLoaded('returns', fn () => $this->returns->map(fn ($r) => [
                'return_number' => $r->return_number,
                'refund_total' => (string) $r->refund_total,
                'reason' => $r->reason,
                'created_at' => $r->created_at?->toIso8601String(),
            ])->all()),
        ];
    }
}
