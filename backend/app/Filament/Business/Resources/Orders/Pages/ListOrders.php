<?php

namespace App\Filament\Business\Resources\Orders\Pages;

use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Filament\Business\Resources\Orders\OrderResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [\App\Filament\Business\Resources\Orders\OrderActions::exportOrders()];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('All'),
            'today' => Tab::make('Today')->modifyQueryUsing(fn (Builder $query) => $query->where('created_at', '>=', now()->startOfDay())),
            'unpaid' => Tab::make('Payment due')->modifyQueryUsing(fn (Builder $query) => $query
                ->whereIn('payment_status', [OrderPaymentStatus::Unpaid, OrderPaymentStatus::PartiallyPaid])
                ->whereNot('order_status', OrderStatus::Cancelled)),
            'returns' => Tab::make('With returns')->modifyQueryUsing(fn (Builder $query) => $query->whereIn('order_status', [OrderStatus::PartiallyReturned, OrderStatus::Returned])),
            'cancelled' => Tab::make('Cancelled')->modifyQueryUsing(fn (Builder $query) => $query->where('order_status', OrderStatus::Cancelled)),
        ];
    }
}
