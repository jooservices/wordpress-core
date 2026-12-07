<?php

declare(strict_types=1);

namespace JOOservices\Core\Persistence\Repository;

use JOOservices\Core\Persistence\Database;
use JOOservices\Core\Persistence\Migration\CoreTables;

/**
 * The one owner of joos_jobs for what exists before the job runner: queueing a job
 * and reading the queue back. Claiming, leasing and retrying belong to the runner
 * and are not here. Nothing is cached, because a queue is read to be changed.
 */
final class JobRepository
{
    private const ENQUEUE = 'INSERT INTO %i (kind, payload, status, attempts, run_after, idempotency_key, created_at,'
        . " updated_at) VALUES (%s, %s, 'pending', 0, DATE_ADD(UTC_TIMESTAMP(), INTERVAL %d SECOND),"
        . " NULLIF(%s, ''), UTC_TIMESTAMP(), UTC_TIMESTAMP())";

    private const BY_KEY = 'SELECT id, kind, payload, status, attempts, run_after, lease_owner, lease_until,'
        . ' idempotency_key, last_error, created_at, updated_at FROM %i WHERE idempotency_key = %s'
        . ' ORDER BY id DESC LIMIT 1';

    private const BY_STATUS = 'SELECT id, kind, payload, status, attempts, run_after, lease_owner, lease_until,'
        . ' idempotency_key, last_error, created_at, updated_at FROM %i WHERE status = %s ORDER BY id ASC LIMIT %d';

    public function __construct(private readonly Database $database)
    {
    }

    /**
     * Queue a job as pending. The payload is JSON the caller encoded; an empty key
     * means the job is not tied to an idempotency key.
     *
     * @return bool true when the job was queued
     */
    public function enqueue(string $kind, string $payload, int $delaySeconds = 0, string $idempotencyKey = ''): bool
    {
        return $this->database->execute(self::ENQUEUE, [
            $this->database->table(CoreTables::JOBS),
            $kind,
            $payload,
            max(0, $delaySeconds),
            $idempotencyKey,
        ]) === 1;
    }

    /**
     * The latest job queued under an idempotency key, so a retry finds its job instead of queueing another.
     *
     * @return array<string, string|null>|null
     */
    public function findByIdempotencyKey(string $idempotencyKey): ?array
    {
        return $this->database->row(self::BY_KEY, [$this->database->table(CoreTables::JOBS), $idempotencyKey]);
    }

    /**
     * Jobs in one status, oldest first.
     *
     * @return list<array<string, string|null>>
     */
    public function byStatus(string $status, int $limit = 50): array
    {
        return $this->database->rows(
            self::BY_STATUS,
            [$this->database->table(CoreTables::JOBS), $status, max(1, $limit)],
        );
    }
}
