<?php

declare(strict_types=1);

// Stand-ins for the two WordPress hook functions the module adapter calls, so the
// adapter is covered without WordPress. tests/Integration drives the real ones.

use JOOservices\Core\Tests\Unit\Module\HookRecorder;

if (!function_exists('do_action')) {
    function do_action(string $hook, mixed ...$arguments): void
    {
        HookRecorder::fire($hook, $arguments);
    }
}

if (!function_exists('did_action')) {
    function did_action(string $hook): int
    {
        return HookRecorder::$fired[$hook] ?? 0;
    }
}
