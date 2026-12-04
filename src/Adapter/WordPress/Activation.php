<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress;

use JOOservices\Core\Adapter\WordPress\Persistence\WpdbDatabase;
use JOOservices\Core\Persistence\Migration\CoreMigrations;
use JOOservices\Core\Persistence\Migration\MigrationRunner;
use JOOservices\Core\Persistence\Migration\SchemaVersionStore;
use wpdb;

/**
 * What happens when the site activates Core, and what a later request may ask:
 * activation applies the pending Core migrations; everything else only reports.
 */
final class Activation
{
    /**
     * Apply the pending Core migrations of the site that is current now.
     * Running it again finds nothing pending and changes nothing.
     *
     * @return list<string> the migration ids this call applied
     */
    public static function activate(): array
    {
        return self::runner()->run(CoreMigrations::OWNER, CoreMigrations::all());
    }

    /**
     * Report the Core migrations that have not been applied, without applying any.
     *
     * @return list<string>
     */
    public static function pendingMigrations(): array
    {
        return self::runner()->pending(CoreMigrations::OWNER, CoreMigrations::all());
    }

    private static function runner(): MigrationRunner
    {
        /** @var wpdb $wpdb */
        global $wpdb;

        $database = new WpdbDatabase($wpdb);

        return new MigrationRunner($database, new SchemaVersionStore($database));
    }
}
