<?php

namespace App\Services;

/** Fixed two-decimal input. No float conversion, locale guessing or implicit rounding. */
class ExactDecimal
{
    public static function canonical(string $value): ?string
    {
        $value = trim($value);
        if (! preg_match('/^([0-9]{1,10})(?:[.,]([0-9]{1,2}))?$/D', $value, $parts)) {
            return null;
        }
        $whole = ltrim($parts[1], '0') ?: '0';

        return $whole.'.'.str_pad($parts[2] ?? '', 2, '0');
    }

    public static function minor(string $value): int
    {
        $canonical = self::canonical($value);
        if ($canonical === null) {
            throw new \InvalidArgumentException('Importe decimal inválido.');
        }

        return (int) str_replace('.', '', $canonical);
    }

    public static function display(string $value): string
    {
        $canonical = self::canonical($value);
        if ($canonical === null) {
            return $value;
        }
        [$whole, $fraction] = explode('.', $canonical);

        return preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $whole).','.$fraction;
    }
}
