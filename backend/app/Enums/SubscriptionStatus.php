<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum SubscriptionStatus: string implements HasColor, HasLabel
{
    case PendingPayment = 'pending_payment';
    case Scheduled = 'scheduled';
    case Active = 'active';
    case Grace = 'grace';
    case Expired = 'expired';
    case Suspended = 'suspended';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::PendingPayment => 'Pending payment',
            self::Scheduled => 'Scheduled',
            self::Active => 'Active',
            self::Grace => 'Grace period',
            self::Expired => 'Expired',
            self::Suspended => 'Suspended',
            self::Cancelled => 'Cancelled',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::PendingPayment => 'warning',
            self::Scheduled => 'info',
            self::Active => 'success',
            self::Grace => 'warning',
            self::Expired => 'danger',
            self::Suspended => 'danger',
            self::Cancelled => 'gray',
        };
    }
}
