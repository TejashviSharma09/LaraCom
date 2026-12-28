<?php

namespace App\Services;

use App\Exceptions\InvalidCart;

final class MinorMoney
{
    // Products use a positive decimal(8,2) column. Never perform pricing in floats.
    public static function fromDecimal(string $amount): int
    {
        if (! preg_match('/^(\d{1,6})(?:\.(\d{1,2}))?$/D', $amount, $parts)) {
            throw new InvalidCart('A product has an invalid price.');
        }
        $minor = ((int) $parts[1] * 100) + (int) str_pad($parts[2] ?? '', 2, '0');
        if ($minor < 1) {
            throw new InvalidCart('A product has an invalid price.');
        }

        return $minor;
    }

    public static function toDecimal(int $minor): string
    {
        return intdiv($minor, 100).'.'.str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }
}
