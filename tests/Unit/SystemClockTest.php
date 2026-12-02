<?php

namespace Tests\Unit;

use App\Shared\Infrastructure\SystemClock;
use PHPUnit\Framework\TestCase;

final class SystemClockTest extends TestCase
{
    public function test_clock_uses_utc(): void
    {
        $this->assertSame('UTC', (new SystemClock)->now()->getTimezone()->getName());
    }
}
