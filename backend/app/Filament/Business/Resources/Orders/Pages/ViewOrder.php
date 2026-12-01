<?php

namespace App\Filament\Business\Resources\Orders\Pages;

use App\Filament\Business\Resources\Orders\OrderActions;
use App\Filament\Business\Resources\Orders\OrderResource;
use Filament\Resources\Pages\ViewRecord;

class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    public function getTitle(): string
    {
        return 'Order '.$this->getRecord()->order_number;
    }

    protected function getHeaderActions(): array
    {
        return [
            OrderActions::downloadInvoice(),
            OrderActions::recordPayment(),
            OrderActions::returnItems(),
            OrderActions::cancel(),
        ];
    }
}
