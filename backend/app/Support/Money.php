<?php

namespace App\Support;

use Illuminate\Support\Number;

/**
 * Money is stored as integer minor units (paise) so arithmetic is exact without bcmath.
 * shortcut: INR only; pass the organisation's currency when multi-currency arrives.
 */
final class Money
{
    /** "12,45,000.5" / "₹ 1245000" / 1245000 → 124500050 / 124500000; null for empty or invalid input. */
    public static function toMinor(string|int|null $amount): ?int
    {
        $text = preg_replace('/[\s,₹]/u', '', (string) $amount);
        if ($text === '' || ! preg_match('/^(\d{1,13})(?:\.(\d{1,2}))?$/', $text, $m)) {
            return null;
        }

        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
    }

    /** 124500050 → "₹12,45,000.50" (Indian digit grouping). */
    public static function format(?int $minor): string
    {
        return $minor === null ? '—' : (string) Number::currency($minor / 100, in: 'INR', locale: 'en_IN');
    }

    /** For form inputs and CSV: 124500050 → "1245000.50"; -5 → "-0.05". */
    public static function toInput(?int $minor): string
    {
        if ($minor === null) {
            return '';
        }
        $abs = abs($minor);

        return ($minor < 0 ? '-' : '').intdiv($abs, 100).'.'.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
    }
}
