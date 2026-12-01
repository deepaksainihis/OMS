<?php

namespace App\Exports;

use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Orders workbook (spec §4B):
 *  Sheet 1 "Order Summary": order number, date, customer, employee, subtotal,
 *          discount, tax, total, payment status, order status
 *  Sheet 2 "Order Items":  order number, product, SKU, quantity, unit price,
 *          discount, line total
 *
 * The query is built by the caller from the tenant-scoped Order model (plus
 * the user's own-orders restriction), so an export can never contain another
 * business's data. Values come from the stored order snapshots.
 */
class OrdersExport implements Export, WithMultipleSheets
{
    public function __construct(private readonly Builder $orders, private readonly string $timezone = 'UTC') {}

    public function sheets(): array
    {
        $orders = (clone $this->orders)->with(['items', 'creator'])->orderBy('created_at')->get();

        return [
            new SimpleSheet('Order Summary', [
                'Order number', 'Order date', 'Customer', 'Employee', 'Subtotal', 'Discount', 'Tax', 'Total',
                'Payment status', 'Order status', 'Currency', 'Returned', 'Paid',
            ], $orders->map(fn (Order $o) => [
                $o->order_number,
                $o->created_at->copy()->setTimezone($this->timezone)->format('Y-m-d H:i'),
                $o->customer_snapshot['name'] ?? 'Walk-in Customer',
                $o->guest_name ? "{$o->guest_name} (guest)" : $o->creator?->name,
                (float) $o->subtotal,
                (float) $o->discount_amount + (float) $o->items->sum('discount_amount'),
                (float) $o->tax_amount,
                (float) $o->total_amount,
                $o->payment_status->getLabel(),
                $o->order_status->getLabel(),
                $o->currency_code,
                (float) $o->returned_total,
                (float) $o->paid_total - (float) $o->refunded_total,
            ])->all()),

            new SimpleSheet('Order Items', [
                'Order number', 'Product', 'SKU', 'Quantity', 'Unit', 'Unit price', 'Discount', 'Tax', 'Line total', 'Returned qty',
            ], $orders->flatMap(fn (Order $o) => $o->items->map(fn (OrderItem $i) => [
                $o->order_number,
                $i->product_name,
                $i->sku,
                (float) $i->quantity,
                $i->unit,
                (float) $i->unit_price,
                (float) $i->discount_amount + (float) $i->order_discount_share,
                (float) $i->tax_amount,
                (float) $i->line_total,
                (float) $i->returned_quantity,
            ]))->values()->all()),
        ];
    }
}
