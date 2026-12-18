<?php

namespace Tests\Unit;

use App\Domain\Fleet\RegistrationNumber;
use PHPUnit\Framework\TestCase;

class RegistrationNumberTest extends TestCase
{
    public function test_normalize_ignores_spacing_punctuation_and_case(): void
    {
        foreach (['KL 07 AB 1234', 'kl07ab1234', 'KL-07-AB-1234', ' kl.07.ab.1234 '] as $input) {
            $this->assertSame('KL07AB1234', RegistrationNumber::normalize($input));
        }
        $this->assertSame('', RegistrationNumber::normalize(null));
    }

    public function test_display_spaces_common_formats(): void
    {
        $this->assertSame('KL 07 AB 1234', RegistrationNumber::display('KL07AB1234'));
        $this->assertSame('KL 7 A 99', RegistrationNumber::display('KL7A99'));
        $this->assertSame('DL 3 CAB 1234', RegistrationNumber::display('DL3CAB1234'));  // cosmetic only; never used for matching
        $this->assertSame('22 BH 1234 AA', RegistrationNumber::display('22BH1234AA'));
        $this->assertSame('TEMP123X', RegistrationNumber::display('TEMP123X'));
    }
}
