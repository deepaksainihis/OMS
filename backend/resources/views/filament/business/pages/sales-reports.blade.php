<x-filament-panels::page>
    {{ $this->form }}

    @php
        $r = $this->report();
        $s = $r['summary'];
        $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
        $gst = \App\Tenancy\TenantContext::tenant()->tax_mode?->value === 'gst_india';
        $cards = [
            ['Net sales', $this->money($s['net']), 'After returns, excluding cancelled'],
            ['Orders', (int) $s['orders'], (int) $s['cancelled'].' cancelled (excluded)'],
            ['Tax collected', $this->money($s['tax']), 'Taxable value '.$this->money($s['taxable'])],
            ['Discounts', $this->money($s['item_discounts'] + $s['order_discounts']), 'Item + order discounts'],
            ['Returns', $this->money($s['returns']), 'Value of returned items'],
            ['Collected', $this->money($s['collected']), 'Outstanding '.$this->money($s['outstanding'])],
        ];
    @endphp

    <div class="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-6">
        @foreach ($cards as [$label, $value, $hint])
            <x-filament::section>
                <div class="text-xs text-gray-500 dark:text-gray-400">{{ $label }}</div>
                <div class="mt-1 text-xl font-semibold">{{ $value }}</div>
                <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $hint }}</div>
            </x-filament::section>
        @endforeach
    </div>

    @php
        $table = fn (array $headers, array $rows, string $empty = 'No data for this period.') => compact('headers', 'rows', 'empty');
        $sections = [
            'Tax summary'.($gst ? ' (GST)' : '') => $table(
                $gst ? ['Rate', 'Taxable value', 'CGST', 'SGST', 'IGST', 'Total tax'] : ['Tax', 'Taxable value', 'Tax'],
                array_map(fn ($t) => $gst
                    ? [($t['tax_name'] ?? 'No tax'), $this->money($t['taxable']), $this->money($t['cgst']), $this->money($t['sgst']), $this->money($t['igst']), $this->money($t['tax'])]
                    : [($t['tax_name'] ?? 'No tax'), $this->money($t['taxable']), $this->money($t['tax'])], $r['tax'])),
            'Sales by day' => $table(['Date', 'Orders', 'Tax', 'Net sales'],
                array_map(fn ($d) => [\Carbon\Carbon::parse($d['day'])->format('D, d M Y'), (int) $d['orders'], $this->money($d['tax']), $this->money($d['net'])], $r['by_day'])),
            'Sales by employee' => $table(['Employee', 'Orders', 'Net sales'],
                array_map(fn ($e) => [$e['employee'], (int) $e['orders'], $this->money($e['net'])], $r['by_employee'])),
            'Top products' => $table(['Product', 'SKU', 'Quantity', 'Net sales'],
                array_map(fn ($p) => [$p['product'], $p['sku'], $qty($p['quantity']).' '.$p['unit'], $this->money($p['net'])], $r['by_product'])),
            'Payments by method' => $table(['Method', 'Received', 'Refunded', 'Net'],
                array_map(fn ($p) => [ucfirst($p['payment_method']).($p['channel'] ? ' · '.strtoupper(str_replace('_', ' ', $p['channel'])) : ''), $this->money($p['received']), $this->money($p['refunded']), $this->money($p['received'] - $p['refunded'])], $r['payments'])),
        ];
    @endphp

    <div class="grid gap-6 xl:grid-cols-2">
        @foreach ($sections as $title => $t)
            <x-filament::section :heading="$title">
                @if ($t['rows'] === [])
                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ $t['empty'] }}</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="border-b border-gray-200 text-left text-xs uppercase text-gray-500 dark:border-white/10 dark:text-gray-400">
                                    @foreach ($t['headers'] as $i => $h)
                                        <th class="py-2 pe-3 {{ $i > 0 ? 'text-right' : '' }}">{{ $h }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($t['rows'] as $row)
                                    <tr class="border-b border-gray-100 last:border-0 dark:border-white/5">
                                        @foreach ($row as $i => $cell)
                                            <td class="py-2 pe-3 {{ $i > 0 ? 'text-right tabular-nums' : '' }}">{{ $cell }}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-filament::section>
        @endforeach
    </div>

    <p class="text-xs text-gray-500 dark:text-gray-400">Period {{ $r['period']['from'] }} → {{ $r['period']['to'] }} ({{ $r['period']['timezone'] }}). Amounts in {{ \App\Support\Money::currency() }}.</p>
</x-filament-panels::page>
