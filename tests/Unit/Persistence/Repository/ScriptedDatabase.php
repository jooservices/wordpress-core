<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Persistence\Repository;

use JOOservices\Core\Persistence\Database;
use JOOservices\Core\Persistence\DatabaseException;

/**
 * A Database that records every statement a repository sends and answers from
 * what a test queued, so a test sees exactly the SQL and arguments that were sent.
 */
final class ScriptedDatabase implements Database
{
    public string $prefix = 'wp_';

    /** @var list<array{string, list<int|string>}> */
    public array $statements = [];

    /** @var list<array<string, string|null>> */
    public array $queuedRows = [];

    public int $affected = 1;

    /**
     * What the next execute() calls answer, one entry each, before falling back to
     * $affected. A throwable is thrown instead of returned, so a test can fail one
     * particular statement of a run that issues several.
     *
     * @var list<int|\Throwable>
     */
    public array $affectedSequence = [];

    /**
     * False when the test is a site whose tables are not there yet.
     */
    public bool $tablesFound = true;

    /**
     * How many execute() calls throw, so a test can fail one write and leave the next alone.
     */
    public int $executeFailures = 0;

    public function table(string $name): string
    {
        return $this->prefix . $name;
    }

    public function charsetCollate(): string
    {
        return '';
    }

    public function applySchema(string $createTable): void
    {
    }

    public function tableExists(string $table): bool
    {
        return $this->tablesFound;
    }

    public function column(string $sql, array $arguments = []): array
    {
        $this->statements[] = [$sql, $arguments];

        return [];
    }

    public function rows(string $sql, array $arguments = []): array
    {
        $this->statements[] = [$sql, $arguments];

        return $this->queuedRows;
    }

    public function row(string $sql, array $arguments = []): ?array
    {
        $this->statements[] = [$sql, $arguments];

        return $this->queuedRows[0] ?? null;
    }

    public function execute(string $sql, array $arguments = []): int
    {
        $this->statements[] = [$sql, $arguments];

        if ($this->executeFailures > 0) {
            $this->executeFailures--;

            throw new DatabaseException('The statement failed: down');
        }

        $next = array_shift($this->affectedSequence);

        if ($next instanceof \Throwable) {
            throw $next;
        }

        return $next ?? $this->affected;
    }

    public function begin(): void
    {
    }

    public function commit(): void
    {
    }

    public function rollBack(): void
    {
    }

    public function savepoint(string $name): void
    {
    }

    public function releaseSavepoint(string $name): void
    {
    }

    public function rollBackToSavepoint(string $name): void
    {
    }

    public function tablesWithoutTransactions(array $tables): array
    {
        return [];
    }

    public function wordPressTables(): array
    {
        return [];
    }
}
