<?php

namespace App\Filament\Business\Resources\Products\Pages;

use App\Enums\RecordStatus;
use App\Filament\Business\Resources\Products\ProductResource;
use App\Models\Product;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }

    public function getTabs(): array
    {
        return [
            'active' => Tab::make('Active')->modifyQueryUsing(fn (Builder $query) => $query->where('status', RecordStatus::Active)),
            'low' => Tab::make('Low stock')
                ->badge(fn () => Product::query()->where('status', RecordStatus::Active)->lowStock()->count() ?: null)
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', RecordStatus::Active)->lowStock()),
            'inactive' => Tab::make('Inactive')->modifyQueryUsing(fn (Builder $query) => $query->where('status', RecordStatus::Inactive)),
            'all' => Tab::make('All'),
        ];
    }
}
