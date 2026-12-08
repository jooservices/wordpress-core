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
    private const TABLES_WITHOUT_TRANSACTIONS = 'SELECT TABLE_NAME FROM information_schema.TABLES'
        . ' WHERE TABLE_SCHEMA = DATABASE() AND FIND_IN_SET(TABLE_NAME, %s) > 0'
        . ' AND ENGINE IS NOT NULL AND ENGINE <> %s ORDER BY TABLE_NAME';

    private ?wpdb $wpdb;

    /**
     * Without an argument the port uses the connection the running WordPress holds, read
     * when a statement is actually run.
     *
     * Nothing is read here on purpose. This port is a service like any other, so it is
     * built while the container is built, and a port that demanded a connection at that
     * moment would turn a site with no database into a site that cannot boot at all:
     * the kernel would die before it could report anything. A connection that is missing
     * when a statement runs is a failure of that statement, which callers already handle.
     */
    public function __construct(?wpdb $wpdb = null)
    {
        $this->wpdb = $wpdb;
    }

    /**
     * The connection to use right now: the one given, or the one WordPress holds. On
     * multisite the global is the object a switch has already pointed at the other site.
     */
    private function wpdb(): wpdb
    {
        $wpdb = $this->wpdb ?? ($GLOBALS['wpdb'] ?? null);

        if (!$wpdb instanceof wpdb) {
            throw new DatabaseException('WordPress has set up no database connection for Core to use.');
        }

        return $wpdb;
    }

    public function table(string $name): string
    {
        // Read on every call: after a multisite switch the prefix is another site's.
        return $this->wpdb()->get_blog_prefix() . $name;
    }

    public function charsetCollate(): string
    {
        return $this->wpdb()->get_charset_collate();
    }

    public function applySchema(string $createTable): void
    {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        dbDelta($createTable);
    }

    public function tableExists(string $table): bool
    {
        $found = $this->wpdb()->get_var($this->prepared('SHOW TABLES LIKE %s', [$this->wpdb()->esc_like($table)]));

        return $found !== null;
    }

    public function column(string $sql, array $arguments = []): array
    {
        $values = $this->wpdb()->get_col($this->prepared($sql, $arguments));

        return array_map(
            static fn (mixed $value): string => is_scalar($value) ? (string) $value : '',
            array_values($values),
        );
    }

    public function rows(string $sql, array $arguments = []): array
    {
        return $this->fetched($sql, $arguments);
    }

    public function row(string $sql, array $arguments = []): ?array
    {
        return $this->fetched($sql, $arguments)[0] ?? null;
    }

    public function execute(string $sql, array $arguments = []): int
    {
        $affected = $this->wpdb()->query($this->prepared($sql, $arguments));

        if ($affected === false) {
            throw new DatabaseException('The statement failed: ' . $this->wpdb()->last_error);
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
        $this->execute('SAVEPOINT %i', [$this->savepointName($name)]);
    }

    public function releaseSavepoint(string $name): void
    {
        $this->execute('RELEASE SAVEPOINT %i', [$this->savepointName($name)]);
    }

    public function rollBackToSavepoint(string $name): void
    {
        $this->execute('ROLLBACK TO SAVEPOINT %i', [$this->savepointName($name)]);
    }

    public function tablesWithoutTransactions(array $tables): array
    {
        if ($tables === []) {
            return [];
        }

        // One information_schema read over the named tables, passed as a single
        // comma list so the statement stays one constant whatever their number. ENGINE
        // is NULL for a view, which a transaction does not concern, and for a table
        // that does not exist, which cannot be written either.
        return $this->column(
            self::TABLES_WITHOUT_TRANSACTIONS,
            [implode(',', $tables), 'InnoDB'],
        );
    }

    public function wordPressTables(): array
    {
        /** @var array<string, string> $tables */
        $tables = $this->wpdb()->tables('all');

        return array_values($tables);
    }

    /**
     * @param list<int|string> $arguments
     * @return list<array<string, string|null>>
     */
    private function fetched(string $sql, array $arguments): array
    {
        $results = $this->wpdb()->get_results($this->prepared($sql, $arguments), ARRAY_A);

        if (!is_array($results)) {
            return [];
        }

        $rows = [];

        foreach ($results as $result) {
            $row = [];

            foreach ((array) $result as $name => $value) {
                $row[(string) $name] = is_scalar($value) ? (string) $value : null;
            }

            $rows[] = $row;
        }

        return $rows;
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

        $prepared = $this->wpdb()->prepare($sql, ...$arguments);

        if (!is_string($prepared)) {
            throw new DatabaseException('The statement could not be prepared.');
        }

        return $prepared;
    }
}
