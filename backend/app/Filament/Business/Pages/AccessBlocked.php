<?php

namespace App\Filament\Business\Pages;

use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Services\Access\AccessDecision;
use App\Services\Access\TenantAccessService;
use App\Tenancy\TenantContext;
use Filament\Pages\Page;
use Illuminate\Support\Collection;

/**
 * Shown when a business is suspended, unpaid or expired. Owners still see
 * read-only subscription and payment information (spec §8: restricted
 * owner-facing subscription information). Renewal is handled by the
 * Super Admin after manual payment.
 */
class AccessBlocked extends Page
{
    protected string $view = 'filament.business.pages.access-blocked';

    protected static ?string $slug = 'access-blocked';

    protected static bool $shouldRegisterNavigation = false;

    public function getTitle(): string
    {
        return $this->decision()->allowed ? 'Subscription' : 'Access restricted';
    }

    public function decision(): AccessDecision
    {
        return app(TenantAccessService::class)->check(TenantContext::tenant());
    }

    public function latestSubscription(): ?Subscription
    {
        return Subscription::query()->with('plan')
            ->whereNot('status', SubscriptionStatus::Cancelled)
            ->latest('id')->first();
    }

    /** @return Collection<int, SubscriptionPayment> */
    public function payments(): Collection
    {
        return SubscriptionPayment::query()->latest('payment_date')->limit(10)->get();
    }

    public function isOwner(): bool
    {
        return (bool) auth()->user()?->is_owner;
    }
}
