<?php

declare(strict_types=1);

namespace JOOservices\Core\Schedule;

use JOOservices\Core\Capability\Contract\CapabilityHandler;
use JOOservices\Core\Clock\Clock;
use JOOservices\Core\Error\ProblemException;

/**
 * schedule.create@v1: schedule one event.
 *
 * An event with the same hook and arguments is refused rather than stored again.
 * WordPress would keep both, at two times, and a later call would not be able to
 * say which of them it meant.
 */
final readonly class ScheduleCreateHandler implements CapabilityHandler
{
    public function __construct(private ScheduledEvents $events, private Clock $clock)
    {
    }

    public function handle(mixed $input): mixed
    {
        $members = ScheduleInput::members($input);
        $event = $this->events->schedule(
            ScheduleInput::hook($members),
            ScheduleInput::args($members),
            ScheduleInput::nextRun($members),
            ScheduleInput::recurrence($members),
        );

        if ($event === null) {
            throw new ProblemException('joos.conflict');
        }

        return ScheduledEventView::of($event, $this->clock->now());
    }
}
