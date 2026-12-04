<?php

declare(strict_types=1);

namespace JOOservices\Core\Cli;

use JOOservices\Core\Persistence\Migration\OwnerMigrations;

/**
 * What one run of the migrate command applied, and the lines that say so.
 */
final class MigrationResult
{
    /** @var list<OwnerMigrations> */
    private array $applied;

    /**
     * @param list<OwnerMigrations> $applied owners that had something applied, in registry order
     */
    public function __construct(array $applied)
    {
        $this->applied = $applied;
    }

    /**
     * @return list<OwnerMigrations>
     */
    public function applied(): array
    {
        return $this->applied;
    }

    /**
     * @return list<CommandLine>
     */
    public function lines(): array
    {
        if ($this->applied === []) {
            return [new CommandLine(CommandLine::SUCCESS, 'No migrations were pending.')];
        }

        $lines = [];

        foreach ($this->applied as $owner) {
            $lines[] = new CommandLine(
                CommandLine::SUCCESS,
                'Applied ' . $owner->owner() . ': ' . implode(', ', $owner->ids()) . '.',
            );
        }

        return $lines;
    }
}
