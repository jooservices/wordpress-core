<?php

declare(strict_types=1);

/**
 * Stand-ins for the WordPress hook and scheduler functions the retention schedule calls,
 * recording what they were asked. Real scheduling is proved in the Integration suite.
 */

namespace JOOservices\Core\Tests\Unit\Fixtures {
    final class CronProbe
    {
        /** @var list<array{0: string, 1: callable}> */
        public static array $actions = [];

        /** @var list<array{0: int, 1: string, 2: string}> */
        public static array $scheduled = [];

        public static int|false $next = false;

        /** @var list<array<mixed>> The arguments each wp_next_scheduled call was given. */
        public static array $nextArguments = [];

        /** @var array<mixed>|false What _get_cron_array answers. */
        public static array|false $cron = false;

        /** @var array<string, array<string, mixed>> */
        public static array $schedules = [];
    }
}

namespace {
    use JOOservices\Core\Tests\Unit\Fixtures\CronProbe;

    function add_action(string $hook_name, callable $callback): bool
    {
        CronProbe::$actions[] = [$hook_name, $callback];

        return true;
    }

    /** @param array<mixed> $args */
    function wp_next_scheduled(string $hook, array $args = []): int|false
    {
        CronProbe::$nextArguments[] = $args;

        return CronProbe::$next;
    }

    /** @return array<mixed>|false */
    function _get_cron_array(): array|false
    {
        return CronProbe::$cron;
    }

    /** @return array<string, array<string, mixed>> */
    function wp_get_schedules(): array
    {
        return CronProbe::$schedules;
    }

    function wp_schedule_event(int $timestamp, string $recurrence, string $hook): bool
    {
        CronProbe::$scheduled[] = [$timestamp, $recurrence, $hook];

        return true;
    }
}
