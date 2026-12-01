<?php

namespace App\Filament\Admin\Resources\Subscriptions\RelationManagers;

use App\Filament\Admin\Resources\Tenants\RelationManagers\HistoryRelationManager as TenantHistory;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class HistoryRelationManager extends RelationManager
{
    protected static string $relationship = 'history';

    protected static ?string $title = 'History';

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
                TextColumn::make('changes')->label('Change')->wrap()
                    ->state(fn ($record) => TenantHistory::describe($record->new_values)),
                TextColumn::make('notes')->placeholder('—')->wrap(),
                TextColumn::make('performer.name')->label('By')->placeholder('System'),
            ]);
    }
}
