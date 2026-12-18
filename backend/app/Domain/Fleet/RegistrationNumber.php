<?php

namespace App\Domain\Fleet;

/** Indian vehicle registration numbers: stored compact, shown spaced. */
final class RegistrationNumber
{
    /** "kl 07-ab 1234" → "KL07AB1234". Spacing, dashes, dots and case never make two numbers different. */
    public static function normalize(?string $input): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $input));
    }

    /** "KL07AB1234" → "KL 07 AB 1234"; "22BH1234AA" → "22 BH 1234 AA"; anything else unchanged. */
    public static function display(string $normalized): string
    {
        if (preg_match('/^([A-Z]{2})(\d{1,2})([A-Z]{0,3})(\d{1,4})$/', $normalized, $m)) {
            return implode(' ', array_filter([$m[1], $m[2], $m[3], $m[4]], fn ($p) => $p !== ''));
        }
        if (preg_match('/^(\d{2})(BH)(\d{4})([A-Z]{1,2})$/', $normalized, $m)) {
            return "{$m[1]} {$m[2]} {$m[3]} {$m[4]}";
        }

        return $normalized;
    }
}
