<?php

declare(strict_types=1);

namespace JOOservices\Core\Persistence\Migration;

use JOOservices\Core\Persistence\Database;

/**
 * The migration log: one row per owner and migration, kept in joos_schema_versions.
 */
final class SchemaVersionStore
{
    private Database $database;

    public function __construct(Database $database)
    {
        $this->database = $database;
    }

    /**
     * The migration ids an owner has applied, oldest first. Before the first
     * migration has run the table does not exist, and nothing has been applied.
     *
     * @return list<string>
     */
    public function applied(string $owner): array
    {
        $table = $this->database->table(CoreTables::SCHEMA_VERSIONS);

        if (!$this->database->tableExists($table)) {
            return [];
        }

        return $this->database->column(
            'SELECT migration FROM %i WHERE owner = %s ORDER BY id',
            [$table, $owner],
        );
    }

    /**
     * Record a migration once. The unique key makes a second record a no-op.
     *
     * @return bool true when this call wrote the row
     */
    public function record(string $owner, string $migration): bool
    {
        return $this->database->execute(
            'INSERT IGNORE INTO %i (owner, migration, applied_at) VALUES (%s, %s, UTC_TIMESTAMP())',
            [$this->database->table(CoreTables::SCHEMA_VERSIONS), $owner, $migration],
        ) === 1;
    }
}
