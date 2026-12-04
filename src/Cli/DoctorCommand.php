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

    /**
     * @return list<CommandLine>
     */
    public function lines(): array
    {
        $owners = $this->reporter->report()->owners();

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
