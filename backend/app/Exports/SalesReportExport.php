<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** Sales report workbook: one sheet per report section. */
class SalesReportExport implements Export, WithMultipleSheets
{
    public function __construct(private readonly array $report, private readonly string $currency) {}

    public function sheets(): array
    {
        $r = $this->report;
        $s = $r['summary'];
        $f = fn ($v) => round((float) $v, 3);

        return [
            new SimpleSheet('Summary', ['Metric', "Value ({$this->currency})"], [
                ['Period', "{$r['period']['from']} to {$r['period']['to']} ({$r['period']['timezone']})"],
                ['Orders', (int) $s['orders']],
                ['Cancelled orders (excluded)', (int) $s['cancelled']],
                ['Subtotal after item discounts', $f($s['subtotal'])],
                ['Item discounts', $f($s['item_discounts'])],
                ['Order discounts', $f($s['order_discounts'])],
                ['Taxable value', $f($s['taxable'])],
                ['Tax', $f($s['tax'])],
                ['Gross sales', $f($s['gross'])],
                ['Returns', $f($s['returns'])],
                ['Net sales', $f($s['net'])],
                ['Collected (payments − refunds)', $f($s['collected'])],
                ['Outstanding', $f($s['outstanding'])],
            ]),
            new SimpleSheet('By day', ['Date', 'Orders', 'Net sales', 'Tax'],
                array_map(fn ($d) => [$d['day'], (int) $d['orders'], $f($d['net']), $f($d['tax'])], $r['by_day'])),
            new SimpleSheet('By employee', ['Employee', 'Orders', 'Net sales'],
                array_map(fn ($e) => [$e['employee'], (int) $e['orders'], $f($e['net'])], $r['by_employee'])),
            new SimpleSheet('By product', ['Product', 'SKU', 'Quantity', 'Unit', 'Net sales'],
                array_map(fn ($p) => [$p['product'], $p['sku'], $f($p['quantity']), $p['unit'], $f($p['net'])], $r['by_product'])),
            new SimpleSheet('Tax summary', ['Tax', 'Rate %', 'Taxable value', 'CGST', 'SGST', 'IGST', 'Total tax'],
                array_map(fn ($t) => [$t['tax_name'] ?? 'No tax', $f($t['tax_rate']), $f($t['taxable']), $f($t['cgst']), $f($t['sgst']), $f($t['igst']), $f($t['tax'])], $r['tax'])),
            new SimpleSheet('Payments', ['Method', 'Channel', 'Received', 'Refunded', 'Net'],
                array_map(fn ($p) => [$p['payment_method'], $p['channel'] ?: '—', $f($p['received']), $f($p['refunded']), $f($p['received']) - $f($p['refunded'])], $r['payments'])),
        ];
    }
}
