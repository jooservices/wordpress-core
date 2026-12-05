<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Module;

/**
 * Records and answers the hook calls the module adapter makes.
 */
final class HookRecorder
{
    /** @var array<string, int> */
    public static array $fired = [];

    /** @var array<string, list<callable>> */
    public static array $listeners = [];

    public static function reset(): void
    {
        self::$fired = [];
        self::$listeners = [];
    }

    /**
     * @param array<array-key, mixed> $arguments
     */
    public static function fire(string $hook, array $arguments): void
    {
        self::$fired[$hook] = (self::$fired[$hook] ?? 0) + 1;

        foreach (self::$listeners[$hook] ?? [] as $listener) {
            $listener(...$arguments);
        }
    }
}
