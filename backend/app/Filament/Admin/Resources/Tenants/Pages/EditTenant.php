<?php

namespace App\Filament\Admin\Resources\Tenants\Pages;

use App\Filament\Admin\Resources\Tenants\TenantResource;
use App\Services\ActivityLogger;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditTenant extends EditRecord
{
    protected static string $resource = TenantResource::class;

    protected function getHeaderActions(): array
    {
        return [ViewAction::make()];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // Business code is immutable; currency is locked once orders exist.
        unset($data['business_code']);

        if ($this->getRecord()->isCurrencyLocked()) {
            unset($data['currency_code']);
        }

        return $data;
    }

    protected function afterSave(): void
    {
        app(ActivityLogger::class)->log('business.updated', $this->getRecord(), ['changes' => array_keys($this->getRecord()->getChanges())], $this->getRecord()->id);
    }
}
