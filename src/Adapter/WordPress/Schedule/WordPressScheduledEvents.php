<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Schedule;

use JOOservices\Core\Error\FieldError;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Schedule\EventArguments;
use JOOservices\Core\Schedule\Recurrence;
use JOOservices\Core\Schedule\ScheduledEvent;
use JOOservices\Core\Schedule\ScheduledEvents;

/**
 * Reads and changes the events WordPress has scheduled, through its cron functions.
 *
 * The cron array is WordPress's own record and is only read here, for the list and
 * the read. A change goes through wp_schedule_event, wp_schedule_single_event or
 * wp_clear_scheduled_hook, and an event is found with wp_next_scheduled. The option
 * is never read or written directly, and never with SQL. The arguments pass through
 * EventArguments first, which is the one place that decides the list WordPress hashes.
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
        // The same decision a write uses, so a read cannot miss the event by retyping its arguments.
        $args = EventArguments::forWordPress($args);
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

    public function schedule(string $hook, array $args, int $nextRun, ?string $recurrence): ?ScheduledEvent
    {
        $args = EventArguments::forWordPress($args);

        // WordPress stores a second event for the same hook and arguments at another
        // time. That second event is the duplicate this operation refuses, so the
        // check comes before the recurrence is judged: a bad name must not hide it.
        if (\wp_next_scheduled($hook, $args) !== false) {
            return null;
        }

        return $this->store($hook, $args, $nextRun, $this->repeatFor($recurrence));
    }

    public function unschedule(string $hook, array $args): bool
    {
        $args = EventArguments::forWordPress($args);
        $cleared = \wp_clear_scheduled_hook($hook, $args, false);

        // Zero means WordPress had no event for this hook and these arguments. Anything
        // that is not a count failed to unschedule, which must not be reported as gone.
        if ($cleared === 0) {
            return false;
        }

        if (!is_int($cleared)) {
            throw new ProblemException('joos.internal');
        }

        return true;
    }

    public function reschedule(string $hook, array $args, int $nextRun, ?string $recurrence): ?ScheduledEvent
    {
        $args = EventArguments::forWordPress($args);

        if (\wp_next_scheduled($hook, $args) === false) {
            return null;
        }

        // The new recurrence is resolved before the existing event is removed, so a name
        // WordPress cannot run leaves the scheduled event where it was. Clearing by hook
        // and arguments, rather than one timestamp, is what makes two times of this same
        // event into the one event the caller named.
        $repeat = $this->repeatFor($recurrence);
        $cleared = \wp_clear_scheduled_hook($hook, $args, false);

        if (!is_int($cleared) || $cleared < 1) {
            throw new ProblemException('joos.internal');
        }

        return $this->store($hook, $args, $nextRun, $repeat);
    }

    /**
     * The recurrence to store, or null for an event that runs once.
     *
     * The interval is the one WordPress will wait. A name it cannot run is refused
     * here, before anything is written, because registering a schedule is a different
     * operation.
     */
    private function repeatFor(?string $recurrence): ?Recurrence
    {
        if ($recurrence === null) {
            return null;
        }

        return new Recurrence($recurrence, $this->interval($recurrence));
    }

    /**
     * Stores the event and answers it as it was asked for.
     *
     * Scheduling and rescheduling both end here, so the WordPress call and the value
     * the caller is given cannot diverge. The arguments are already decided.
     *
     * @param list<mixed> $args
     */
    private function store(string $hook, array $args, int $nextRun, ?Recurrence $recurrence): ScheduledEvent
    {
        $stored = $recurrence === null
            ? \wp_schedule_single_event($nextRun, $hook, $args, false)
            : \wp_schedule_event($nextRun, $recurrence->schedule, $hook, $args, false);

        if ($stored !== true) {
            throw new ProblemException('joos.internal');
        }

        return new ScheduledEvent($hook, $args, EventArguments::signature($args), $nextRun, $recurrence);
    }

    /**
     * Seconds between runs of a schedule WordPress already has.
     *
     * A name that is missing, or a schedule with no integer interval, is not one
     * WordPress can run. Both are the caller's mistake, not a failure of the write.
     */
    private function interval(string $name): int
    {
        $registered = \wp_get_schedules()[$name] ?? null;
        $interval = is_array($registered) ? ($registered['interval'] ?? null) : null;

        if (!is_int($interval)) {
            throw ProblemException::validation([
                new FieldError('/recurrence', 'invalid', 'WordPress has no runnable schedule by that name.'),
            ]);
        }

        return $interval;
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
