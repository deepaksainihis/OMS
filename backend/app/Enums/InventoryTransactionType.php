<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum InventoryTransactionType: string implements HasColor, HasLabel
{
    case Opening = 'opening';
    case Addition = 'addition';
    case Deduction = 'deduction';
    case Sale = 'sale';
    case SaleCancellation = 'sale_cancellation';
    case SalesReturn = 'sales_return';
    case Adjustment = 'adjustment';

    public function getLabel(): string
    {
        return match ($this) {
            self::Opening => 'Opening stock',
            self::Addition => 'Stock addition',
            self::Deduction => 'Stock deduction',
            self::Sale => 'Sale',
            self::SaleCancellation => 'Sale cancellation',
            self::SalesReturn => 'Sales return',
            self::Adjustment => 'Manual adjustment',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Opening => 'info',
            self::Addition => 'success',
            self::Deduction => 'danger',
            self::Sale => 'primary',
            self::SaleCancellation => 'warning',
            self::SalesReturn => 'warning',
            self::Adjustment => 'gray',
        };
    }
}
