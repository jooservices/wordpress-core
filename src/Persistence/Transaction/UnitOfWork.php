<?php

declare(strict_types=1);

namespace JOOservices\Core\Persistence\Transaction;

use JOOservices\Core\Capability\Contract\TransactionMode;
use JOOservices\Core\Persistence\Database;
use JOOservices\Core\Persistence\DatabaseException;
use Throwable;

/**
 * Runs work inside a transaction on the connection the Database port holds, which
 * is the one WordPress itself writes through, so a Core row and a WordPress post
 * written inside one block commit or roll back together.
 *
 * Nesting uses savepoints, not a counter: the outermost block begins and commits,
 * an inner block only sets and releases a savepoint, so an inner block never
 * commits the outer one and an inner failure undoes only the inner work.
 *
 * Hold one instance per connection: the nesting depth lives here.
 */
final class UnitOfWork
{
    private int $depth = 0;

    public function __construct(private readonly Database $database)
    {
    }

    /**
     * @template T
     * @param callable(): T $work
     * @return T
     * @throws TransactionException when the mode needs a transaction and a table cannot take part in one
     */
    public function run(TransactionMode $mode, callable $work): mixed
    {
        if ($mode === TransactionMode::NONE) {
            return $work();
        }

        if ($this->depth > 0) {
            return $this->nested($work);
        }

        // Checked once per outermost block: inner blocks ride on the same transaction.
        $unsupported = $this->database->tablesWithoutTransactions();

        if ($unsupported === []) {
            return $this->outermost($work);
        }

        if ($mode === TransactionMode::OPTIONAL) {
            return $work();
        }

        throw TransactionException::unsupportedEngine($unsupported);
    }

    /**
     * @template T
     * @param callable(): T $work
     * @return T
     */
    private function outermost(callable $work): mixed
    {
        $this->database->begin();
        ++$this->depth;

        try {
            $result = $work();
            $this->database->commit();

            return $result;
        } catch (Throwable $failure) {
            $this->undo(fn () => $this->database->rollBack(), $failure);

            throw $failure;
        } finally {
            --$this->depth;
        }
    }

    /**
     * @template T
     * @param callable(): T $work
     * @return T
     */
    private function nested(callable $work): mixed
    {
        $name = 'joos_sp_' . $this->depth;
        $this->database->savepoint($name);
        ++$this->depth;

        try {
            $result = $work();
            $this->database->releaseSavepoint($name);

            return $result;
        } catch (Throwable $failure) {
            $this->undo(fn () => $this->database->rollBackToSavepoint($name), $failure);

            throw $failure;
        } finally {
            --$this->depth;
        }
    }

    /**
     * @param callable(): void $rollback
     */
    private function undo(callable $rollback, Throwable $original): void
    {
        try {
            $rollback();
        } catch (DatabaseException $failure) {
            throw TransactionException::rollbackFailed($failure, $original);
        }
    }
}
