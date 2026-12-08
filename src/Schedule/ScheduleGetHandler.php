<?php

declare(strict_types=1);

namespace JOOservices\Core\Schedule;

use JOOservices\Core\Capability\Contract\CapabilityHandler;
use JOOservices\Core\Clock\Clock;
use JOOservices\Core\Error\ProblemException;

/**
 * schedule.get@v1: answer the next event on one hook with one set of arguments.
 *
 * Both are asked for because WordPress identifies an event by the pair; it is also the
 * question a caller has before scheduling, whether this call would collide.
 */
final readonly class ScheduleGetHandler implements CapabilityHandler
{
    public function __construct(private ScheduledEvents $events, private Clock $clock)
    {
    }

    public function handle(mixed $input): mixed
    {
        $hook = is_array($input) ? ($input['hook'] ?? null) : null;
        $args = is_array($input) ? ($input['args'] ?? []) : null;

        // The schema guarantees both, so anything else means validation was skipped.
        if (!is_string($hook) || !is_array($args) || !array_is_list($args)) {
            throw new ProblemException('joos.internal');
        }

        $event = $this->events->find($hook, $args);

        if ($event === null) {
            throw new ProblemException('joos.schedule.event_not_found');
        }

        return ScheduledEventView::of($event, $this->clock->now());
    }
}
