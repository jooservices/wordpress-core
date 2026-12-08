<?php

declare(strict_types=1);

namespace JOOservices\Core\Schedule;

use JOOservices\Core\Capability\Contract\CapabilityHandler;
use JOOservices\Core\Clock\Clock;
use JOOservices\Core\Error\ProblemException;

/**
 * schedule.update@v1: give an existing event a new time and recurrence.
 *
 * The hook and the arguments name the event and are not changed. Changing them
 * would be a different event, and the one the caller named would keep running.
 */
final readonly class ScheduleUpdateHandler implements CapabilityHandler
{
    public function __construct(private ScheduledEvents $events, private Clock $clock)
    {
    }

    public function handle(mixed $input): mixed
    {
        $members = ScheduleInput::members($input);
        $event = $this->events->reschedule(
            ScheduleInput::hook($members),
            ScheduleInput::args($members),
            ScheduleInput::nextRun($members),
            ScheduleInput::recurrence($members),
        );

        if ($event === null) {
            throw new ProblemException('joos.schedule.event_not_found');
        }

        return ScheduledEventView::of($event, $this->clock->now());
    }
}
