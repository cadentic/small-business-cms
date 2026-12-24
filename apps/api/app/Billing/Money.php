<?php

namespace App\Billing;

/** Amounts are kept in rupees with two decimals; words follow the Indian system (lakh, crore). */
final class Money
{
    public static function round(float $amount): float
    {
        return round($amount + 0.0, 2);
    }

    public static function format(float $amount, string $currency = 'INR'): string
    {
        $negative = $amount < 0;
        [$whole, $paise] = explode('.', number_format(abs($amount), 2, '.', ''));

        // 12,34,567.89 (Indian grouping)
        $last3 = substr($whole, -3);
        $rest = substr($whole, 0, -3);
        $grouped = $rest === '' ? $last3 : preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest).','.$last3;

        return ($negative ? '-' : '').($currency === 'INR' ? 'Rs. ' : $currency.' ').$grouped.'.'.$paise;
    }

    public static function words(float $amount): string
    {
        $rupees = (int) floor(abs($amount));
        $paise = (int) round((abs($amount) - $rupees) * 100);

        $text = ucfirst(($rupees === 0 ? 'zero' : self::indian($rupees)).' rupees');
        if ($paise > 0) {
            $text .= ' and '.self::indian($paise).' paise';
        }

        return $text.' only';
    }

    private static function indian(int $n): string
    {
        $parts = [];
        foreach ([10000000 => 'crore', 100000 => 'lakh', 1000 => 'thousand', 100 => 'hundred'] as $size => $name) {
            if ($n >= $size) {
                $parts[] = self::indian(intdiv($n, $size)).' '.$name;
                $n %= $size;
            }
        }
        if ($n > 0) {
            $parts[] = self::belowHundred($n);
        }

        return implode(' ', $parts);
    }

    private static function belowHundred(int $n): string
    {
        $ones = ['', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];
        $tens = ['', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];

        return $n < 20 ? $ones[$n] : trim($tens[intdiv($n, 10)].' '.$ones[$n % 10]);
    }
}
