<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    /** @return array<string, array{string|int|null, ?int}> */
    public static function amounts(): array
    {
        return [
            'whole' => ['1245000', 124500000],
            'indian commas' => ['12,45,000', 124500000],
            'rupee sign and spaces' => ['₹ 12,45,000.50', 124500050],
            'one decimal' => ['10.5', 1050],
            'two decimals' => ['10.05', 1005],
            'integer' => [250, 25000],
            'zero' => ['0', 0],
            'empty' => ['', null],
            'null' => [null, null],
            'three decimals' => ['10.005', null],
            'negative' => ['-5', null],
            'text' => ['ten', null],
            'exponent' => ['1e5', null],
        ];
    }

    #[DataProvider('amounts')]
    public function test_to_minor(string|int|null $input, ?int $expected): void
    {
        $this->assertSame($expected, Money::toMinor($input));
    }

    public function test_input_round_trip(): void
    {
        $this->assertSame('1245000.50', Money::toInput(124500050));
        $this->assertSame('0.05', Money::toInput(5));
        $this->assertSame('-1234.05', Money::toInput(-123405));   // a loss in a report
        $this->assertSame('-0.05', Money::toInput(-5));
        $this->assertSame(124500050, Money::toMinor(Money::toInput(124500050)));
        $this->assertSame('', Money::toInput(null));
    }
}
