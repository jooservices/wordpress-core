<?php

declare(strict_types=1);

namespace JOOservices\Core\Schedule;

/**
 * One event WordPress has scheduled, as the port reports it.
 *
 * WordPress identifies an event by its hook and the hash of its arguments, so that
 * hash is part of the value: it is what keeps two events on one hook, at one time,
 * with different arguments, apart when a list is walked.
 */
final readonly class ScheduledEvent
{
    /**
     * @param list<mixed> $args
     */
    public function __construct(
        public string $hook,
        public array $args,
        public string $signature,
        public int $nextRun,
        public ?Recurrence $recurrence,
    ) {
    }

    /**
     * The position of this event in the list. The next run comes first, zero padded so
     * that comparing keys as strings orders them as numbers, then the hook and the
     * signature, which together name an event, so no two events share a key and a walk
     * that resumes after one cannot skip another.
     */
    public function key(): string
    {
        return sprintf('%020d:%s:%s', $this->nextRun, $this->hook, $this->signature);
    }
}
