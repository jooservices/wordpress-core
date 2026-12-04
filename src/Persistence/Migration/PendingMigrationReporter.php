<?php

declare(strict_types=1);

namespace JOOservices\Core\Persistence\Migration;

/**
 * Asks pending() for every registered owner.
 *
 * This is the read the admin notice and the doctor command share. It never
 * applies a migration.
 */
final class PendingMigrationReporter
{
    private MigrationRunner $runner;

    private MigrationRegistry $registry;

    public function __construct(MigrationRunner $runner, MigrationRegistry $registry)
    {
        $this->runner = $runner;
        $this->registry = $registry;
    }

    public function report(): PendingMigrationReport
    {
        $owners = [];

        foreach ($this->registry->owners() as $owner) {
            $owners[] = new OwnerMigrations(
                $owner,
                $this->runner->pending($owner, $this->registry->migrations($owner)),
            );
        }

        return new PendingMigrationReport($owners);
    }
}
