<?php

declare(strict_types=1);

namespace JOOservices\Core\Schedule;

use JOOservices\Core\Error\ProblemException;

/**
 * What WordPress has scheduled, and the changes a caller can make to it.
 *
 * It is a port so Core can list, read and change events without a WordPress symbol,
 * and so the handlers can be tested without a scheduler. Running an event belongs
 * to the job runner, and registering a schedule WordPress does not already have is
 * a different operation: neither happens here.
 */
interface ScheduledEvents
{
    /**
     * Every scheduled event, in no particular order: the order a caller sees is the
     * list handler's to decide, because paging depends on it.
     *
     * @return list<ScheduledEvent>
     */
    public function all(): array;

    /**
     * The next event on this hook with exactly these arguments, or null when none is
     * scheduled. The arguments are part of the question because WordPress treats the
     * same hook with different arguments as different events.
     *
     * @param list<mixed> $args
     */
    public function find(string $hook, array $args): ?ScheduledEvent;

    /**
     * Schedules an event, or answers null when one with this hook and these arguments
     * is already scheduled so the caller can refuse the duplicate.
     *
     * WordPress would store a second one at another time. The arguments must already
     * be the list EventArguments decided, because that list is the identity.
     *
     * @param list<mixed> $args
     * @throws ProblemException when the recurrence is not a schedule WordPress can run
     */
    public function schedule(string $hook, array $args, int $nextRun, ?string $recurrence): ?ScheduledEvent;

    /**
     * Removes every event with this hook and these arguments, and answers whether one
     * was scheduled. Another event on the hook, with different arguments, stays.
     *
     * @param list<mixed> $args
     */
    public function unschedule(string $hook, array $args): bool;

    /**
     * Replaces the time and recurrence of the event with this hook and these arguments,
     * or answers null when none is scheduled. The arguments are how it is found, so
     * they are not changed.
     *
     * @param list<mixed> $args
     * @throws ProblemException when the recurrence is not a schedule WordPress can run
     */
    public function reschedule(string $hook, array $args, int $nextRun, ?string $recurrence): ?ScheduledEvent;
}
