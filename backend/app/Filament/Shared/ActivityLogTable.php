<?php

namespace App\Filament\Shared;

use App\Models\ActivityLog;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Audit-log table shared by the Super Admin and Business portals (read-only). */
final class ActivityLogTable
{
    public static function configure(Table $table, bool $platform): Table
    {
        return $table
            // Filament injects closure arguments BY NAME: it must be $query.
            ->modifyQueryUsing(fn (Builder $query) => $query->with($platform ? ['user', 'platformUser', 'tenant'] : ['user', 'platformUser']))
            ->defaultSort('id', 'desc')
            ->columns(array_values(array_filter([
                TextColumn::make('created_at')->label('When')->dateTime()->sortable(),
                $platform ? TextColumn::make('tenant.business_name')->label('Business')->placeholder('Platform')->searchable() : null,
                TextColumn::make('actor')->label('By')
                    ->state(fn (ActivityLog $r) => $r->platformUser ? $r->platformUser->name.' (platform)' : ($r->user?->name ?? 'System / unknown')),
                TextColumn::make('action')->badge()->searchable()
                    ->color(fn (string $state) => str_contains($state, 'failed') || str_contains($state, 'suspended') || str_contains($state, 'cancelled') ? 'danger' : 'gray')
                    ->formatStateUsing(fn (string $state) => str($state)->replace(['.', '_'], ' ')->ucfirst()),
                TextColumn::make('entity')->label('Record')
                    ->state(fn (ActivityLog $r) => $r->entity_type ? "{$r->entity_type} #{$r->entity_id}" : '—'),
                TextColumn::make('details')->wrap()->limit(120)
                    ->state(fn (ActivityLog $r) => $r->details ? collect($r->details)->map(fn ($v, $k) => $k.': '.(is_scalar($v) ? $v : json_encode($v)))->implode(' · ') : '—'),
                TextColumn::make('ip_address')->label('IP')->toggleable(isToggledHiddenByDefault: true),
            ])))
            ->filters(array_values(array_filter([
                SelectFilter::make('action')->options(fn () => ActivityLog::query()->distinct()->orderBy('action')->pluck('action', 'action')->all())->searchable(),
                $platform ? SelectFilter::make('tenant_id')->label('Business')->relationship('tenant', 'business_name')->searchable() : null,
                Filter::make('date')
                    ->schema([DatePicker::make('from'), DatePicker::make('until')])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
                        ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))),
            ])));
    }
}
