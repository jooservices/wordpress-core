<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Cli;

use JOOservices\Core\Adapter\WordPress\Persistence\WpdbDatabase;
use JOOservices\Core\Cli\DoctorCommand;
use JOOservices\Core\Cli\MigrateCommand;
use JOOservices\Core\Persistence\Migration\CoreMigrations;
use JOOservices\Core\Persistence\Migration\MigrationRegistry;
use JOOservices\Core\Persistence\Migration\MigrationRunner;
use JOOservices\Core\Persistence\Migration\PendingMigrationReporter;
use JOOservices\Core\Persistence\Migration\SchemaVersionStore;
use wpdb;

/**
 * Builds the schema commands against the database WordPress already holds.
 */
final class SiteSchema
{
    public static function reporter(): PendingMigrationReporter
    {
        return new PendingMigrationReporter(self::runner(), self::registry());
    }

    public static function doctor(): DoctorCommand
    {
        return new DoctorCommand(self::reporter());
    }

    public static function migrate(): MigrateCommand
    {
        return new MigrateCommand(self::runner(), self::registry());
    }

    private static function registry(): MigrationRegistry
    {
        $registry = new MigrationRegistry();
        CoreMigrations::register($registry);

        return $registry;
    }

    private static function runner(): MigrationRunner
    {
        $database = self::database();

        return new MigrationRunner($database, new SchemaVersionStore($database));
    }

    private static function database(): WpdbDatabase
    {
        /** @var wpdb $wpdb */
        global $wpdb;

        return new WpdbDatabase($wpdb);
    }
}
