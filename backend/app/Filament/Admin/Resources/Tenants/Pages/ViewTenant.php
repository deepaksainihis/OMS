<?php

namespace App\Filament\Admin\Resources\Tenants\Pages;

use App\Filament\Admin\Actions\AdminActions;
use App\Filament\Admin\Resources\Tenants\TenantResource;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewTenant extends ViewRecord
{
    protected static string $resource = TenantResource::class;

    protected function getHeaderActions(): array
    {
        return [
            AdminActions::recordPayment(),
            AdminActions::changePlan(),
            ActionGroup::make([
                EditAction::make(),
                AdminActions::suspendBusiness(),
                AdminActions::reactivateBusiness(),
            ])->button()->label('More')->color('gray'),
        ];
    }
}
