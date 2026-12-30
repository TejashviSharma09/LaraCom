<?php

namespace Tests\Unit;

use App\Exceptions\InvalidCart;
use App\Services\MinorMoney;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MinorMoneyTest extends TestCase
{
    #[DataProvider('validAmounts')]
    public function test_exact_minor_unit_conversion(string $amount, int $minor, string $decimal): void
    {
        $this->assertSame($minor, MinorMoney::fromDecimal($amount));
        $this->assertSame($decimal, MinorMoney::toDecimal($minor));
    }

    public static function validAmounts(): array
    {
        return [
            ['0.01', 1, '0.01'],
            ['19.99', 1999, '19.99'],
            ['1.2', 120, '1.20'],
            ['100', 10000, '100.00'],
            ['999999.99', 99999999, '999999.99'],
        ];
    }

    #[DataProvider('invalidAmounts')]
    public function test_invalid_catalogue_money_is_rejected(string $amount): void
    {
        $this->expectException(InvalidCart::class);
        MinorMoney::fromDecimal($amount);
    }

    public static function invalidAmounts(): array
    {
        return array_map(fn (string $amount) => [$amount], [
            '', '0', '0.00', '-1', '0.001', '1e3', '1000000', 'NaN', ' 1.00', "1.00\n",
        ]);
    }
}
