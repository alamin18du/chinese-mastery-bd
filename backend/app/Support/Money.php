<?php

namespace App\Support;

final class Money
{
    public static function format(int $minor, string $currency): string
    {
        $symbol = ['BDT' => '৳', 'USD' => '$'][$currency] ?? $currency.' ';

        return $symbol.number_format($minor / 100, $minor % 100 === 0 ? 0 : 2);
    }
}
