<?php

namespace App\Filament\Business\Resources\Products\Pages;

use App\Enums\RecordStatus;
use App\Exceptions\DomainException;
use App\Filament\Business\Resources\Products\ProductResource;
use App\Services\InventoryService;
use App\Services\PlanLimitService;
use App\Tenancy\TenantContext;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $opening = (string) ($this->data['opening_stock'] ?? '0');

        try {
            if (($data['status'] ?? null) === RecordStatus::Active->value || ($data['status'] ?? null) === RecordStatus::Active) {
                app(PlanLimitService::class)->ensureCanAdd(TenantContext::tenant(), 'products');
            }

            // Product + opening stock ledger entry are created together or not at all.
            return DB::transaction(function () use ($data, $opening): Model {
                $product = parent::handleRecordCreation($data);

                if ((float) $opening > 0) {
                    app(InventoryService::class)->opening($product, $opening, auth()->user());
                }

                return $product;
            });
        } catch (DomainException $e) {
            Notification::make()->danger()->title('Product not created')->body($e->getMessage())->persistent()->send();
            $this->halt();
        }
    }

    protected function getRedirectUrl(): string
    {
        return ProductResource::getUrl('index');
    }
}
