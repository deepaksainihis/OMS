<?php

namespace App\Filament\Admin\Resources\Subscriptions\Pages;

use App\Filament\Admin\Actions\AdminActions;
use App\Filament\Admin\Resources\Subscriptions\SubscriptionResource;
use Filament\Resources\Pages\ViewRecord;

class ViewSubscription extends ViewRecord
{
    protected static string $resource = SubscriptionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            AdminActions::recordPayment(),
            AdminActions::extend(),
            AdminActions::suspendSubscription(),
            AdminActions::resumeSubscription(),
            AdminActions::cancelSubscription(),
        ];
    }
}
