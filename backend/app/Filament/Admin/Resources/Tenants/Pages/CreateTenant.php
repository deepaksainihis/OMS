<?php

namespace App\Filament\Admin\Resources\Tenants\Pages;

use App\Enums\BillingCycle;
use App\Exceptions\DomainException;
use App\Filament\Admin\Actions\AdminActions;
use App\Filament\Admin\Resources\Tenants\TenantResource;
use App\Models\SubscriptionPlan;
use App\Services\TenantProvisioningService;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/**
 * Business registration (Super Admin only). Creates tenant + owner + roles
 * + pending subscription in one transaction via TenantProvisioningService.
 * The business stays inactive until its payment is approved.
 */
class CreateTenant extends CreateRecord
{
    protected static string $resource = TenantResource::class;

    protected static ?string $title = 'Register business';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            ...TenantResource::detailsSections(),
            Section::make('Owner login')
                ->description('The owner signs in to the Business Portal with the business code + this username (or email / mobile above).')
                ->columns(3)->schema([
                    TextInput::make('owner_username')->label('Username')->required()->alphaDash()->maxLength(50)->default('owner'),
                    TextInput::make('owner_password')->label('Password')->password()->revealable()->required()->minLength(8)->same('owner_password_confirmation'),
                    TextInput::make('owner_password_confirmation')->label('Confirm password')->password()->revealable()->required()->dehydrated(false),
                ]),
            Section::make('Subscription plan')
                ->description('The subscription starts as "Pending payment". Record and approve the payment to activate the business.')
                ->columns(2)->schema(AdminActions::planFields()),
        ]);
    }

    protected function handleRecordCreation(array $data): Model
    {
        $business = Arr::only($data, [
            'business_name', 'business_code', 'owner_name', 'email', 'mobile', 'address', 'city', 'state', 'country',
            'currency_code', 'tax_mode', 'tax_id', 'timezone', 'grace_days',
        ]);
        $business['tax_mode'] = $business['tax_mode'] instanceof \BackedEnum ? $business['tax_mode']->value : $business['tax_mode'];
        $business['grace_days'] = filled($business['grace_days'] ?? null) ? (int) $business['grace_days'] : null;

        try {
            return app(TenantProvisioningService::class)->provision(
                $business,
                ['username' => $data['owner_username'], 'password' => $data['owner_password']],
                SubscriptionPlan::query()->findOrFail($data['plan_id']),
                BillingCycle::from($data['billing_cycle']),
                auth('platform')->user(),
            );
        } catch (DomainException $e) {
            Notification::make()->danger()->title('Could not register business')->body($e->getMessage())->send();
            $this->halt();
        }
    }

    protected function getRedirectUrl(): string
    {
        return TenantResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Business registered — subscription is pending payment';
    }
}
