<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum PaymentRecordType: string implements HasColor, HasLabel
{
    case Payment = 'payment';
    case Refund = 'refund';

    public function getLabel(): string
    {
        return match ($this) {
            self::Payment => 'Payment',
            self::Refund => 'Refund',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Payment => 'success',
            self::Refund => 'danger',
        };
    }
}
