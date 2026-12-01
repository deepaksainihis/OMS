<?php

namespace App\Filament\Business\Pages;

use App\Models\User;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Owner-facing subscription page: plan, period, status, payment history.
 * Read-only — renewals are recorded and approved by the Super Admin.
 */
class SubscriptionInfo extends AccessBlocked
{
    protected static ?string $slug = 'subscription';

    protected static bool $shouldRegisterNavigation = true;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Subscription';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->can('subscription.view');
    }

    public function getTitle(): string
    {
        return 'Subscription';
    }

    public function isOwner(): bool
    {
        return true; // access already limited to users with subscription.view
    }
}
