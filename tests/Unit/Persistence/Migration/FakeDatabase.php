<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Persistence\Migration;

use JOOservices\Core\Persistence\Database;

/**
 * An in-memory Database: a table exists once its CREATE TABLE was applied, and
 * the migration log behaves like joos_schema_versions with its unique key.
 */
final class FakeDatabase implements Database
{
    public string $prefix = 'wp_';

    /** @var array<string, true> */
    public array $tables = [];

    /** @var list<string> */
    public array $schemas = [];

    /** @var array<string, list<string>> owner => migration ids */
    public array $log = [];

    public function table(string $name): string
    {
        return $this->prefix . $name;
    }

    public function charsetCollate(): string
    {
        return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci';
    }

    public function applySchema(string $createTable): void
    {
        $this->schemas[] = $createTable;
        $this->tables[(string) current(array_slice(explode(' ', $createTable), 2, 1))] = true;
    }

    public function tableExists(string $table): bool
    {
        return isset($this->tables[$table]);
    }

    public function column(string $sql, array $arguments = []): array
    {
        return $this->log[(string) $arguments[1]] ?? [];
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
        $owner = (string) $arguments[1];
        $migration = (string) $arguments[2];

        if (in_array($migration, $this->log[$owner] ?? [], true)) {
            return 0;
        }

        $this->log[$owner][] = $migration;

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

    /**
     * @param list<string> $tables
     * @return list<string>
     */
    public function tablesWithoutTransactions(array $tables): array
    {
        return [];
    }

    /**
     * @return list<string>
     */
    public function wordPressTables(): array
    {
        return [];
    }
}
