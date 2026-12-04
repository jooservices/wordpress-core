<?php

declare(strict_types=1);

namespace JOOservices\Core\Cli;

use JOOservices\Core\Persistence\Migration\PendingMigrationReporter;

/**
 * Reports the schema state and changes nothing.
 */
final class DoctorCommand
{
    private PendingMigrationReporter $reporter;

    public function __construct(PendingMigrationReporter $reporter)
    {
        $this->reporter = $reporter;
    }

    public function execute(): SchemaReport
    {
        return new SchemaReport($this->reporter->report());
    }
}
