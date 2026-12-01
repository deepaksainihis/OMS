<?php

namespace App\Filament\Business\Resources\Employees\Pages;

use App\Enums\RecordStatus;
use App\Exceptions\DomainException;
use App\Filament\Business\Resources\Employees\EmployeeResource;
use App\Services\ActivityLogger;
use App\Services\PlanLimitService;
use App\Tenancy\TenantContext;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditEmployee extends EditRecord
{
    protected static string $resource = EmployeeResource::class;

    protected function getHeaderActions(): array
    {
        return [EmployeeResource::resetPasswordAction(), EmployeeResource::toggleStatusAction()];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['role'] = $this->getRecord()->roles->first()?->name;

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $role = $data['role'];
        unset($data['role']);

        if (! array_key_exists($role, EmployeeResource::roleOptions())) {
            Notification::make()->danger()->title('Invalid role')->send();
            $this->halt();
        }

        $status = $data['status'] instanceof RecordStatus ? $data['status'] : RecordStatus::from($data['status']);
        if ($status === RecordStatus::Active && $record->status !== RecordStatus::Active) {
            try {
                app(PlanLimitService::class)->ensureCanAdd(TenantContext::tenant(), 'employees');
            } catch (DomainException $e) {
                Notification::make()->danger()->title('Employee limit reached')->body($e->getMessage())->send();
                $this->halt();
            }
        }

        $record->update($data);
        $record->syncRoles([$role]);

        if ($status === RecordStatus::Inactive) {
            $record->tokens()->delete();
        }

        app(ActivityLogger::class)->log('employee.updated', $record, ['role' => $role]);

        return $record;
    }
}
