<?php

namespace Tests\Unit;

use App\Domain\Parties\Gstin;
use Tests\TestCase;

class GstinTest extends TestCase
{
    public function test_a_well_known_sample_gstin_is_valid(): void
    {
        $this->assertTrue(Gstin::isValid('27AAPFU0939F1ZV'));   // sample GSTIN widely used in GST documentation
        $this->assertSame('27', Gstin::stateCode('27AAPFU0939F1ZV'));
    }

    public function test_typing_mistakes_and_bad_formats_are_rejected(): void
    {
        $this->assertFalse(Gstin::isValid('27AAPFU0939F1ZW'));   // wrong check character
        $this->assertFalse(Gstin::isValid('27AAPFU0938F1ZV'));   // one digit mistyped
        $this->assertFalse(Gstin::isValid('99AAPFU0939F1Z'.Gstin::checkCharacter('99AAPFU0939F1Z')));  // unknown state
        $this->assertFalse(Gstin::isValid('27AAPFU0939F1AV'));   // 14th character must be Z
        $this->assertFalse(Gstin::isValid('27AAPFU0939F'));
    }

    public function test_normalize(): void
    {
        $this->assertSame('27AAPFU0939F1ZV', Gstin::normalize(' 27aapfu0939f1zv '));
        $this->assertSame('32ABCDE1234F1Z5', Gstin::normalize('32-abcde-1234-f1z5'));
    }
}
