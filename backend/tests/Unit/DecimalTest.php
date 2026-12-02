<?php

namespace Tests\Unit;

use App\Core\Shared\Decimal;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class DecimalTest extends TestCase
{
    public function test_precise_bcmath_arithmetic_avoids_float_drift(): void
    {
        $this->assertSame('0.300000', Decimal::add('0.1', '0.2'));
        $this->assertSame('19.980000', Decimal::mul('9.99', '2'));
        $this->assertSame('3.333333', Decimal::div('10', '3'));
        $this->assertSame('10.01', Decimal::round('10.005', 2));
        $this->assertSame('-10.01', Decimal::round('-10.005', 2));
        $this->assertSame(0, Decimal::comp('100.00', '100'));
    }

    public function test_division_by_zero_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Decimal::div('100', '0.000000');
    }
}
