<?php

declare(strict_types=1);

namespace JOOservices\Core\Schedule;

use InvalidArgumentException;

/**
 * One interval a module declares for WordPress's scheduler.
 *
 * It is the declaration Core holds, not a schedule WordPress has yet: the adapter
 * hands it to the cron_schedules filter at boot. The name is what schedule.create@v1
 * and schedule.list@v1 use, the interval is what WordPress waits between runs, and
 * the display is what the WordPress admin shows an operator.
 */
final readonly class ScheduleInterval
{
    /**
     * The shortest interval Core will declare.
     *
     * WordPress fires cron while serving a request and will not start another run
     * inside its 60 second cron lock (WP_CRON_LOCK_TIMEOUT), so a shorter interval
     * cannot be honoured. It would only wake the scheduler on every request without
     * ever running that often, which is why Core refuses it instead of accepting a
     * declaration WordPress cannot keep.
     */
    public const FLOOR_SECONDS = 60;

    /**
     * The characters a declared schedule name may contain. It is the shape of a
     * WordPress schedule key, and it cannot be empty.
     */
    public const NAME_PATTERN = '/\A[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*\z/';

    public function __construct(
        public string $name,
        public int $interval,
        public string $display,
    ) {
        if (preg_match(self::NAME_PATTERN, $name) !== 1) {
            throw new InvalidArgumentException(sprintf('Schedule name "%s" is not a schedule name.', $name));
        }

        if ($interval < self::FLOOR_SECONDS) {
            throw new InvalidArgumentException(sprintf(
                'Schedule "%s" asks for %d seconds; the floor is %d, because WordPress fires cron on a request'
                . ' and holds a lock for that long, so anything shorter cannot be honoured.',
                $name,
                $interval,
                self::FLOOR_SECONDS,
            ));
        }

        if (trim($display) === '') {
            throw new InvalidArgumentException(sprintf('Schedule "%s" has no display name.', $name));
        }
    }

    /**
     * The shape WordPress wants in cron_schedules: the seconds between runs and the
     * name the admin screens show.
     *
     * @return array{interval: int, display: string}
     */
    public function forWordPress(): array
    {
        return ['interval' => $this->interval, 'display' => $this->display];
    }
}
