<?php

namespace App\Shared\Money;

final class Piasters
{
    public static function display(int $piasters): string
    {
        return number_format($piasters / 100, 2, '.', '');
    }

    public static function toPaymobMobile(string $egyptian): string
    {
        return '+20'.ltrim($egyptian, '0');
    }
}
