<?php

declare(strict_types=1);

namespace JOOservices\Core\Persistence;

/**
 * The only door Persistence has to the database.
 *
 * Placeholders are printf style: %s for a string, %d for an integer, %i for an
 * identifier such as a table name. Names are resolved on every call so a
 * multisite switch between two calls is honoured; implementations must not
 * cache a prefix.
 */
interface Database
{
    /**
     * The full name of a Core table for the site that is current right now.
     */
    public function table(string $name): string;

    /**
     * The DEFAULT CHARACTER SET and COLLATE clause the site's tables use.
     */
    public function charsetCollate(): string;

    /**
     * Create or adjust a table from its CREATE TABLE statement, additively.
     */
    public function applySchema(string $createTable): void;

    public function tableExists(string $table): bool;

    /**
     * The first column of every row.
     *
     * @param list<int|string> $arguments
     * @return list<string>
     */
    public function column(string $sql, array $arguments = []): array;

    /**
     * Every row of a query, each as column name => value. A SQL NULL arrives as
     * null and every other value as a string, which is how the driver reports it.
     *
     * @param list<int|string> $arguments
     * @return list<array<string, string|null>>
     */
    public function rows(string $sql, array $arguments = []): array;

    /**
     * The first row of a query, or null when it matched nothing.
     *
     * @param list<int|string> $arguments
     * @return array<string, string|null>|null
     */
    public function row(string $sql, array $arguments = []): ?array;

    /**
     * Run a statement and return the number of rows it affected.
     *
     * @param list<int|string> $arguments
     */
    public function execute(string $sql, array $arguments = []): int;

    /**
     * Start a transaction on the connection every other write on this site uses.
     */
    public function begin(): void;

    public function commit(): void;

    public function rollBack(): void;

    /**
     * Mark a point inside the open transaction that can be rolled back to alone.
     * The name is a plain identifier: letters, digits and underscores.
     */
    public function savepoint(string $name): void;

    public function releaseSavepoint(string $name): void;

    public function rollBackToSavepoint(string $name): void;

    /**
     * Those of the given tables whose storage engine cannot take part in a
     * transaction. Empty when a transaction would cover every one of them.
     *
     * The caller names the tables, because only the caller knows which ones its
     * guarantee covers: refusing over a table nothing in this transaction writes
     * would make the guarantee unusable rather than safe.
     *
     * @param list<string> $tables real table names, prefix included
     * @return list<string>
     */
    public function tablesWithoutTransactions(array $tables): array;

    /**
     * The real names of the tables WordPress itself owns for the current site,
     * global ones included, as WordPress reports them.
     *
     * @return list<string>
     */
    public function wordPressTables(): array;
}
