<?php

declare(strict_types=1);

namespace JOOservices\Core\Schedule;

use JOOservices\Core\Capability\Contract\CapabilityHandler;
use JOOservices\Core\Error\ProblemException;

/**
 * schedule.delete@v1: unschedule the event named by a hook and its arguments.
 *
 * The arguments are part of the name. Another event on the same hook, with different
 * arguments, is a different event and is left scheduled.
 */
final readonly class ScheduleDeleteHandler implements CapabilityHandler
{
    public function __construct(private ScheduledEvents $events)
    {
    }

    public function handle(mixed $input): mixed
    {
        $members = ScheduleInput::members($input);
        $hook = ScheduleInput::hook($members);
        $args = ScheduleInput::args($members);

        if (!$this->events->unschedule($hook, $args)) {
            throw new ProblemException('joos.schedule.event_not_found');
        }

        return ['hook' => $hook, 'args' => $args, 'deleted' => true];
    }
}
