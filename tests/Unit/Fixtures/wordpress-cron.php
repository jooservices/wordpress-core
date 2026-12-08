<?php

declare(strict_types=1);

/**
 * Stand-ins for the WordPress hook and scheduler functions the retention schedule and
 * the cron adapter call, recording what they were asked. Real scheduling is proved in
 * the Integration suite.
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

        /** @var list<string> The cron functions a write called, in order. */
        public static array $calls = [];

        /** How many times the cron array itself was read. A write must not. */
        public static int $cronReads = 0;

        /**
         * @var list<array{timestamp: int, recurrence: string, hook: string, args: array<mixed>, wpError: bool}>
         */
        public static array $recurring = [];

        /** @var list<array{timestamp: int, hook: string, args: array<mixed>, wpError: bool}> */
        public static array $singles = [];

        /** @var list<array{hook: string, args: array<mixed>, wpError: bool}> */
        public static array $cleared = [];

        public static bool $scheduleReturns = true;

        public static bool $singleReturns = true;

        public static int|false $clearedResult = 0;

        /** @var list<string> Direct reads or writes of the cron option, which are forbidden. */
        public static array $directWrites = [];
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
        CronProbe::$calls[] = 'next';
        CronProbe::$nextArguments[] = $args;

        return CronProbe::$next;
    }

    /** @return array<mixed>|false */
    function _get_cron_array(): array|false
    {
        CronProbe::$cronReads++;

        return CronProbe::$cron;
    }

    /** @return array<string, array<string, mixed>> */
    function wp_get_schedules(): array
    {
        return CronProbe::$schedules;
    }

    /** @param array<mixed> $args */
    function wp_schedule_event(
        int $timestamp,
        string $recurrence,
        string $hook,
        array $args = [],
        bool $wp_error = false,
    ): bool {
        CronProbe::$calls[] = 'recurring';
        CronProbe::$scheduled[] = [$timestamp, $recurrence, $hook];
        CronProbe::$recurring[] = [
            'timestamp' => $timestamp,
            'recurrence' => $recurrence,
            'hook' => $hook,
            'args' => $args,
            'wpError' => $wp_error,
        ];

        return CronProbe::$scheduleReturns;
    }

    /** @param array<mixed> $args */
    function wp_schedule_single_event(int $timestamp, string $hook, array $args = [], bool $wp_error = false): bool
    {
        CronProbe::$calls[] = 'single';
        CronProbe::$singles[] = [
            'timestamp' => $timestamp,
            'hook' => $hook,
            'args' => $args,
            'wpError' => $wp_error,
        ];

        return CronProbe::$singleReturns;
    }

    /** @param array<mixed> $args */
    function wp_clear_scheduled_hook(string $hook, array $args = [], bool $wp_error = false): int|false
    {
        CronProbe::$calls[] = 'clear';
        CronProbe::$cleared[] = ['hook' => $hook, 'args' => $args, 'wpError' => $wp_error];

        return CronProbe::$clearedResult;
    }

    function get_option(string $option, mixed $default = false): mixed
    {
        CronProbe::$directWrites[] = 'get_option:' . $option;

        return $default;
    }

    function update_option(string $option, mixed $value): bool
    {
        CronProbe::$directWrites[] = 'update_option:' . $option;

        return $value !== null || $option !== '';
    }

    function _set_cron_array(mixed $cron): bool
    {
        CronProbe::$directWrites[] = '_set_cron_array';

        return $cron !== null;
    }
}
