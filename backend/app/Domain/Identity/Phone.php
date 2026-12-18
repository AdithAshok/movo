<?php

namespace App\Domain\Identity;

final class Phone
{
    /**
     * Normalise an Indian mobile number to E.164 (+91XXXXXXXXXX), or null if it is not one.
     * Accepts spaces, dashes, brackets, a leading 0, 91 or +91.
     *
     * shortcut: India mobiles only; add libphonenumber when other countries are needed.
     */
    public static function normalize(?string $input): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $input);

        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        return preg_match('/^[6-9]\d{9}$/', $digits) ? '+91'.$digits : null;
    }

    /** "+919847012345" → "+91 98470 12345"; anything else unchanged. */
    public static function display(?string $e164): string
    {
        return preg_match('/^\+91(\d{5})(\d{5})$/', (string) $e164, $m) ? "+91 {$m[1]} {$m[2]}" : (string) $e164;
    }
}
