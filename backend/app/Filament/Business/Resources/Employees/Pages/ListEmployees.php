<?php

namespace App\Filament\Business\Resources\Employees\Pages;

use App\Filament\Business\Resources\Employees\EmployeeResource;
use App\Services\PlanLimitService;
use App\Tenancy\TenantContext;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListEmployees extends ListRecords
{
    protected static string $resource = EmployeeResource::class;

    public function getSubheading(): ?string
    {
        $limits = app(PlanLimitService::class);
        $tenant = TenantContext::tenant();

        return 'Active employees: '.$limits->usage($tenant)['employees'].' / '.($limits->limit($tenant, 'employees') ?? 'unlimited').' (owner not counted)';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
