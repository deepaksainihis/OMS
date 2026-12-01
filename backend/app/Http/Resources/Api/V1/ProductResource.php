<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/** @mixin Product */
class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'sku' => $this->sku,
            'description' => $this->description,
            'category' => $this->whenLoaded('category', fn () => $this->category ? ['id' => $this->category->id, 'name' => $this->category->name] : null),
            'unit' => $this->unit,
            'allows_decimal' => $this->allowsDecimalQuantity(),
            'selling_price' => (string) $this->selling_price,
            'tax' => $this->whenLoaded('taxRate', fn () => $this->taxRate ? ['name' => $this->taxRate->name, 'rate' => (string) $this->taxRate->rate] : null),
            'stock' => (string) $this->stock,
            'low_stock' => (float) $this->stock <= (float) $this->minimum_stock,
            'barcodes' => $this->whenLoaded('barcodes', fn () => $this->barcodes->pluck('barcode')->all()),
            'image_url' => $this->image ? asset('storage/'.$this->image) : null, // host of the request (works from emulators / LAN)
        ];
    }
}
