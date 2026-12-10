<?php

declare(strict_types=1);

namespace JOOservices\Core\Cli;

use JOOservices\Core\Status\StatusReader;

/**
 * Reports the schema state and changes nothing.
 *
 * It reads the same StatusReader status.get@v1 answers from, so the command line and
 * the admin screen cannot disagree about whether a migration is outstanding.
 */
final class DoctorCommand
{
    private StatusReader $status;

    public function __construct(StatusReader $status)
    {
        $this->status = $status;
    }

    public function execute(): SchemaReport
    {
        return new SchemaReport($this->status->migrations());
    }
}
