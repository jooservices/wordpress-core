<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Cli;

use JOOservices\Core\Adapter\WordPress\Persistence\WordPressCachePort;
use JOOservices\Core\Adapter\WordPress\Persistence\WpdbDatabase;
use JOOservices\Core\Adapter\WordPress\RuntimeVersions;
use JOOservices\Core\Cli\DoctorCommand;
use JOOservices\Core\Cli\MigrateCommand;
use JOOservices\Core\Persistence\Migration\CoreMigrations;
use JOOservices\Core\Persistence\Migration\MigrationRegistry;
use JOOservices\Core\Persistence\Migration\MigrationRunner;
use JOOservices\Core\Persistence\Migration\PendingMigrationReporter;
use JOOservices\Core\Persistence\Migration\SchemaVersionStore;
use JOOservices\Core\Persistence\Repository\ModuleStateRepository;
use JOOservices\Core\Kernel\Compat\VersionGuard;
use JOOservices\Core\Module\CoreVersion;
use JOOservices\Core\Status\KernelContainerState;
use JOOservices\Core\Status\StatusReader;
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
        return new DoctorCommand(self::status());
    }

    /**
     * The reader both the doctor command and status.get@v1 answer from.
     */
    public static function status(): StatusReader
    {
        $versions = new RuntimeVersions();
        $database = self::database();

        return new StatusReader(
            CoreVersion::fromPluginHeader(dirname(__DIR__, 4) . '/jooservices-core.php'),
            new VersionGuard($versions->phpVersionId(), $versions->phpVersion(), $versions->wordpressVersion()),
            self::reporter(),
            new ModuleStateRepository($database, new WordPressCachePort()),
            new KernelContainerState(),
        );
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
