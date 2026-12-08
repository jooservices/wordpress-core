<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Schedule;

use JOOservices\Core\Clock\Clock;

/**
 * A clock that says the moment a test chose, so overdue is decided without waiting.
 */
final class FixedClock implements Clock
{
    public function __construct(public int $now)
    {
    }

    public function now(): int
    {
        return $this->now;
    }
}
