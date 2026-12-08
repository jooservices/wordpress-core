<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Schedule;

use JOOservices\Core\Schedule\Recurrence;
use JOOservices\Core\Schedule\ScheduledEvent;
use JOOservices\Core\Schedule\ScheduledEvents;

/**
 * Events a test chose. They are answered in the order given, which is deliberately not
 * the order a list must produce, so the handler's own ordering is what a test sees.
 */
final class FixedEvents implements ScheduledEvents
{
    /**
     * @param list<ScheduledEvent> $events
     */
    public function __construct(public array $events)
    {
    }

    public function all(): array
    {
        return $this->events;
    }

    public function find(string $hook, array $args): ?ScheduledEvent
    {
        foreach ($this->events as $event) {
            if ($event->hook === $hook && $event->args === $args) {
                return $event;
            }
        }

        return null;
    }

    public function schedule(string $hook, array $args, int $nextRun, ?string $recurrence): ?ScheduledEvent
    {
        if ($this->find($hook, $args) !== null) {
            return null;
        }

        $event = new ScheduledEvent(
            $hook,
            $args,
            md5(serialize($args)),
            $nextRun,
            $recurrence === null ? null : new Recurrence($recurrence, 3600),
        );
        $this->events[] = $event;

        return $event;
    }

    public function unschedule(string $hook, array $args): bool
    {
        $kept = [];
        $removed = false;

        foreach ($this->events as $event) {
            if ($event->hook === $hook && $event->args === $args) {
                $removed = true;
                continue;
            }

            $kept[] = $event;
        }

        $this->events = $kept;

        return $removed;
    }

    public function reschedule(string $hook, array $args, int $nextRun, ?string $recurrence): ?ScheduledEvent
    {
        if ($this->find($hook, $args) === null) {
            return null;
        }

        $this->unschedule($hook, $args);

        return $this->schedule($hook, $args, $nextRun, $recurrence);
    }
}
