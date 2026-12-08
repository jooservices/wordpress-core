<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Schedule;

use JOOservices\Core\Schedule\DeclaredIntervals;

/**
 * Hands the intervals the modules declared to WordPress.
 *
 * WordPress takes every interval beyond hourly, twicedaily and daily through the
 * cron_schedules filter, which is why a module could not declare one from outside
 * before: the filter needs PHP on the box. Core adds the filter once and answers it
 * from what the modules of this site declared.
 *
 * A declaration never replaces a schedule that is already there. WordPress's own three
 * and whatever another plugin added are left exactly as they were, because a module
 * that could redefine hourly would change the cadence of every event on the site.
 *
 * The registry is optional. A host whose container does not hold it declares no
 * interval, so nothing is filtered at all: this class is the one place that decides it.
 */
final readonly class WordPressCronSchedules
{
    public function __construct(private ?DeclaredIntervals $intervals = null)
    {
    }

    /**
     * Adds the filter, and answers whether it was added. With no registry there is
     * nothing to answer with, so the filter is left off rather than added empty.
     */
    public function listen(): bool
    {
        if ($this->intervals === null) {
            return false;
        }

        \add_filter('cron_schedules', [$this, 'add']);

        return true;
    }

    /**
     * @param mixed $schedules what WordPress and the plugins before Core have declared
     * @return array<mixed> the same list with this site's declarations added
     */
    public function add(mixed $schedules): array
    {
        $answer = is_array($schedules) ? $schedules : [];

        foreach ($this->intervals?->all() ?? [] as $name => $interval) {
            if (array_key_exists($name, $answer)) {
                continue;
            }

            $answer[$name] = $interval->forWordPress();
        }

        return $answer;
    }
}
