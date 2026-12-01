<?php

namespace App\Support;

/**
 * "Rupees One Thousand Two Hundred Fifty and Fifty Paise Only".
 * INR uses the Indian system (thousand, lakh, crore); other currencies use
 * thousand / million / billion.
 */
final class AmountInWords
{
    private const ONES = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten',
        'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];

    private const TENS = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

    /** Major / minor unit names per currency (fallback: code + "cents"). */
    private const UNITS = [
        'INR' => ['Rupees', 'Paise'], 'AED' => ['Dirhams', 'Fils'], 'USD' => ['Dollars', 'Cents'], 'EUR' => ['Euros', 'Cents'],
        'GBP' => ['Pounds', 'Pence'], 'SAR' => ['Riyals', 'Halalas'], 'KWD' => ['Dinars', 'Fils'], 'OMR' => ['Rials', 'Baisa'],
        'BHD' => ['Dinars', 'Fils'], 'QAR' => ['Riyals', 'Dirhams'], 'NPR' => ['Rupees', 'Paisa'], 'LKR' => ['Rupees', 'Cents'],
    ];

    public static function format(string $amount, string $currency, int $decimals): string
    {
        [$major, $minor] = self::UNITS[$currency] ?? [$currency, 'Cents'];
        $negative = str_starts_with(trim($amount), '-');
        $parts = explode('.', number_format(abs((float) $amount), $decimals, '.', ''));
        $whole = (int) $parts[0];
        $fraction = $decimals > 0 ? (int) $parts[1] : 0;

        $words = ($negative ? 'Minus ' : '').$major.' '.(self::spell($whole, $currency === 'INR') ?: 'Zero');
        if ($fraction > 0) {
            $words .= ' and '.self::spell($fraction, $currency === 'INR').' '.$minor;
        }

        return $words.' Only';
    }

    private static function spell(int $n, bool $indian): string
    {
        if ($n === 0) {
            return '';
        }

        $groups = $indian
            ? [[10000000, 'Crore'], [100000, 'Lakh'], [1000, 'Thousand'], [1, '']]
            : [[1000000000, 'Billion'], [1000000, 'Million'], [1000, 'Thousand'], [1, '']];

        $words = [];
        foreach ($groups as [$size, $name]) {
            if ($n >= $size) {
                $chunk = intdiv($n, $size);
                $n %= $size;
                // Above a crore the Indian system repeats (e.g. "Ten Thousand Crore").
                $text = ($indian && $size === 10000000 && $chunk > 99) ? self::spell($chunk, true) : self::belowThousand($chunk);
                $words[] = trim($text.' '.$name);
            }
        }

        return implode(' ', $words);
    }

    private static function belowThousand(int $n): string
    {
        $words = [];
        if ($n >= 100) {
            $words[] = self::ONES[intdiv($n, 100)].' Hundred';
            $n %= 100;
        }
        if ($n >= 20) {
            $words[] = trim(self::TENS[intdiv($n, 10)].' '.self::ONES[$n % 10]);
        } elseif ($n > 0) {
            $words[] = self::ONES[$n];
        }

        return implode(' ', $words);
    }
}
