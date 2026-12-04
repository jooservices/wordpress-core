<?php

declare(strict_types=1);

namespace JOOservices\Core\Cli;

use JOOservices\Core\Persistence\Migration\MigrationRegistry;
use JOOservices\Core\Persistence\Migration\MigrationRunner;
use JOOservices\Core\Persistence\Migration\OwnerMigrations;

/**
 * Applies the pending migrations of every registered owner.
 *
 * Nothing calls this during a request. The migrate command does.
 */
final class MigrateCommand
{
    private MigrationRunner $runner;

    private MigrationRegistry $registry;

    public function __construct(MigrationRunner $runner, MigrationRegistry $registry)
    {
        $this->runner = $runner;
        $this->registry = $registry;
    }

    public function execute(): MigrationResult
    {
        $applied = [];

        foreach ($this->registry->owners() as $owner) {
            $ran = $this->runner->run($owner, $this->registry->migrations($owner));

            if ($ran === []) {
                continue;
            }

            $applied[] = new OwnerMigrations($owner, $ran);
        }

        return new MigrationResult($applied);
    }
}
