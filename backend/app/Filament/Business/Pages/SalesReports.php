<?php

namespace App\Filament\Business\Pages;

use App\Exports\SalesReportExport;
use App\Models\User;
use App\Services\PlanLimitService;
use App\Services\Reports\SalesReportService;
use App\Support\Money;
use App\Tenancy\TenantContext;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Maatwebsite\Excel\Facades\Excel;
use UnitEnum;

/** Sales, tax (GST) and payment reports for a date range. */
class SalesReports extends Page
{
    protected string $view = 'filament.business.pages.sales-reports';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Sales';

    protected static ?int $navigationSort = 3;

    protected static ?string $title = 'Reports';

    protected static ?string $slug = 'reports';

    /** @var array<string, mixed> */
    public ?array $filters = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->can('reports.view');
    }

    public function mount(): void
    {
        $this->form->fill(['range' => 'this_month', 'from' => now()->startOfMonth()->toDateString(), 'until' => now()->toDateString()]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('filters')->columns(3)->components([
            Select::make('range')->label('Period')->live()
                ->options(['today' => 'Today', 'yesterday' => 'Yesterday', 'this_week' => 'This week', 'this_month' => 'This month', 'last_month' => 'Last month', 'this_year' => 'This year', 'custom' => 'Custom'])
                ->afterStateUpdated(function (?string $state, Set $set): void {
                    $now = now();
                    [$from, $until] = match ($state) {
                        'today' => [$now, $now],
                        'yesterday' => [$now->copy()->subDay(), $now->copy()->subDay()],
                        'this_week' => [$now->copy()->startOfWeek(), $now],
                        'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()],
                        'this_year' => [$now->copy()->startOfYear(), $now],
                        default => [$now->copy()->startOfMonth(), $now],
                    };
                    if ($state !== 'custom') {
                        $set('from', $from->toDateString());
                        $set('until', $until->toDateString());
                    }
                }),
            DatePicker::make('from')->required()->live()->afterStateUpdated(fn (Set $set) => $set('range', 'custom')),
            DatePicker::make('until')->required()->live()->afterOrEqual('from')->afterStateUpdated(fn (Set $set) => $set('range', 'custom')),
        ]);
    }

    public function report(): array
    {
        $from = CarbonImmutable::parse($this->filters['from'] ?? now()->startOfMonth());
        $until = CarbonImmutable::parse($this->filters['until'] ?? now());
        if ($until->lessThan($from)) {
            $until = $from;
        }

        return app(SalesReportService::class)->build($from, $until);
    }

    public function money(float|string|null $value): string
    {
        return Money::format((string) $value);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('download')
                ->label('Download Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->visible(fn () => app(PlanLimitService::class)->hasFeature(TenantContext::tenant(), 'excel_export'))
                ->action(function () {
                    $report = $this->report();

                    return Excel::download(
                        new SalesReportExport($report, Money::currency()),
                        'sales-report-'.TenantContext::tenant()->business_code."-{$report['period']['from']}-to-{$report['period']['to']}.xlsx",
                    );
                }),
        ];
    }
}
