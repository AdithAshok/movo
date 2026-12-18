<?php

namespace Tests\Unit;

use App\Domain\Documents\ExpiryStatus;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class ExpiryStatusTest extends TestCase
{
    public function test_boundaries(): void
    {
        $today = CarbonImmutable::parse('2026-11-23');

        $this->assertSame(ExpiryStatus::Missing, ExpiryStatus::for(null, $today));
        $this->assertSame(ExpiryStatus::Expired, ExpiryStatus::for($today->subDay(), $today));
        $this->assertSame(ExpiryStatus::Expiring, ExpiryStatus::for($today, $today));             // last valid day
        $this->assertSame(ExpiryStatus::Expiring, ExpiryStatus::for($today->addDays(30), $today));
        $this->assertSame(ExpiryStatus::Valid, ExpiryStatus::for($today->addDays(31), $today));
    }

    public function test_a_utc_date_column_is_compared_with_local_today_by_calendar_date(): void
    {
        $todayInKochi = CarbonImmutable::parse('2026-11-23', 'Asia/Kolkata');
        $expiresIn30Days = CarbonImmutable::parse('2026-12-23', 'UTC');   // how a DATE column comes back

        $this->assertSame(ExpiryStatus::Expiring, ExpiryStatus::for($expiresIn30Days, $todayInKochi));
        $this->assertSame(ExpiryStatus::Expiring, ExpiryStatus::for(CarbonImmutable::parse('2026-11-23', 'UTC'), $todayInKochi));
    }
}
