<?php

namespace App\Services\Catalog;

use App\Enums\BarcodeType;
use App\Enums\RecordStatus;
use App\Exceptions\DomainException;
use App\Imports\HeadingRowReader;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductCategory;
use App\Models\TaxRate;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\InventoryService;
use App\Services\PlanLimitService;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Bulk product import (plan feature "product_import"), matched by SKU.
 *
 *  - New SKU     → product created; opening_stock recorded through the ledger.
 *  - Existing SKU → details updated; stock is NEVER changed by an import.
 *  - Unknown categories are created; tax names must already exist.
 *  - Every row is validated first. If ANY row is invalid nothing is imported
 *    and all errors are returned with their row numbers.
 *  - The plan's active-product limit is checked for the whole file.
 */
class ProductImportService
{
    public const MAX_ROWS = 2000;

    public function __construct(
        private readonly InventoryService $inventory,
        private readonly PlanLimitService $plans,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @return array{created: int, updated: int, errors: array<int, string>}
     */
    public function import(string $absolutePath, User $by): array
    {
        $tenant = TenantContext::tenant();

        if (! $this->plans->hasFeature($tenant, 'product_import')) {
            throw new DomainException('Product import is not included in your subscription plan.', 'FEATURE_NOT_IN_PLAN', 403);
        }

        $rows = array_values(array_filter(
            Excel::toArray(new HeadingRowReader, $absolutePath)[0] ?? [],
            fn (array $row) => collect($row)->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty(),
        ));

        if ($rows === []) {
            return ['created' => 0, 'updated' => 0, 'errors' => [1 => 'The file has no product rows. Use the template.']];
        }
        if (count($rows) > self::MAX_ROWS) {
            return ['created' => 0, 'updated' => 0, 'errors' => [1 => 'Import at most '.self::MAX_ROWS.' rows per file.']];
        }

        [$valid, $errors] = $this->validate($rows);
        if ($errors !== []) {
            return ['created' => 0, 'updated' => 0, 'errors' => $errors];
        }

        $existing = Product::query()->withTrashed()->whereIn('sku', array_column($valid, 'sku'))->pluck('id', 'sku');
        $newActive = collect($valid)->filter(fn ($r) => ! $existing->has($r['sku']) && $r['status'] === RecordStatus::Active)->count();
        if ($newActive > 0) {
            $this->plans->ensureCanAdd($tenant, 'products', $newActive); // throws PLAN_LIMIT_REACHED
        }

        $result = DB::transaction(function () use ($valid, $existing, $by): array {
            $created = $updated = 0;
            $categories = ProductCategory::query()->pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [mb_strtolower($name) => $id]);
            $taxes = TaxRate::query()->pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [mb_strtolower($name) => $id]);

            foreach ($valid as $row) {
                $categoryId = null;
                if ($row['category'] !== null) {
                    $key = mb_strtolower($row['category']);
                    $categoryId = $categories[$key] ??= ProductCategory::query()->create(['name' => $row['category'], 'status' => RecordStatus::Active])->id;
                }

                $attributes = [
                    'name' => $row['name'],
                    'category_id' => $categoryId,
                    'unit' => $row['unit'],
                    'tax_rate_id' => $row['tax'] !== null ? $taxes[mb_strtolower($row['tax'])] : null,
                    'hsn_code' => $row['hsn'],
                    'cost_price' => $row['purchase_price'],
                    'selling_price' => $row['selling_price'],
                    'minimum_stock' => $row['minimum_stock'],
                    'status' => $row['status'],
                    'description' => $row['description'],
                ];

                if ($id = $existing[$row['sku']] ?? null) {
                    $product = Product::query()->withTrashed()->findOrFail($id);
                    $product->fill($attributes)->save();
                    $updated++;
                } else {
                    $product = Product::query()->create($attributes + ['sku' => $row['sku']]);
                    if ((float) $row['opening_stock'] > 0) {
                        $this->inventory->opening($product, $row['opening_stock'], $by);
                    }
                    $created++;
                }

                foreach ($row['barcodes'] as $barcode) {
                    ProductBarcode::query()->firstOrCreate(
                        ['barcode' => $barcode],
                        ['product_id' => $product->id, 'barcode_type' => strlen($barcode) === 13 && ctype_digit($barcode) ? BarcodeType::Ean13 : BarcodeType::Other],
                    );
                }
            }

            return ['created' => $created, 'updated' => $updated, 'errors' => []];
        });

