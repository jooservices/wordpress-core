<?php

declare(strict_types=1);

namespace JOOservices\Core\Clock;

/**
 * The current time, as a port.
 *
 * Anything that decides by comparing a stored time with now, such as whether a
 * scheduled event is overdue, asks this instead of calling time(), so a test can
 * fix the moment instead of sleeping until it has passed.
 */
interface Clock
{
    /**
     * Seconds since the unix epoch, UTC.
     */
    public function now(): int;
}
