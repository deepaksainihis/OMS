<?php

namespace App\Services\Orders;

use App\Exceptions\DomainException;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\TenantSetting;
use App\Services\NumberSequenceService;
use App\Services\PlanLimitService;
use App\Support\AmountInWords;
use App\Tenancy\TenantContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Invoices (plan feature "invoice").
 *
 * An invoice is issued once per order with its own number (INV-YYYY-NNNNNN)
 * and frozen snapshots of the business and customer. Line items come from the
 * order's own snapshots, so editing products, prices or business details
 * never changes a past invoice. The PDF is rendered from those snapshots
 * (plus the current payment / return status) and stored privately per tenant.
 */
class InvoiceService
{
    public function __construct(
        private readonly NumberSequenceService $numbers,
        private readonly PlanLimitService $plans,
    ) {}

    public function featureEnabled(): bool
    {
        return $this->plans->hasFeature(TenantContext::tenant(), 'invoice');
    }

    /** Issues the invoice for an order if it has none yet (idempotent). */
    public function issue(Order $order): Invoice
    {
        if ($existing = Invoice::query()->where('order_id', $order->id)->first()) {
            return $existing;
        }

        if (! $this->featureEnabled()) {
            throw new DomainException('Invoices are not included in your subscription plan.', 'FEATURE_NOT_IN_PLAN', 403);
        }

        $tenant = TenantContext::tenant();

        try {
            return DB::transaction(fn () => tap((new Invoice)->forceFill([
                'order_id' => $order->id,
                'invoice_number' => $this->numbers->next(NumberSequenceService::INVOICE, $order->created_at),
                'business_snapshot' => [
                    'name' => $tenant->business_name,
                    'code' => $tenant->business_code,
                    'address' => $tenant->address,
                    'city' => $tenant->city,
                    'state' => $tenant->state,
                    'country' => $tenant->country,
                    'email' => $tenant->email,
                    'mobile' => $tenant->mobile,
                    'tax_id' => $tenant->tax_id,
                    'tax_mode' => $tenant->tax_mode->value,
                    'footer' => TenantSetting::get('invoice_footer'),
                ],
                'customer_snapshot' => $order->customer_snapshot,
                'issued_at' => $order->created_at ?? now(),
            ]))->save());
        } catch (UniqueConstraintViolationException) {
            // Two requests issued it at the same time — return the winner's invoice.
            return Invoice::query()->where('order_id', $order->id)->firstOrFail();
        }
    }

    /** Renders the PDF (always from snapshots) and stores it privately. Returns [path, filename]. */
    public function pdf(Order $order): array
    {
        $invoice = $this->issue($order);
        $html = $this->html($order);
        $tenant = TenantContext::tenant();

        $path = "tenants/{$tenant->id}/invoices/{$invoice->invoice_number}.pdf";
        Storage::disk('local')->put($path, Pdf::loadHTML($html)->setPaper('a4')->setOption(['isFontSubsettingEnabled' => true])->output());
        $invoice->forceFill(['file_path' => $path])->save();

        return [$path, "{$invoice->invoice_number}.pdf"];
    }

    /** Invoice HTML, built only from the invoice and order snapshots. */
    public function html(Order $order): string
    {
        $invoice = $this->issue($order);
        $order->loadMissing(['items', 'payments', 'returns.items', 'creator']);
        $decimals = (int) config("oms.currencies.{$order->currency_code}.decimals", 2);

        return view('pdf.invoice', [
            'invoice' => $invoice,
            'order' => $order,
            'business' => $invoice->business_snapshot,
            'customer' => $invoice->customer_snapshot,
            'taxSummary' => $this->taxSummary($order),
            'money' => fn ($v) => number_format((float) $v, $decimals),
            'currency' => $order->currency_code,
            'words' => AmountInWords::format((string) $order->total_amount, $order->currency_code, $decimals),
            'balance' => (string) app(PaymentService::class)->balanceDue($order),
            'timezone' => TenantContext::tenant()->timezone ?? \App\Models\PlatformSetting::get('platform_timezone', 'UTC'),
        ])->render();
    }

    /** Taxable value and tax per rate (GST filing summary). */
    public function taxSummary(Order $order): array
    {
        return $order->items
            ->groupBy(fn ($item) => (string) (float) $item->tax_rate)
            ->map(fn ($items, string $rate) => [
                'rate' => $rate,
                'name' => $items->first()->tax_name ?? ($rate === '0' ? 'No tax' : "{$rate}%"),
                'taxable' => $items->sum(fn ($i) => (float) $i->taxable_amount),
                'cgst' => $items->sum(fn ($i) => (float) $i->cgst_amount),
                'sgst' => $items->sum(fn ($i) => (float) $i->sgst_amount),
                'igst' => $items->sum(fn ($i) => (float) $i->igst_amount),
                'tax' => $items->sum(fn ($i) => (float) $i->tax_amount),
            ])
            ->sortKeys()
            ->values()
            ->all();
    }
}
