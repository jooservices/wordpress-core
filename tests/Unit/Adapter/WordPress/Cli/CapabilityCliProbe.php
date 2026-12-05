<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Cli;

/**
 * Records the WP-CLI calls the capability registrar makes.
 *
 * The stand-in class is created at runtime in the tests that need it, and it
 * writes here, so this process never has to name WP-CLI itself.
 */
final class CapabilityCliProbe
{
    /** @var list<array{name: string, command: callable, synopsis: string}> */
    public static array $commands = [];

    /** @var list<string> */
    public static array $lines = [];

    /** @var list<int> */
    public static array $halts = [];

    public static function reset(): void
    {
        self::$commands = [];
        self::$lines = [];
        self::$halts = [];
    }

    public static function addCommand(string $name, callable $command, string $synopsis): void
    {
        self::$commands[] = [
            'name' => $name,
            'command' => $command,
            'synopsis' => $synopsis,
        ];
    }

    public static function line(string $message): void
    {
        self::$lines[] = $message;
    }

    public static function halt(int $code): void
    {
        self::$halts[] = $code;
    }
}
