<?php

declare(strict_types=1);

namespace JOOservices\Core\Schedule;

/**
 * What WordPress has scheduled.
 *
 * It is a port so Core can list and read events without knowing where they are kept,
 * and so the handlers can be tested without a scheduler. It only reads: running an
 * event belongs to the job runner, not here.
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
}
