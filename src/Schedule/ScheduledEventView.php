<?php

declare(strict_types=1);

namespace JOOservices\Core\Schedule;

/**
 * The answer shape of one event, shared so the list, the read, the schedule and the
 * reschedule cannot drift apart.
 *
 * Overdue is measured against the injected time: the number of seconds past due is in
 * the answer, because an operator looking for a stuck cron needs how late, not only
 * whether.
 */
final class ScheduledEventView
{
    /**
     * @return array{
     *     hook: string,
     *     args: list<mixed>,
     *     nextRun: int,
     *     recurrence: array{schedule: string, interval: int}|null,
     *     overdue: bool,
     *     overdueBy: int
     * }
     */
    public static function of(ScheduledEvent $event, int $now): array
    {
        $late = max(0, $now - $event->nextRun);

        return [
            'hook' => $event->hook,
            'args' => $event->args,
            'nextRun' => $event->nextRun,
            'recurrence' => $event->recurrence === null
                ? null
                : ['schedule' => $event->recurrence->schedule, 'interval' => $event->recurrence->interval],
            'overdue' => $late > 0,
            'overdueBy' => $late,
        ];
    }
}
