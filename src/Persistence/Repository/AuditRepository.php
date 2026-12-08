<?php

declare(strict_types=1);

namespace JOOservices\Core\Persistence\Repository;

use JOOservices\Core\Persistence\Database;
use JOOservices\Core\Persistence\Migration\CoreTables;

/**
 * The one owner of joos_audit: an append-only record of what each capability did.
 * It is never cached, because an audit row is written once and read rarely, and a
 * cache on the append path would only add a failure mode to a write that must land.
 */
final class AuditRepository
{
    private const APPEND = 'INSERT INTO %i (actor, capability, result, request_id, duration_ms, context, created_at)'
        . " VALUES (%s, %s, %s, %s, %d, NULLIF(%s, ''), UTC_TIMESTAMP())";

    private const BY_CAPABILITY = 'SELECT id, actor, capability, result, request_id, duration_ms, context, created_at'
        . ' FROM %i WHERE capability = %s ORDER BY created_at DESC, id DESC LIMIT %d';

    private const BY_REQUEST = 'SELECT id, actor, capability, result, request_id, duration_ms, context, created_at'
        . ' FROM %i WHERE request_id = %s ORDER BY id ASC';

    private const DELETE_OLDER = 'DELETE FROM %i WHERE created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL %d DAY)'
        . ' ORDER BY id ASC LIMIT %d';

    public function __construct(private readonly Database $database)
    {
    }

    /**
     * Record one execution. The context is JSON the caller encoded, or '' for none.
     */
    public function append(
        string $actor,
        string $capability,
        string $result,
        string $requestId,
        int $durationMs,
        string $context = '',
    ): void {
        $this->database->execute(self::APPEND, [
            $this->database->table(CoreTables::AUDIT),
            $actor,
            $capability,
            $result,
            $requestId,
            $durationMs,
            $context,
        ]);
    }

    /**
     * The newest rows of one capability, newest first, for an operator asking what it has been doing.
     *
     * @return list<array<string, string|null>>
     */
    public function recentByCapability(string $capability, int $limit = 50): array
    {
        return $this->database->rows(
            self::BY_CAPABILITY,
            [$this->database->table(CoreTables::AUDIT), $capability, max(1, $limit)],
        );
    }

    /**
     * Every row one request left, in the order written, to follow it end to end.
     *
     * @return list<array<string, string|null>>
     */
    public function byRequestId(string $requestId): array
    {
        return $this->database->rows(
            self::BY_REQUEST,
            [$this->database->table(CoreTables::AUDIT), $requestId],
        );
    }

    /**
     * Remove up to $limit rows written more than $days days ago, oldest first, so retention
     * can keep the table bounded without one statement holding the table for long.
     *
     * @return int how many rows were removed
     */
    public function deleteOlderThan(int $days, int $limit): int
    {
        return $this->database->execute(
            self::DELETE_OLDER,
            [$this->database->table(CoreTables::AUDIT), $days, $limit],
        );
    }
}
