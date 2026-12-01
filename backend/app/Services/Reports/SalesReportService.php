<?php

namespace App\Services\Reports;

use App\Enums\OrderStatus;
use App\Enums\PaymentRecordStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentRecord;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Sales reports for the current business (tenant-scoped through the models).
 * Date ranges are interpreted in the business's timezone. Cancelled orders are
 * excluded from sales; returns are shown separately and netted off.
 */
class SalesReportService
{
    /**
     * @return array{period: array, summary: array, by_day: array, by_employee: array, by_product: array, tax: array, payments: array}
     */
    public function build(CarbonImmutable $from, CarbonImmutable $to, ?User $restrictTo = null): array
    {
        $tz = TenantContext::tenant()->timezone ?? PlatformSetting::get('platform_timezone', 'UTC');
        $start = $from->setTimezone($tz)->startOfDay()->utc();
        $end = $to->setTimezone($tz)->endOfDay()->utc();
        $offset = CarbonImmutable::now($tz)->format('P'); // e.g. +05:30 → local day grouping in SQL

        $orders = fn (): Builder => Order::query()
            ->whereBetween('orders.created_at', [$start, $end])
            ->when($restrictTo, fn ($q) => $q->where('orders.created_by', $restrictTo->id));
        $sales = fn (): Builder => $orders()->whereNot('orders.order_status', OrderStatus::Cancelled);

        $summary = $sales()->selectRaw('
            COUNT(*) AS orders,
            COALESCE(SUM(subtotal), 0) AS subtotal,
            COALESCE(SUM(discount_amount), 0) AS order_discounts,
            COALESCE(SUM(taxable_total), 0) AS taxable,
            COALESCE(SUM(tax_amount), 0) AS tax,
            COALESCE(SUM(total_amount), 0) AS gross,
            COALESCE(SUM(returned_total), 0) AS returns,
            COALESCE(SUM(total_amount - returned_total), 0) AS net,
            COALESCE(SUM(paid_total - refunded_total), 0) AS collected
        ')->first()->toArray();
        $summary['item_discounts'] = (float) OrderItem::query()->whereIn('order_id', $sales()->select('orders.id'))->sum('discount_amount');
        $summary['cancelled'] = $orders()->where('order_status', OrderStatus::Cancelled)->count();
        $summary['outstanding'] = (float) $summary['net'] - (float) $summary['collected'];

        $byDay = $sales()
            ->selectRaw("DATE(CONVERT_TZ(orders.created_at, '+00:00', ?)) AS day, COUNT(*) AS orders, SUM(total_amount - returned_total) AS net, SUM(tax_amount) AS tax", [$offset])
            ->groupBy('day')->orderBy('day')->get()->toArray();

        $byEmployee = $sales()
            ->leftJoin('users', 'users.id', '=', 'orders.created_by')
            ->selectRaw("COALESCE(users.name, '—') AS employee, COUNT(*) AS orders, SUM(total_amount - returned_total) AS net")
            ->groupBy('orders.created_by', 'users.name')->orderByDesc('net')->get()->toArray();

        $byProduct = OrderItem::query()
            ->whereIn('order_id', $sales()->select('orders.id'))
            ->selectRaw('product_id, MAX(product_name) AS product, MAX(sku) AS sku, MAX(unit) AS unit,
                SUM(quantity - returned_quantity) AS quantity, SUM(line_total * (quantity - returned_quantity) / quantity) AS net')
            ->groupBy('product_id')->orderByDesc('net')->limit(50)->get()->toArray();

        $tax = OrderItem::query()
            ->whereIn('order_id', $sales()->select('orders.id'))
            ->selectRaw('tax_rate, MAX(tax_name) AS tax_name, SUM(taxable_amount) AS taxable, SUM(cgst_amount) AS cgst,
                SUM(sgst_amount) AS sgst, SUM(igst_amount) AS igst, SUM(tax_amount) AS tax')
            ->groupBy('tax_rate')->orderBy('tax_rate')->get()->toArray();

        $payments = PaymentRecord::query()
            ->whereIn('order_id', $orders()->select('orders.id'))
            ->where('payment_status', PaymentRecordStatus::Completed)
            ->selectRaw("payment_method, COALESCE(online_channel, '') AS channel,
                SUM(CASE WHEN type = 'payment' THEN amount ELSE 0 END) AS received,
                SUM(CASE WHEN type = 'refund' THEN amount ELSE 0 END) AS refunded")
            ->groupBy('payment_method', DB::raw("COALESCE(online_channel, '')"))->get()->toArray();

        return [
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'timezone' => $tz],
            'summary' => array_map(fn ($v) => is_numeric($v) ? (float) $v : $v, $summary),
            'by_day' => $byDay,
            'by_employee' => $byEmployee,
            'by_product' => $byProduct,
            'tax' => $tax,
            'payments' => $payments,
        ];
    }
}
