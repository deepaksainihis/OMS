<?php

namespace App\Filament\Business\Resources\Products\Pages;

use App\Enums\RecordStatus;
use App\Exceptions\DomainException;
use App\Filament\Business\Resources\Products\ProductResource;
use App\Services\PlanLimitService;
use App\Tenancy\TenantContext;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

/** Stock is NOT editable here — it changes only through the inventory ledger. */
class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [ViewAction::make(), ProductResource::adjustStockAction()];
    }

    protected function beforeSave(): void
    {
        $reactivating = $this->getRecord()->status !== RecordStatus::Active
            && in_array($this->data['status'] ?? null, [RecordStatus::Active->value, RecordStatus::Active], true);

        if ($reactivating) {
            try {
                app(PlanLimitService::class)->ensureCanAdd(TenantContext::tenant(), 'products');
            } catch (DomainException $e) {
                Notification::make()->danger()->title('Cannot activate product')->body($e->getMessage())->send();
                $this->halt();
            }
        }
    }
}
