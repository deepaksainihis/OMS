<?php

namespace App\Filament\Admin\Resources\Tenants\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Append-only audit of subscription and business status actions. */
class HistoryRelationManager extends RelationManager
{
    protected static string $relationship = 'subscriptionHistory';

    protected static ?string $title = 'Activity';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('performer'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime(),
                TextColumn::make('action')->badge()->color('gray')
                    ->formatStateUsing(fn (string $state) => str($state)->replace('_', ' ')->ucfirst()),
                TextColumn::make('subscription_id')->label('Subscription')->prefix('#')->placeholder('—'),
                TextColumn::make('changes')->label('Change')->wrap()
                    ->state(fn ($record) => self::describe($record->new_values)),
                TextColumn::make('notes')->placeholder('—')->wrap(),
                TextColumn::make('performer.name')->label('By')->placeholder('System'),
            ]);
    }

    /** Human-readable "key: value · key: value" summary of a history change set. */
    public static function describe(?array $values): string
    {
        return collect($values ?? [])
            ->map(function ($value, string $key): string {
                if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}T/', $value)) {
                    $value = \Carbon\Carbon::parse($value)->format('d M Y');
                }

                return str($key)->replace('_', ' ').': '.(is_scalar($value) ? $value : ($value === null ? '—' : json_encode($value)));
            })
            ->implode(' · ');
    }
}
