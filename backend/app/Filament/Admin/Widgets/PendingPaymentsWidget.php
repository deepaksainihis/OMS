<?php

namespace App\Filament\Admin\Widgets;

use App\Enums\SubscriptionPaymentStatus;
use App\Filament\Admin\Actions\AdminActions;
use App\Models\SubscriptionPayment;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class PendingPaymentsWidget extends TableWidget
{
    protected static ?int $sort = 2;

    protected static ?string $heading = 'Payments awaiting approval';

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => SubscriptionPayment::query()->with(['tenant', 'subscription'])->where('status', SubscriptionPaymentStatus::Pending))
            ->defaultSort('payment_date')
            ->emptyStateHeading('No payments waiting')
            ->emptyStateDescription('Recorded payments that need approval will appear here.')
            ->columns([
                TextColumn::make('tenant.business_name')->label('Business')->description(fn ($record) => $record->tenant?->business_code),
                TextColumn::make('subscription.plan_snapshot.name')->label('Plan'),
                TextColumn::make('amount')->money(fn ($record) => $record->currency_code),
                TextColumn::make('payment_method')->label('Method')->badge(),
                TextColumn::make('payment_reference')->label('Reference')->placeholder('—'),
                TextColumn::make('payment_date')->date(),
            ])
            ->recordActions([AdminActions::approvePayment(), AdminActions::rejectPayment()]);
    }
}
