<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum BarcodeType: string implements HasColor, HasLabel
{
    case Ean13 = 'ean13';
    case Ean8 = 'ean8';
    case Upc = 'upc';
    case Code128 = 'code128';
    case Code39 = 'code39';
    case Qr = 'qr';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::Ean13 => 'EAN-13',
            self::Ean8 => 'EAN-8',
            self::Upc => 'UPC',
            self::Code128 => 'Code 128',
            self::Code39 => 'Code 39',
            self::Qr => 'QR code',
            self::Other => 'Other',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Ean13 => 'gray',
            self::Ean8 => 'gray',
            self::Upc => 'gray',
            self::Code128 => 'gray',
            self::Code39 => 'gray',
            self::Qr => 'gray',
            self::Other => 'gray',
        };
    }
}
