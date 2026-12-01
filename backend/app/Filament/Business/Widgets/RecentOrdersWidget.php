<?php

namespace App\Filament\Business\Widgets;

use App\Filament\Business\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Support\Money;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class RecentOrdersWidget extends TableWidget
{
    protected static ?int $sort = 2;

    protected static ?string $heading = 'Recent orders';

    protected int|string|array $columnSpan = 1;

    public static function canView(): bool
    {
        return OrderResource::canViewAny();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => OrderResource::scopeVisibleOrders(Order::query())->latest()->limit(8))
            ->paginated(false)
            ->emptyStateHeading('No orders yet')
            ->emptyStateDescription('Orders placed from the Android app appear here.')
            ->recordUrl(fn (Order $record) => OrderResource::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('order_number')->label('Order')->description(fn (Order $record) => $record->created_at->diffForHumans()),
                TextColumn::make('customer_snapshot.name')->label('Customer'),
                TextColumn::make('total_amount')->label('Total')->formatStateUsing(fn ($state, Order $record) => Money::format($state, $record->currency_code)),
                TextColumn::make('payment_status')->label('Payment')->badge(),
            ]);
    }
}
