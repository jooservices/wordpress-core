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

    /**
     * One statement for every combination of position and filters. Each optional
     * condition is switched off by an argument — a position of 0, since ids start at 1, or
     * an empty text, which no row holds — so the text never changes and no caller's value
     * ever becomes part of it. MySQL folds a condition on two constants before it plans,
     * so an inactive one costs nothing and an active one still uses its index.
     */
    private const PAGE = 'SELECT id, actor, capability, result, request_id, duration_ms, context, created_at FROM %i'
        . ' WHERE (%d = 0 OR id < %d) AND (%s = \'\' OR actor = %s)'
        . ' AND (%s = \'\' OR capability = %s) AND (%s = \'\' OR request_id = %s)'
        . ' ORDER BY id DESC LIMIT %d';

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
     * One page of the trail, newest first.
     *
     * The position is the id of the last row the previous page held, not an offset: ids
     * only grow, so rows appended while someone walks the pages land above the walk and
     * never shift the rows still to come. Each filter narrows the page on its own and
     * together they narrow it further.
     *
     * @param array{actor?: string, capability?: string, request_id?: string} $filters
     * @param int|null $beforeId return only rows with a smaller id than this; ids start at 1
     * @return list<array<string, string|null>>
     */
    public function page(array $filters, ?int $beforeId, int $limit): array
    {
        $actor = $filters['actor'] ?? '';
        $capability = $filters['capability'] ?? '';
        $requestId = $filters['request_id'] ?? '';
        $before = $beforeId ?? 0;

        return $this->database->rows(self::PAGE, [
            $this->database->table(CoreTables::AUDIT),
            $before,
            $before,
            $actor,
            $actor,
            $capability,
            $capability,
            $requestId,
            $requestId,
            max(1, $limit),
        ]);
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
