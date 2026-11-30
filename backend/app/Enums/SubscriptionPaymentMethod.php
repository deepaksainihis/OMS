<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum SubscriptionPaymentMethod: string implements HasColor, HasLabel
{
    case BankTransfer = 'bank_transfer';
    case Upi = 'upi';
    case Cash = 'cash';
    case Cheque = 'cheque';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::BankTransfer => 'Bank transfer',
            self::Upi => 'UPI',
            self::Cash => 'Cash',
            self::Cheque => 'Cheque',
            self::Other => 'Other',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::BankTransfer => 'info',
            self::Upi => 'info',
            self::Cash => 'info',
            self::Cheque => 'info',
            self::Other => 'gray',
        };
    }
}
