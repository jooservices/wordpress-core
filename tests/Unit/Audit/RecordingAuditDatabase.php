<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Audit;

use JOOservices\Core\Persistence\Database;
use Throwable;

/**
 * A database that records the arguments of the one statement the audit stage runs, and
 * can refuse it, so the stage's own behaviour is what the tests see.
 */
final class RecordingAuditDatabase implements Database
{
    /** @var list<array<int, int|string>> the arguments of each write, table name dropped */
    public array $writes = [];

    public function __construct(private readonly ?Throwable $failure = null)
    {
    }

    public function table(string $name): string
    {
        return 'wp_' . $name;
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
        return true;
    }

    public function column(string $sql, array $arguments = []): array
    {
        return [];
    }

    public function rows(string $sql, array $arguments = []): array
    {
        return [];
    }

    public function row(string $sql, array $arguments = []): ?array
    {
        return null;
    }

    public function execute(string $sql, array $arguments = []): int
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }

        $this->writes[] = array_slice($arguments, 1);

        return 1;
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
