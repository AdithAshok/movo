<?php

namespace App\Domain\Parties;

/** Indian GST identification number: 2-digit state code, PAN, entity number, "Z", check character. */
final class Gstin
{
    private const CHARS = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    public static function normalize(?string $input): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $input));
    }

    /** Format, a known state code and the check character (catches most typing mistakes). */
    public static function isValid(string $gstin): bool
    {
        if (! preg_match('/^(\d{2})[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $gstin, $m)) {
            return false;
        }
        if (! array_key_exists($m[1], config('india.states'))) {
            return false;
        }

        return $gstin[14] === self::checkCharacter(substr($gstin, 0, 14));
    }

    public static function stateCode(string $gstin): string
    {
        return substr($gstin, 0, 2);
    }

    /** GSTN check-digit algorithm (base 36, alternating factors 1 and 2). */
    public static function checkCharacter(string $first14): string
    {
        $sum = 0;
        foreach (str_split($first14) as $i => $char) {
            $product = strpos(self::CHARS, $char) * ($i % 2 === 0 ? 1 : 2);
            $sum += intdiv($product, 36) + $product % 36;
        }

        return self::CHARS[(36 - $sum % 36) % 36];
    }
}
