<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $invoice->invoice_number }}</title>
<style>
    @page { margin: 28px 32px; }
    * { font-family: 'DejaVu Sans', sans-serif; }
    body { font-size: 10px; color: #1f2937; }
    h1 { font-size: 18px; margin: 0; }
    .muted { color: #6b7280; }
    .right { text-align: right; }
    .center { text-align: center; }
    .bold { font-weight: bold; }
    table { width: 100%; border-collapse: collapse; }
    .box td { vertical-align: top; padding: 0; }
    .items th { background: #f3f4f6; font-size: 9px; text-transform: uppercase; color: #374151; border-bottom: 1px solid #d1d5db; padding: 6px 4px; text-align: left; }
    .items td { padding: 5px 4px; border-bottom: 1px solid #e5e7eb; }
    .items th.right, .items td.right { text-align: right; }
    .totals td { padding: 3px 4px; }
    .totals .grand td { border-top: 1.5px solid #111827; font-size: 12px; font-weight: bold; padding-top: 6px; }
    .tag { display: inline-block; padding: 2px 6px; border-radius: 3px; font-size: 9px; font-weight: bold; }
    .cancelled { position: absolute; top: 300px; left: 120px; font-size: 64px; color: rgba(220, 38, 38, 0.18); transform: rotate(-25deg); font-weight: bold; }
    .section { margin-top: 14px; }
    .small { font-size: 8.5px; }
</style>
</head>
<body>
@if ($order->order_status->value === 'cancelled')
    <div class="cancelled">CANCELLED</div>
@endif

{{-- Header: seller + invoice meta --}}
<table class="box">
    <tr>
        <td style="width: 60%">
            <h1>{{ $business['name'] }}</h1>
            <div class="muted">
                {{ collect([$business['address'], $business['city'], $business['state'], $business['country']])->filter()->implode(', ') }}<br>
                {{ collect([$business['mobile'], $business['email']])->filter()->implode(' · ') }}
                @if ($business['tax_id'])
                    <br><span class="bold">{{ $business['tax_mode'] === 'gst_india' ? 'GSTIN' : 'Tax No.' }}:</span> {{ $business['tax_id'] }}
                @endif
            </div>
        </td>
        <td class="right">
            <div style="font-size: 16px; font-weight: bold;">{{ $business['tax_mode'] === 'none' ? 'INVOICE' : 'TAX INVOICE' }}</div>
            <div><span class="muted">Invoice no.</span> <span class="bold">{{ $invoice->invoice_number }}</span></div>
            <div><span class="muted">Date</span> {{ $invoice->issued_at->copy()->setTimezone($timezone)->format('d M Y') }}</div>
            <div><span class="muted">Order</span> {{ $order->order_number }}</div>
            @if ($business['tax_mode'] === 'gst_india')
                <div><span class="muted">Supply</span> {{ $order->is_inter_state ? 'Inter-state (IGST)' : 'Intra-state (CGST + SGST)' }}</div>
            @endif
        </td>
    </tr>
</table>

{{-- Bill to --}}
<table class="box section">
    <tr>
        <td style="width: 60%">
            <div class="muted small">BILL TO</div>
            <div class="bold">{{ $customer['name'] ?? 'Walk-in Customer' }}</div>
            <div class="muted">
                {{ collect([$customer['address'] ?? null, $customer['state'] ?? null])->filter()->implode(', ') }}
                @if (! empty($customer['mobile'])) <br>{{ $customer['mobile'] }} @endif
                @if (! empty($customer['tax_id'])) <br><span class="bold">{{ $business['tax_mode'] === 'gst_india' ? 'GSTIN' : 'Tax No.' }}:</span> {{ $customer['tax_id'] }} @endif
            </div>
        </td>
        <td class="right">
            <div class="muted small">PAYMENT</div>
            <div class="bold">{{ $order->payment_status->getLabel() }}</div>
            @if ($order->order_status->value !== 'confirmed')
                <div class="bold" style="color:#b91c1c">{{ $order->order_status->getLabel() }}</div>
            @endif
        </td>
    </tr>
</table>

{{-- Items --}}
<table class="items section">
    <thead>
        <tr>
            <th style="width: 4%">#</th>
            <th>Item</th>
            @if ($business['tax_mode'] === 'gst_india')<th>HSN</th>@endif
            <th class="right">Qty</th>
            <th class="right">Rate</th>
            <th class="right">Discount</th>
            <th class="right">Taxable</th>
            <th class="right">Tax</th>
            <th class="right">Amount</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($order->items as $i => $item)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $item->product_name }}<br><span class="muted small">{{ $item->sku }}</span></td>
                @if ($business['tax_mode'] === 'gst_india')<td>{{ $item->hsn_code ?? '—' }}</td>@endif
                <td class="right">{{ rtrim(rtrim((string) $item->quantity, '0'), '.') }} {{ $item->unit }}</td>
                <td class="right">{{ $money($item->unit_price) }}</td>
                <td class="right">{{ (float) $item->discount_amount + (float) $item->order_discount_share > 0 ? $money((float) $item->discount_amount + (float) $item->order_discount_share) : '—' }}</td>
                <td class="right">{{ $money($item->taxable_amount) }}</td>
                <td class="right">{{ (float) $item->tax_amount > 0 ? $money($item->tax_amount) : '—' }}<br><span class="muted small">{{ $item->tax_name }}</span></td>
                <td class="right bold">{{ $money($item->line_total) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

{{-- Tax summary + totals --}}
<table class="box section">
    <tr>
        <td style="width: 55%; padding-right: 16px;">
            @if ($business['tax_mode'] !== 'none')
                <table class="items">
                    <thead>
                        <tr>
                            <th>Tax rate</th><th class="right">Taxable</th>
                            @if ($business['tax_mode'] === 'gst_india')
                                @if ($order->is_inter_state)<th class="right">IGST</th>@else<th class="right">CGST</th><th class="right">SGST</th>@endif
                            @else
                                <th class="right">Tax</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($taxSummary as $row)
                            <tr>
                                <td>{{ $row['name'] }}</td>
                                <td class="right">{{ $money($row['taxable']) }}</td>
                                @if ($business['tax_mode'] === 'gst_india')
                                    @if ($order->is_inter_state)<td class="right">{{ $money($row['igst']) }}</td>@else<td class="right">{{ $money($row['cgst']) }}</td><td class="right">{{ $money($row['sgst']) }}</td>@endif
                                @else
                                    <td class="right">{{ $money($row['tax']) }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if ($order->prices_include_tax)<div class="muted small" style="margin-top:4px">Prices include tax.</div>@endif
            @endif
            <div class="section"><span class="muted small">AMOUNT IN WORDS</span><br><span class="bold">{{ $words }}</span></div>
        </td>
        <td>
            <table class="totals">
                <tr><td>Subtotal (after item discounts)</td><td class="right">{{ $money($order->subtotal) }}</td></tr>
                @if ((float) $order->discount_amount > 0)
                    <tr><td>Order discount{{ $order->discount_type?->value === 'percentage' ? ' ('.rtrim(rtrim((string) $order->discount_value, '0'), '.').'%)' : '' }}</td><td class="right">− {{ $money($order->discount_amount) }}</td></tr>
                @endif
                <tr><td>Taxable value</td><td class="right">{{ $money($order->taxable_total) }}</td></tr>
                @if ((float) $order->cgst_total > 0)<tr><td>CGST</td><td class="right">{{ $money($order->cgst_total) }}</td></tr><tr><td>SGST</td><td class="right">{{ $money($order->sgst_total) }}</td></tr>@endif
                @if ((float) $order->igst_total > 0)<tr><td>IGST</td><td class="right">{{ $money($order->igst_total) }}</td></tr>@endif
                @if ($business['tax_mode'] === 'standard' && (float) $order->tax_amount > 0)<tr><td>Tax</td><td class="right">{{ $money($order->tax_amount) }}</td></tr>@endif
                @if ((float) $order->round_off != 0)<tr><td>Round-off</td><td class="right">{{ $money($order->round_off) }}</td></tr>@endif
                <tr class="grand"><td>Total ({{ $currency }})</td><td class="right">{{ $money($order->total_amount) }}</td></tr>
                @if ((float) $order->returned_total > 0)<tr><td class="muted">Returned</td><td class="right muted">− {{ $money($order->returned_total) }}</td></tr>@endif
                <tr><td class="muted">Paid</td><td class="right muted">{{ $money((float) $order->paid_total - (float) $order->refunded_total) }}</td></tr>
                <tr><td class="bold">Balance due</td><td class="right bold">{{ $money($balance) }}</td></tr>
            </table>
        </td>
    </tr>
</table>

@if ($order->payments->isNotEmpty())
    <div class="section small muted">
        Payments:
        {{ $order->payments->map(fn ($p) => ($p->type->value === 'refund' ? 'Refund ' : '').$p->payment_method->getLabel().($p->online_channel ? ' '.$p->online_channel->getLabel() : '').($p->reference ? ' #'.$p->reference : '').' '.$money($p->amount).($p->payment_status->value !== 'completed' ? ' ('.$p->payment_status->getLabel().')' : ''))->implode(' · ') }}
    </div>
@endif

<table class="box section">
    <tr>
        <td class="muted small" style="width: 60%">
            {{ $business['footer'] }}<br>
            Served by {{ $order->guest_name ? $order->guest_name.' (guest)' : $order->creator?->name }} · This is a computer-generated invoice.
        </td>
        <td class="right small" style="padding-top: 24px;">For {{ $business['name'] }}<br><br><br>Authorised signatory</td>
    </tr>
</table>
</body>
</html>
