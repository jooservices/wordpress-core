<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Cli;

use JOOservices\Core\Adapter\WordPress\Retention\SiteRetention;
use JOOservices\Core\Cli\CommandLine;
use JOOservices\Core\Cli\ContainerWarmResult;
use JOOservices\Core\Cli\MigrationResult;
use JOOservices\Core\Persistence\Migration\PendingMigrationReport;

/**
 * Registers wp joos core migrate, doctor, retention:run and container:warm when WP-CLI is
 * present.
 *
 * WP-CLI is not a dependency of this package, so the call is made only when the
 * class can actually be called. A normal request never reaches it, and neither
 * command runs from the kernel.
 */
final class WpCliRegistrar
{
    public static function register(): void
    {
        self::call('add_command', 'joos core migrate', [self::class, 'migrate']);
        self::call('add_command', 'joos core doctor', [self::class, 'doctor']);
        self::call('add_command', 'joos core retention:run', [self::class, 'retention']);
        self::call('add_command', 'joos core container:warm', [self::class, 'warm']);
    }

    /**
     * Compiles the container for the modules active right now and prints its hash.
     */
    public static function warm(): ContainerWarmResult
    {
        $result = SiteContainer::warm()->execute();
        self::emit($result->lines());

        return $result;
    }

    public static function migrate(): MigrationResult
    {
        $result = SiteSchema::migrate()->execute();
        self::emit($result->lines());

        return $result;
    }

    public static function doctor(): PendingMigrationReport
    {
        $result = SiteSchema::doctor()->execute();
        self::emit($result->lines());

        return $result->report();
    }

    /**
     * Run retention once, now, and print how many rows each table lost. It is the same run
     * the schedule makes, so an operator can clear a backlog without waiting for cron.
     *
     * @return array<string, int> rows removed, by logical table name
     */
    public static function retention(): array
    {
        $removed = SiteRetention::service()->run();

        foreach ($removed as $table => $count) {
            self::call('success', sprintf('%s: removed %d.', $table, $count));
        }

        return $removed;
    }

    /**
     * @param list<CommandLine> $lines
     */
    private static function emit(array $lines): void
    {
        foreach ($lines as $line) {
            if ($line->level() === CommandLine::WARNING) {
                self::call('warning', $line->text());

                continue;
            }

            self::call('success', $line->text());
        }
    }

    private static function call(string $method, mixed ...$arguments): void
    {
        $callable = ['WP_CLI', $method];

        if (!is_callable($callable)) {
            return;
        }

        $callable(...$arguments);
    }
}
