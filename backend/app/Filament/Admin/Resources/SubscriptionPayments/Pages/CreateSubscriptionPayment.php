<?php

namespace App\Filament\Admin\Resources\SubscriptionPayments\Pages;

use App\Exceptions\DomainException;
use App\Filament\Admin\Resources\SubscriptionPayments\SubscriptionPaymentResource;
use App\Models\Subscription;
use App\Services\SubscriptionService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateSubscriptionPayment extends CreateRecord
{
    protected static string $resource = SubscriptionPaymentResource::class;

    protected static ?string $title = 'Record payment';

    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        $subscription = Subscription::query()->where('tenant_id', $data['tenant_id'])->findOrFail($data['subscription_id']);

        try {
            return app(SubscriptionService::class)->recordPayment($subscription, $data, auth('platform')->user());
        } catch (DomainException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
            $this->halt();
        }
    }

    protected function getRedirectUrl(): string
    {
        return SubscriptionPaymentResource::getUrl('index');
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Payment recorded — awaiting approval';
    }
}
