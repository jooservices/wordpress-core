<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Cli;

use JOOservices\Core\Cli\CommandLine;
use JOOservices\Core\Cli\MigrationResult;
use JOOservices\Core\Persistence\Migration\PendingMigrationReport;

/**
 * Registers wp joos core migrate and wp joos core doctor when WP-CLI is present.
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
    }

    public static function migrate(): MigrationResult
    {
        $result = SiteSchema::migrate()->execute();
        self::emit($result->lines());

        return $result;
    }

    public static function doctor(): PendingMigrationReport
    {
        $report = SiteSchema::reporter()->report();
        self::emit(SiteSchema::doctor()->lines());

        return $report;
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
