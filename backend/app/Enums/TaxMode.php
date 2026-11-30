<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum TaxMode: string implements HasColor, HasLabel
{
    case None = 'none';
    case Standard = 'standard';
    case GstIndia = 'gst_india';

    public function getLabel(): string
    {
        return match ($this) {
            self::None => 'No tax',
            self::Standard => 'Standard (VAT / Sales tax)',
            self::GstIndia => 'GST (India)',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::None => 'gray',
            self::Standard => 'info',
            self::GstIndia => 'primary',
        };
    }
}
