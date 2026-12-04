<?php

declare(strict_types=1);

namespace JOOservices\Core\Cli;

use JOOservices\Core\Persistence\Migration\PendingMigrationReport;

/**
 * What one run of the doctor command read, and the lines that say so.
 *
 * The report and the lines come from the same read, so what the command prints and
 * what it returns cannot disagree.
 */
final class SchemaReport
{
    private PendingMigrationReport $report;

    public function __construct(PendingMigrationReport $report)
    {
        $this->report = $report;
    }

    public function report(): PendingMigrationReport
    {
        return $this->report;
    }

    /**
     * @return list<CommandLine>
     */
    public function lines(): array
    {
        $owners = $this->report->owners();

        if ($owners === []) {
            return [new CommandLine(CommandLine::WARNING, 'No schema owners are registered.')];
        }

        $lines = [];

        foreach ($owners as $owner) {
            if ($owner->ids() === []) {
                $lines[] = new CommandLine(CommandLine::SUCCESS, $owner->owner() . ': up to date.');

                continue;
            }

            $lines[] = new CommandLine(
                CommandLine::WARNING,
                $owner->owner() . ': pending ' . implode(', ', $owner->ids()) . '.',
            );
        }

        return $lines;
    }
}
