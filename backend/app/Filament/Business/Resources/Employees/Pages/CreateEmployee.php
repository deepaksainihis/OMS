<?php

namespace App\Filament\Business\Resources\Employees\Pages;

use App\Enums\RecordStatus;
use App\Exceptions\DomainException;
use App\Filament\Business\Resources\Employees\EmployeeResource;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\PlanLimitService;
use App\Tenancy\TenantContext;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateEmployee extends CreateRecord
{
    protected static string $resource = EmployeeResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $role = $data['role'];
        unset($data['role']);

        if (! array_key_exists($role, EmployeeResource::roleOptions())) {
            Notification::make()->danger()->title('Invalid role')->send();
            $this->halt();
        }

        try {
            $status = $data['status'] instanceof RecordStatus ? $data['status'] : RecordStatus::from($data['status']);
            if ($status === RecordStatus::Active) {
                app(PlanLimitService::class)->ensureCanAdd(TenantContext::tenant(), 'employees');
            }
        } catch (DomainException $e) {
            Notification::make()->danger()->title('Employee limit reached')->body($e->getMessage())->persistent()->send();
            $this->halt();
        }

        return DB::transaction(function () use ($data, $role): User {
            $user = User::query()->create($data);
            $user->assignRole($role);
            app(ActivityLogger::class)->log('employee.created', $user, ['role' => $role]);

            return $user;
        });
    }

    protected function getRedirectUrl(): string
    {
        return EmployeeResource::getUrl('index');
    }
}
