<?php

declare(strict_types=1);

namespace JOOservices\Core\Schedule;

use JOOservices\Core\Error\ProblemException;

/**
 * Reads the members of a validated schedule input.
 *
 * The schema has already vouched for the shape, so a member of the wrong type here
 * means the capability was dispatched without validation. That is a fault and not a
 * refusal. The arguments go through EventArguments, which is the one place that
 * decides the list WordPress will hash.
 */
final class ScheduleInput
{
    /**
     * @return array<mixed>
     */
    public static function members(mixed $input): array
    {
        if (!is_array($input)) {
            throw new ProblemException('joos.internal');
        }

        return $input;
    }

    /**
     * @param array<mixed> $input
     */
    public static function hook(array $input): string
    {
        $hook = $input['hook'] ?? null;

        if (!is_string($hook)) {
            throw new ProblemException('joos.internal');
        }

        return $hook;
    }

    /**
     * The argument list, or an empty one when the caller left it out.
     *
     * Omitted and empty are the same event to WordPress, so a caller that schedules
     * without arguments must be able to find that event the same way.
     *
     * @param array<mixed> $input
     * @return list<mixed>
     */
    public static function args(array $input): array
    {
        if (!array_key_exists('args', $input)) {
            return EventArguments::forWordPress([]);
        }

        return EventArguments::forWordPress($input['args']);
    }

    /**
     * @param array<mixed> $input
     */
    public static function nextRun(array $input): int
    {
        $nextRun = $input['nextRun'] ?? null;

        if (!is_int($nextRun)) {
            throw new ProblemException('joos.internal');
        }

        return $nextRun;
    }

    /**
     * The schedule name, or null when the event runs once.
     *
     * The member has to be present: leaving it out is not a way to keep the old
     * recurrence, because a reschedule replaces the timing and a missing member means
     * validation never ran.
     *
     * @param array<mixed> $input
     */
    public static function recurrence(array $input): ?string
    {
        if (!array_key_exists('recurrence', $input)) {
            throw new ProblemException('joos.internal');
        }

        $recurrence = $input['recurrence'];

        if ($recurrence === null) {
            return null;
        }

        if (!is_string($recurrence)) {
            throw new ProblemException('joos.internal');
        }

        return $recurrence;
    }
}
