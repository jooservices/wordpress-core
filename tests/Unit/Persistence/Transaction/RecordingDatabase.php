<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Persistence\Transaction;

use JOOservices\Core\Persistence\Database;
use JOOservices\Core\Persistence\DatabaseException;

/**
 * A Database that only records the transaction statements it is asked for, and
 * can be told to fail one of them or to report tables that cannot take part.
 */
final class RecordingDatabase implements Database
{
    /** @var list<string> */
    public array $calls = [];

    /** @var list<string> */
    public array $unsupported = [];

    public ?string $failOn = null;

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
        return 0;
    }

    public function begin(): void
    {
        $this->record('begin');
    }

    public function commit(): void
    {
        $this->record('commit');
    }

    public function rollBack(): void
    {
        $this->record('rollback');
    }

    public function savepoint(string $name): void
    {
        $this->record('savepoint ' . $name);
    }

    public function releaseSavepoint(string $name): void
    {
        $this->record('release ' . $name);
    }

    public function rollBackToSavepoint(string $name): void
    {
        $this->record('rollback to ' . $name);
    }

    /** @var list<string> */
    public array $asked = [];

    /**
     * @param list<string> $tables
     * @return list<string>
     */
    public function tablesWithoutTransactions(array $tables): array
    {
        $this->asked = $tables;
        $this->record('check engines');

        return $this->unsupported;
    }

    /**
     * @return list<string>
     */
    public function wordPressTables(): array
    {
        return ['wp_posts', 'wp_users'];
    }

    private function record(string $call): void
    {
        $this->calls[] = $call;

        if ($this->failOn === $call) {
            throw new DatabaseException('refused ' . $call);
        }
    }
}
