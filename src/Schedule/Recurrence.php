<?php

declare(strict_types=1);

namespace JOOservices\Core\Schedule;

/**
 * How a repeating event repeats: the schedule's name and its interval in seconds.
 *
 * Both are kept because the name is what WordPress identifies the schedule by, while
 * the interval is what an operator needs to judge whether the event is keeping up.
 */
final readonly class Recurrence
{
    public function __construct(public string $schedule, public int $interval)
    {
    }
}
