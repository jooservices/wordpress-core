<?php

declare(strict_types=1);

namespace JOOservices\Core\Persistence\Migration;

use JOOservices\Core\Persistence\Database;

/**
 * Adds the column that holds why a module failed to boot.
 *
 * It is a migration of its own rather than a line added to the one that created the
 * table: a site records which migrations it has applied, so a change to an applied one
 * reaches a fresh install and never reaches an installed site, which would then write a
 * message into a column it does not have. dbDelta adds what is missing and leaves the
 * rest, so re-applying the whole definition is the additive step.
 */
final class RecordModuleFailureMessage implements Migration
{
    public const ID = '2026120801_module_state_message';

    public function id(): string
    {
        return self::ID;
    }

    public function up(Database $database): void
    {
        $database->applySchema(
            'CREATE TABLE ' . $database->table(CoreTables::MODULE_STATE) . " (\n"
            . <<<'SQL'
            module varchar(64) NOT NULL,
            state varchar(20) NOT NULL,
            version varchar(32) NOT NULL,
            message text DEFAULT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (module)
            SQL
            . "\n) ENGINE=InnoDB " . $database->charsetCollate() . ';',
        );
    }
}
