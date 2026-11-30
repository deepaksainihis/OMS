<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum OrderStatus: string implements HasColor, HasLabel
{
    case Confirmed = 'confirmed';
    case PartiallyReturned = 'partially_returned';
    case Returned = 'returned';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Confirmed => 'Confirmed',
            self::PartiallyReturned => 'Partially returned',
            self::Returned => 'Returned',
            self::Cancelled => 'Cancelled',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Confirmed => 'success',
            self::PartiallyReturned => 'warning',
            self::Returned => 'gray',
            self::Cancelled => 'danger',
        };
    }
}