        $this->logger->log('products.imported', null, ['created' => $result['created'], 'updated' => $result['updated']], actor: $by);

        return $result;
    }

    /**
     * @return array{0: array<int, array>, 1: array<int, string>} [normalised rows, errors by spreadsheet row number]
     */
    private function validate(array $rows): array
    {
        $units = array_keys(config('oms.units'));
        $taxes = TaxRate::query()->pluck('name')->map(fn ($n) => mb_strtolower($n))->all();
        $barcodeOwners = ProductBarcode::query()->with('product:id,sku')->get()->mapWithKeys(fn ($b) => [$b->barcode => $b->product?->sku]);
        $valid = $errors = $seenSkus = $seenBarcodes = [];

        foreach ($rows as $index => $raw) {
            $line = $index + 2; // row 1 is the heading
            $text = fn (string $key) => ($v = trim((string) ($raw[$key] ?? ''))) === '' ? null : $v;
            $problems = [];

            $sku = $text('sku');
            $name = $text('name');
            $unit = mb_strtolower($text('unit') ?? 'pcs');
            $tax = $text('tax');
            $status = mb_strtolower($text('status') ?? 'active');
            $number = function (string $key, bool $required = false) use ($raw, &$problems): ?string {
                $v = $raw[$key] ?? null;
                if ($v === null || $v === '') {
                    if ($required) {
                        $problems[] = "{$key} is required";
                    }

                    return $required ? null : '0';
                }
                if (! is_numeric($v) || (float) $v < 0) {
                    $problems[] = "{$key} must be a number ≥ 0";

                    return null;
                }

                return (string) $v;
            };

            if (! $sku) {
                $problems[] = 'sku is required';
            } elseif (mb_strlen($sku) > 64) {
                $problems[] = 'sku is longer than 64 characters';
            } elseif (isset($seenSkus[$sku])) {
                $problems[] = "sku {$sku} appears twice in the file (row {$seenSkus[$sku]})";
            }
            if (! $name) {
                $problems[] = 'name is required';
            }
            if (! in_array($unit, $units, true)) {
                $problems[] = "unit must be one of: ".implode(', ', $units);
            }
            if ($tax !== null && ! in_array(mb_strtolower($tax), $taxes, true)) {
                $problems[] = "tax \"{$tax}\" does not exist (create it under Settings → Tax rates)";
            }
            if (! in_array($status, ['active', 'inactive'], true)) {
                $problems[] = 'status must be active or inactive';
            }

            $prices = [
                'purchase_price' => $number('purchase_price'),
                'selling_price' => $number('selling_price', true),
                'minimum_stock' => $number('minimum_stock'),
                'opening_stock' => $number('opening_stock'),
            ];
            if ($prices['opening_stock'] !== null && ! (config("oms.units.{$unit}.allows_decimal") ?? false) && floor((float) $prices['opening_stock']) != (float) $prices['opening_stock']) {
                $problems[] = "opening_stock must be a whole number for unit {$unit}";
            }

            $barcodes = collect(preg_split('/[,;\s]+/', (string) ($raw['barcodes'] ?? ''), -1, PREG_SPLIT_NO_EMPTY))->map(fn ($b) => trim($b))->unique()->values()->all();
            foreach ($barcodes as $barcode) {
                $owner = $barcodeOwners[$barcode] ?? null;
                if ($owner !== null && $owner !== $sku) {
                    $problems[] = "barcode {$barcode} already belongs to SKU {$owner}";
                } elseif (isset($seenBarcodes[$barcode]) && $seenBarcodes[$barcode] !== $sku) {
                    $problems[] = "barcode {$barcode} is used twice in the file";
                }
                $seenBarcodes[$barcode] = $sku;
            }

            if ($problems !== []) {
                $errors[$line] = implode('; ', $problems);

                continue;
            }

            $seenSkus[$sku] = $line;
            $valid[] = [
                'sku' => $sku,
                'name' => mb_substr($name, 0, 255),
                'category' => $text('category'),
                'unit' => $unit,
                'tax' => $tax,
                'hsn' => $text('hsn'),
                'status' => RecordStatus::from($status),
                'description' => $text('description'),
                'barcodes' => $barcodes,
            ] + $prices;
        }

        return [$valid, $errors];
    }
}
