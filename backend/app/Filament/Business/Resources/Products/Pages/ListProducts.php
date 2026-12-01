<?php

namespace App\Filament\Business\Resources\Products\Pages;

use App\Enums\RecordStatus;
use App\Exceptions\DomainException;
use App\Exports\ProductsExport;
use App\Filament\Business\Resources\Products\ProductResource;
use App\Models\Product;
use App\Models\User;
use App\Services\Catalog\ProductImportService;
use App\Services\PlanLimitService;
use App\Tenancy\TenantContext;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    private static function canImportExport(): bool
    {
        return app(PlanLimitService::class)->hasFeature(TenantContext::tenant(), 'product_import');
    }

    protected function getHeaderActions(): array
    {
        /** @var User $user */
        $user = auth()->user();

        return [
            CreateAction::make(),
            ActionGroup::make([
                Action::make('importProducts')
                    ->label('Import from Excel / CSV')
                    ->icon(Heroicon::OutlinedArrowUpTray)
                    ->visible(fn () => self::canImportExport() && $user->can('products.create') && $user->can('products.update'))
                    ->modalDescription('Rows are matched by SKU: new SKUs are created (with opening stock), existing ones are updated (stock is not changed). If any row has an error, nothing is imported.')
                    ->schema([
                        FileUpload::make('file')->label('File (.xlsx or .csv)')->required()
                            ->disk('local')->directory('imports/'.TenantContext::id())->visibility('private')
                            ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'text/csv', 'text/plain', 'application/vnd.ms-excel'])
                            ->maxSize(5120),
                    ])
                    ->action(function (array $data, Action $action) use ($user): void {
                        $path = Storage::disk('local')->path($data['file']);

                        try {
                            $result = app(ProductImportService::class)->import($path, $user);
                        } catch (DomainException $e) {
                            Notification::make()->danger()->title('Import not possible')->body($e->getMessage())->persistent()->send();
                            $action->halt();
                        } finally {
                            Storage::disk('local')->delete($data['file']);
                        }

                        if ($result['errors'] !== []) {
                            $lines = collect($result['errors'])->take(15)->map(fn ($msg, $row) => "Row {$row}: {$msg}")->implode("\n");
                            $more = count($result['errors']) > 15 ? "\n… and ".(count($result['errors']) - 15).' more' : '';
                            Notification::make()->danger()->title('Nothing was imported — please fix these rows')->body($lines.$more)->persistent()->send();

                            return;
                        }

                        Notification::make()->success()->title('Import complete')
                            ->body("{$result['created']} product(s) created, {$result['updated']} updated.")->send();
                    }),
                Action::make('exportProducts')
                    ->label('Export products')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->visible(fn () => self::canImportExport())
                    ->action(fn () => Excel::download(new ProductsExport, 'products-'.TenantContext::tenant()->business_code.'-'.now()->format('Y-m-d').'.xlsx')),
                Action::make('importTemplate')
                    ->label('Download import template')
                    ->icon(Heroicon::OutlinedDocumentText)
                    ->visible(fn () => self::canImportExport())
                    ->action(fn () => Excel::download(new ProductsExport(templateOnly: true), 'product-import-template.xlsx')),
            ])->label('Import / Export')->icon(Heroicon::OutlinedTableCells)->button()->color('gray'),
        ];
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
