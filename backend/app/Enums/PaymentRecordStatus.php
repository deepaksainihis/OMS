<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum PaymentRecordStatus: string implements HasColor, HasLabel
{
    case Completed = 'completed';
    case Pending = 'pending';
    case Bounced = 'bounced';

    public function getLabel(): string
    {
        return match ($this) {
            self::Completed => 'Completed',
            self::Pending => 'Pending clearance',
            self::Bounced => 'Bounced',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Completed => 'success',
            self::Pending => 'warning',
            self::Bounced => 'danger',
        };
    }
}
