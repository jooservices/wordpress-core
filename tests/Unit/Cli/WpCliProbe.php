<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Cli;

/**
 * Records the calls a stand-in for WP-CLI receives.
 */
final class WpCliProbe
{
    /** @var list<array{0: string, 1: callable}> */
    public static array $commands = [];

    /** @var list<array{0: string, 1: string}> */
    public static array $output = [];

    public static function reset(): void
    {
        self::$commands = [];
        self::$output = [];
    }

    public static function addCommand(string $name, callable $callable): void
    {
        self::$commands[] = [$name, $callable];
    }

    public static function output(string $level, string $message): void
    {
        self::$output[] = [$level, $message];
    }
}
