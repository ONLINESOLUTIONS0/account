<?php

declare(strict_types=1);

namespace App\Support;

use App\Domains\Accounting\Exceptions\AccountingValidationException;

/**
 * Exact fixed-point monetary arithmetic using integer minor units (paise/cents) and bcmath.
 * Floating-point inputs are explicitly rejected to prevent rounding drift.
 */
final class Money
{
    public const VALID_SCALES = [1, 100, 1000];

    public static function toMinor(int|string $amount, int $scale = 100): int
    {
        if (! in_array($scale, self::VALID_SCALES, true)) {
            throw new AccountingValidationException("Unsupported currency scale: {$scale}");
        }

        $raw = trim((string) $amount);
        if ($raw === '' || ! preg_match('/^[+-]?(?:\d+(?:\.\d+)?|\.\d+)$/', $raw)) {
            throw new AccountingValidationException("Invalid monetary amount: {$raw}");
        }

        // Multiply using high precision then apply deterministic ROUND_HALF_UP.
        $scaled = bcmul($raw, (string) $scale, 8);

        return self::roundHalfUpToInt($scaled);
    }

    public static function fromMinor(int $minorAmount, int $scale = 100): string
    {
        if (! in_array($scale, self::VALID_SCALES, true)) {
            throw new AccountingValidationException("Unsupported currency scale: {$scale}");
        }

        $precision = match ($scale) {
            1 => 0,
            100 => 2,
            1000 => 3,
        };

        return bcdiv((string) $minorAmount, (string) $scale, $precision);
    }

    public static function normalizeFxRate(int|string $rate): string
    {
        $raw = trim((string) $rate);
        if ($raw === '' || ! preg_match('/^\+?(?:\d+(?:\.\d+)?|\.\d+)$/', $raw)) {
            throw new AccountingValidationException("Invalid exchange rate: {$raw}");
        }
        if (bccomp($raw, '0', 8) <= 0) {
            throw new AccountingValidationException("Exchange rate must be strictly positive: {$raw}");
        }

        return bcadd($raw, '0', 6);
    }

    public static function convertToBaseMinor(int $amountMinor, string $exchangeRate = '1.000000'): int
    {
        if ($amountMinor <= 0) {
            throw new AccountingValidationException('Ledger line amount_minor must be strictly positive.');
        }

        $rate = self::normalizeFxRate($exchangeRate);
        $product = bcmul((string) $amountMinor, $rate, 8);

        return self::roundHalfUpToInt($product);
    }

    public static function formatIndian(int $minorAmount, int $scale = 100, string $symbol = '₹'): string
    {
        $sign = $minorAmount < 0 ? '-' : '';
        $decimal = self::fromMinor(abs($minorAmount), $scale);

        if (str_contains($decimal, '.')) {
            [$intPart, $fracPart] = explode('.', $decimal, 2);
            $fracSuffix = ".{$fracPart}";
        } else {
            $intPart = $decimal;
            $fracSuffix = '';
        }

        if (strlen($intPart) > 3) {
            $lastThree = substr($intPart, -3);
            $rest = substr($intPart, 0, -3);
            $groups = [];
            while (strlen($rest) > 2) {
                $groups[] = substr($rest, -2);
                $rest = substr($rest, 0, -2);
            }
            if ($rest !== '') {
                $groups[] = $rest;
            }
            $grouped = implode(',', array_reverse($groups)).','.$lastThree;
        } else {
            $grouped = $intPart;
        }

        return "{$sign}{$symbol}{$grouped}{$fracSuffix}";
    }

    private static function roundHalfUpToInt(string $decimalString): int
    {
        $negative = str_starts_with($decimalString, '-');
        $absValue = ltrim($decimalString, '+-');
        if (! str_contains($absValue, '.')) {
            return $negative ? -(int) $absValue : (int) $absValue;
        }

        [$whole, $frac] = explode('.', $absValue, 2);
        $roundedAbs = $whole === '' ? '0' : $whole;
        if (isset($frac[0]) && (int) $frac[0] >= 5) {
            $roundedAbs = bcadd($roundedAbs, '1', 0);
        }

        $result = (int) $roundedAbs;

        return $negative ? -$result : $result;
    }
}
