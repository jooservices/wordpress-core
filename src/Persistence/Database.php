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
     * The tables of the current site whose storage engine cannot take part in a
     * transaction. Empty when a transaction would cover every one of them.
     *
     * @return list<string>
     */
    public function tablesWithoutTransactions(): array;
}
