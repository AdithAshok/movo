<?php

namespace Tests\Unit;

use App\Domain\Identity\Phone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PhoneTest extends TestCase
{
    /** @return array<string, array{?string, ?string}> */
    public static function numbers(): array
    {
        return [
            'plain' => ['9847012345', '+919847012345'],
            'spaced' => ['98470 12345', '+919847012345'],
            'plus 91' => ['+91 98470-12345', '+919847012345'],
            '91 prefix' => ['919847012345', '+919847012345'],
            'leading 0' => ['09847012345', '+919847012345'],
            'landline-like start' => ['4842345678', null],
            'too short' => ['984701234', null],
            'too long' => ['98470123456', null],
            'email' => ['owner@example.com', null],
            'null' => [null, null],
        ];
    }

    #[DataProvider('numbers')]
    public function test_normalize(?string $input, ?string $expected): void
    {
        $this->assertSame($expected, Phone::normalize($input));
    }
}
