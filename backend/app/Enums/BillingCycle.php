<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum BillingCycle: string implements HasColor, HasLabel
{
    case Monthly = 'monthly';
    case Yearly = 'yearly';

    /** Length of one billing period (spec: 30-day / 365-day cycles). */
    public function days(): int
    {
        return match ($this) {
            self::Monthly => 30,
            self::Yearly => 365,
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Monthly => 'Monthly',
            self::Yearly => 'Yearly',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Monthly => 'info',
            self::Yearly => 'success',
        };
    }
}
