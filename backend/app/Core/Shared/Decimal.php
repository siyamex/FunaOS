<?php

namespace App\Core\Shared;

use InvalidArgumentException;

/**
 * Immutable BCmath-backed arbitrary precision decimal arithmetic helper.
 * Financial and quantity calculations must never use IEEE-754 floats.
 */
final class Decimal
{
    public const SCALE = 6;

    public static function normalize(string|int $value): string
    {
        $str = trim((string) $value);
        if (! preg_match('/^-?\d+(\.\d+)?$/', $str)) {
            throw new InvalidArgumentException("Invalid decimal value: {$value}");
        }

        return bcadd($str, '0', self::SCALE);
    }

    public static function add(string|int $a, string|int $b, int $scale = self::SCALE): string
    {
        return bcadd(self::normalize($a), self::normalize($b), $scale);
    }

    public static function sub(string|int $a, string|int $b, int $scale = self::SCALE): string
    {
        return bcsub(self::normalize($a), self::normalize($b), $scale);
    }

    public static function mul(string|int $a, string|int $b, int $scale = self::SCALE): string
    {
        return bcmul(self::normalize($a), self::normalize($b), $scale);
    }

    public static function div(string|int $a, string|int $b, int $scale = self::SCALE): string
    {
        $divisor = self::normalize($b);
        if (bccomp($divisor, '0', self::SCALE) === 0) {
            throw new InvalidArgumentException('Division by zero in Decimal::div.');
        }

        return bcdiv(self::normalize($a), $divisor, $scale);
    }

    public static function comp(string|int $a, string|int $b, int $scale = self::SCALE): int
    {
        return bccomp(self::normalize($a), self::normalize($b), $scale);
    }

    public static function round(string|int $value, int $precision = 2): string
    {
        $normalized = self::normalize($value);
        $sign = str_starts_with($normalized, '-') ? '-1' : '1';
        $factor = '0.' . str_repeat('0', $precision) . '5';
        $adjusted = bcadd($normalized, bcmul($sign, $factor, self::SCALE), self::SCALE);

        return bcadd($adjusted, '0', $precision);
    }
}
