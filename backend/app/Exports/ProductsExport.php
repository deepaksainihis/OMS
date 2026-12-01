<?php

namespace App\Exports;

use App\Models\Product;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Product list in the same column layout as the import template, so a
 * business can export, edit in Excel and import again (matched by SKU).
 * Stock is informational — imports never change stock of existing products.
 */
class ProductsExport implements Export, WithMultipleSheets
{
    public const HEADINGS = [
        'sku', 'name', 'category', 'unit', 'tax', 'hsn', 'purchase_price', 'selling_price',
        'minimum_stock', 'opening_stock', 'barcodes', 'status', 'description',
    ];

    public function __construct(private readonly bool $templateOnly = false) {}

    public function sheets(): array
    {
        $rows = $this->templateOnly
            ? [['ACC-CASE-01', 'Phone case (example — delete this row)', 'Accessories', 'pcs', '', '', 120, 299, 5, 20, '8901234500999', 'active', '']]
            : Product::query()->with(['category', 'taxRate', 'barcodes'])->orderBy('name')->get()->map(fn (Product $p) => [
                $p->sku,
                $p->name,
                $p->category?->name,
                $p->unit,
                $p->taxRate?->name,
                $p->hsn_code,
                (float) $p->cost_price,
                (float) $p->selling_price,
                (float) $p->minimum_stock,
                (float) $p->stock,
                $p->barcodes->pluck('barcode')->implode(', '),
                $p->status->value,
                $p->description,
            ])->all();

        return [new SimpleSheet('Products', self::HEADINGS, $rows)];
    }
}
