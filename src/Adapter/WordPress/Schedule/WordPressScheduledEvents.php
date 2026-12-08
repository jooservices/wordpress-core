<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Schedule;

use JOOservices\Core\Schedule\Recurrence;
use JOOservices\Core\Schedule\ScheduledEvent;
use JOOservices\Core\Schedule\ScheduledEvents;

/**
 * Reads the events WordPress has scheduled from its cron array.
 *
 * The array is WordPress's own record: time, then hook, then the hash of the arguments.
 * Reading it needs no SQL of Core's, and the schedule names are resolved against
 * wp_get_schedules so an interval comes from what WordPress would run, not a guess.
 */
final readonly class WordPressScheduledEvents implements ScheduledEvents
{
    public function all(): array
    {
        $cron = \_get_cron_array();
        $schedules = \wp_get_schedules();
        $events = [];

        // The array is false when nothing is scheduled, and carries a version marker
        // among the timestamps, which is not an event.
        foreach (is_array($cron) ? $cron : [] as $timestamp => $hooks) {
            if (!is_int($timestamp) || !is_array($hooks)) {
                continue;
            }

            foreach ($hooks as $hook => $entries) {
                foreach (is_array($entries) ? $entries : [] as $signature => $entry) {
                    $events[] = self::event((string) $hook, (string) $signature, $timestamp, $entry, $schedules);
                }
            }
        }

        return $events;
    }

    public function find(string $hook, array $args): ?ScheduledEvent
    {
        $timestamp = \wp_next_scheduled($hook, $args);

        if ($timestamp === false) {
            return null;
        }

        foreach ($this->all() as $event) {
            if ($event->hook === $hook && $event->nextRun === $timestamp && $event->args === $args) {
                return $event;
            }
        }

        return null;
    }

    /**
     * @param array<mixed> $schedules
     */
    private static function event(
        string $hook,
        string $signature,
        int $timestamp,
        mixed $entry,
        array $schedules,
    ): ScheduledEvent {
        $entry = is_array($entry) ? $entry : [];
        $args = $entry['args'] ?? [];
        $name = $entry['schedule'] ?? null;
        $recurrence = null;

        // A single event has no schedule name. A recurring one carries its interval, and
        // the registered schedule is the fallback for an entry that lost it.
        if (is_string($name)) {
            $registered = $schedules[$name] ?? null;
            $interval = $entry['interval'] ?? (is_array($registered) ? ($registered['interval'] ?? null) : null);
            $recurrence = is_int($interval) ? new Recurrence($name, $interval) : null;
        }

        return new ScheduledEvent(
            $hook,
            is_array($args) ? array_values($args) : [],
            $signature,
            $timestamp,
            $recurrence,
        );
    }
}
