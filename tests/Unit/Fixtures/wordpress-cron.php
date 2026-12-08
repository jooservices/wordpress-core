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
    }
}

namespace {
    use JOOservices\Core\Tests\Unit\Fixtures\CronProbe;

    function add_action(string $hook_name, callable $callback): bool
    {
        CronProbe::$actions[] = [$hook_name, $callback];

        return true;
    }

    function wp_next_scheduled(string $hook): int|false
    {
        return CronProbe::$next;
    }

    function wp_schedule_event(int $timestamp, string $recurrence, string $hook): bool
    {
        CronProbe::$scheduled[] = [$timestamp, $recurrence, $hook];

        return true;
    }
}
