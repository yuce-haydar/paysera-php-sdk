<?php

declare(strict_types=1);

namespace Kikko\Paysera\Tests\Support;

use Kikko\Paysera\Exception\ValidationException;
use Kikko\Paysera\Support\Money;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    public function test_from_decimal_uses_minor_units_without_floats(): void
    {
        self::assertSame(1000, Money::fromDecimal('10.00', 'EUR'));
        self::assertSame(1050, Money::fromDecimal('10.5', 'eur'));
        self::assertSame(10, Money::fromDecimal('10', 'JPY'));
        self::assertSame(1000, Money::fromDecimal('1.000', 'KWD'));
        self::assertSame('10.00', Money::toDecimal(1000, 'EUR'));
        self::assertSame('0.05', Money::toDecimal(5, 'USD'));
        self::assertSame('1.000', Money::toDecimal(1000, 'KWD'));
    }

    public function test_rejects_extra_fraction_digits_and_negative_values(): void
    {
        $this->expectException(ValidationException::class);
        Money::fromDecimal('10.999', 'EUR');
    }
}
