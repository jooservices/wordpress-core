<?php

declare(strict_types=1);

namespace JOOservices\Core\Schedule;

/**
 * The intervals the modules of this site declared, held for the one moment WordPress
 * asks for them.
 *
 * It is filled while the modules boot and read when the scheduler builds its list, so
 * it is a registry rather than a value: what a site offers depends on which modules
 * booted, and that is not known until they have.
 */
final class DeclaredIntervals
{
    /** @var array<string, ScheduleInterval> */
    private array $intervals = [];

    public function add(ScheduleInterval $interval): void
    {
        $this->intervals[$interval->name] = $interval;
    }

    /**
     * Every declared interval, by name.
     *
     * @return array<string, ScheduleInterval>
     */
    public function all(): array
    {
        return $this->intervals;
    }
}
