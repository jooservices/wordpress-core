<?php

declare(strict_types=1);

namespace JOOservices\Core\Persistence\Migration;

use InvalidArgumentException;
use JOOservices\Core\Persistence\Database;

/**
 * Applies pending migrations of one owner through the Database, in id order,
 * and records each one in the schema version store.
 *
 * Nothing here runs by itself: pending() only reports, and run() is called by an
 * explicit act such as activation or a command, never implicitly during a request.
 */
final class MigrationRunner
{
    private Database $database;

    private SchemaVersionStore $versions;

    public function __construct(Database $database, SchemaVersionStore $versions)
    {
        $this->database = $database;
        $this->versions = $versions;
    }

    /**
     * The ids not yet applied, in the order run() would apply them.
     *
     * @param list<Migration> $migrations
     * @return list<string>
     */
    public function pending(string $owner, array $migrations): array
    {
        $applied = array_flip($this->versions->applied($owner));
        $pending = [];

        foreach ($this->ordered($migrations) as $migration) {
            if (!isset($applied[$migration->id()])) {
                $pending[] = $migration->id();
            }
        }

        return $pending;
    }

    /**
     * Apply every pending migration and return the ids it applied.
     *
     * @param list<Migration> $migrations
     * @return list<string>
     */
    public function run(string $owner, array $migrations): array
    {
        $pending = array_flip($this->pending($owner, $migrations));
        $ran = [];

        foreach ($this->ordered($migrations) as $migration) {
            if (!isset($pending[$migration->id()])) {
                continue;
            }

            $migration->up($this->database);
            $this->versions->record($owner, $migration->id());
            $ran[] = $migration->id();
        }

        return $ran;
    }

    /**
     * @param list<Migration> $migrations
     * @return list<Migration>
     */
    private function ordered(array $migrations): array
    {
        $byId = [];

        foreach ($migrations as $migration) {
            if (isset($byId[$migration->id()])) {
                throw new InvalidArgumentException('Migration id declared twice: ' . $migration->id());
            }

            $byId[$migration->id()] = $migration;
        }

        ksort($byId, SORT_STRING);

        return array_values($byId);
    }
}
