<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Schedule;

use JOOservices\Core\Clock\Clock;

/**
 * The real clock. WordPress stores event times as unix timestamps, which do not depend
 * on the site's timezone, so the system time is what they are compared with.
 */
final readonly class SystemClock implements Clock
{
    public function now(): int
    {
        return time();
    }
}
