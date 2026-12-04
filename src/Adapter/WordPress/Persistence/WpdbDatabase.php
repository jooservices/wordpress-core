<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Persistence;

use JOOservices\Core\Persistence\Database;
use JOOservices\Core\Persistence\DatabaseException;
use wpdb;

/**
 * The Database port over the connection WordPress already holds, so a Core
 * statement shares the site's connection, filters and transaction.
 */
final class WpdbDatabase implements Database
{
    private wpdb $wpdb;

    public function __construct(wpdb $wpdb)
    {
        $this->wpdb = $wpdb;
    }

    public function table(string $name): string
    {
        // Read on every call: after a multisite switch the prefix is another site's.
        return $this->wpdb->get_blog_prefix() . $name;
    }

    public function charsetCollate(): string
    {
        return $this->wpdb->get_charset_collate();
    }

    public function applySchema(string $createTable): void
    {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        dbDelta($createTable);
    }

    public function tableExists(string $table): bool
    {
        $found = $this->wpdb->get_var($this->prepared('SHOW TABLES LIKE %s', [$this->wpdb->esc_like($table)]));

        return $found !== null;
    }

    public function column(string $sql, array $arguments = []): array
    {
        $values = $this->wpdb->get_col($this->prepared($sql, $arguments));

        return array_map(
            static fn (mixed $value): string => is_scalar($value) ? (string) $value : '',
            array_values($values),
        );
    }

    public function execute(string $sql, array $arguments = []): int
    {
        $affected = $this->wpdb->query($this->prepared($sql, $arguments));

        if ($affected === false) {
            throw new DatabaseException('The statement failed: ' . $this->wpdb->last_error);
        }

        return (int) $affected;
    }

    public function begin(): void
    {
        $this->execute('START TRANSACTION');
    }

    public function commit(): void
    {
        $this->execute('COMMIT');
    }

    public function rollBack(): void
    {
        $this->execute('ROLLBACK');
    }

    public function savepoint(string $name): void
    {
        $this->execute('SAVEPOINT ' . $this->savepointName($name));
    }

    public function releaseSavepoint(string $name): void
    {
        $this->execute('RELEASE SAVEPOINT ' . $this->savepointName($name));
    }

    public function rollBackToSavepoint(string $name): void
    {
        $this->execute('ROLLBACK TO SAVEPOINT ' . $this->savepointName($name));
    }

    public function tablesWithoutTransactions(array $tables): array
    {
        if ($tables === []) {
            return [];
        }

        // One information_schema read over the named tables. ENGINE is NULL for a view,
        // which a transaction does not concern, and for a table that does not exist,
        // which cannot be written either.
        $placeholders = implode(', ', array_fill(0, count($tables), '%s'));

        return $this->column(
            'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'
            . ' AND TABLE_NAME IN (' . $placeholders . ')'
            . ' AND ENGINE IS NOT NULL AND ENGINE <> %s ORDER BY TABLE_NAME',
            [...$tables, 'InnoDB'],
        );
    }

    public function wordPressTables(): array
    {
        /** @var array<string, string> $tables */
        $tables = $this->wpdb->tables('all');

        return array_values($tables);
    }

    private function savepointName(string $name): string
    {
        if (preg_match('/^[A-Za-z0-9_]+$/', $name) !== 1) {
            throw new DatabaseException('A savepoint name must be letters, digits and underscores.');
        }

        return $name;
    }

    /**
     * @param list<int|string> $arguments
     */
    private function prepared(string $sql, array $arguments): string
    {
        if ($arguments === []) {
            return $sql;
        }

        $prepared = $this->wpdb->prepare($sql, ...$arguments);

        if (!is_string($prepared)) {
            throw new DatabaseException('The statement could not be prepared.');
        }

        return $prepared;
    }
}
