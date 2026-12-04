<?php

declare(strict_types=1);

namespace JOOservices\Core\Persistence\Transaction;

use RuntimeException;
use Throwable;

/**
 * The unit of work could not give the guarantee it was asked for.
 */
final class TransactionException extends RuntimeException
{
    /**
     * @param list<string> $tables
     */
    public static function unsupportedEngine(array $tables): self
    {
        return new self(
            'A transaction was refused because these tables are not on a transactional storage engine'
            . ' (InnoDB): ' . implode(', ', $tables) . '. Their writes could not be rolled back.',
        );
    }

    public static function rollbackFailed(Throwable $rollback, Throwable $original): self
    {
        return new self(
            'The work failed and the rollback failed too (' . $rollback->getMessage() . '),'
            . ' so the database may hold partial state. The work failure is the previous exception.',
            0,
            $original,
        );
    }
}
