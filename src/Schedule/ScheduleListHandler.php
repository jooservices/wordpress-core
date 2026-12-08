<?php

declare(strict_types=1);

namespace JOOservices\Core\Schedule;

use JOOservices\Core\Capability\Contract\CapabilityHandler;
use JOOservices\Core\Clock\Clock;
use JOOservices\Core\Error\ProblemException;

/**
 * schedule.list@v1: answer one page of the scheduled events.
 *
 * The events are sorted by their key before the page is cut, because the walk reads
 * what comes after the last key it gave out, and that only means the same thing twice
 * if the order is the same both times.
 */
final readonly class ScheduleListHandler implements CapabilityHandler
{
    public function __construct(private ScheduledEvents $events, private Clock $clock)
    {
    }

    public function handle(mixed $input): mixed
    {
        $after = is_array($input) ? ($input['after'] ?? null) : null;
        $limit = is_array($input) ? ($input['limit'] ?? null) : null;

        // Paging adds both members before the handler runs, so anything else means the
        // capability was dispatched around the pipeline: a fault, not a refusal.
        if (($after !== null && !is_string($after)) || !is_int($limit)) {
            throw new ProblemException('joos.internal');
        }

        $keyed = [];

        foreach ($this->events->all() as $event) {
            $keyed[$event->key()] = $event;
        }

        ksort($keyed, SORT_STRING);

        $now = $this->clock->now();
        $items = [];
        $last = null;
        $more = false;

        foreach ($keyed as $key => $event) {
            $key = (string) $key;

            if ($after !== null && strcmp($key, $after) <= 0) {
                continue;
            }

            if (count($items) === $limit) {
                $more = true;
                break;
            }

            $items[] = ScheduledEventView::of($event, $now);
            $last = $key;
        }

        return ['items' => $items, 'next' => $more ? $last : null];
    }
}
