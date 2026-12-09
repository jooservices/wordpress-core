<?php

declare(strict_types=1);

namespace JOOservices\Core\Persistence\Repository;

use JOOservices\Core\Persistence\Cache\CachePort;
use JOOservices\Core\Persistence\Database;
use JOOservices\Core\Persistence\Migration\CoreTables;

/**
 * The one owner of joos_idempotency: what a client was already told for a key, so a
 * retry gets the same answer. The read by key is cached for a bounded time, because
 * a row that expires is removed by purge() and not by a write the cache could see.
 */
final class IdempotencyRepository
{
    /** The longest a cached record can outlive its row's expiry, in seconds. */
    public const CACHE_TTL = 300;

    private const GROUP = 'joos_idempotency';

    private const CLAIM = 'INSERT IGNORE INTO %i (scope, idempotency_key, request_hash, created_at, expires_at)'
        . ' VALUES (%s, %s, %s, UTC_TIMESTAMP(), DATE_ADD(UTC_TIMESTAMP(), INTERVAL %d SECOND))';

    private const FIND = 'SELECT id, scope, idempotency_key, request_hash, response, status_code, created_at,'
        . ' expires_at FROM %i WHERE scope = %s AND idempotency_key = %s AND expires_at > UTC_TIMESTAMP() LIMIT 1';

    private const COMPLETE = 'UPDATE %i SET response = %s, status_code = %d WHERE scope = %s AND idempotency_key = %s';

    private const PURGE = 'DELETE FROM %i WHERE expires_at <= UTC_TIMESTAMP()';

    private const RELEASE = 'DELETE FROM %i WHERE scope = %s AND idempotency_key = %s';

    private const FORGET_EXPIRED = 'DELETE FROM %i'
        . ' WHERE scope = %s AND idempotency_key = %s AND expires_at <= UTC_TIMESTAMP()';

    /**
     * A key a job in flight still carries is kept even when it is long expired: the job
     * may yet be retried, and a retry that finds no record would run the work twice. A job
     * is in flight unless it is finished and holds no lease, the same rule the job
     * repository applies to its own rows.
     */
    private const DELETE_EXPIRED_UNREFERENCED = 'DELETE FROM %i'
        . ' WHERE expires_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL %d DAY)'
        . ' AND NOT EXISTS (SELECT 1 FROM %i WHERE %i.idempotency_key = %i.idempotency_key'
        . ' AND NOT (%i.status IN (%s, %s) AND (%i.lease_until IS NULL OR %i.lease_until < UTC_TIMESTAMP())))'
        . ' ORDER BY id ASC LIMIT %d';

    public function __construct(private readonly Database $database, private readonly CachePort $cache)
    {
    }

    /**
     * Claim a key for a request. The unique key lets one caller win a race.
     *
     * @return bool true when this call claimed the key, false when it was already claimed
     */
    public function claim(string $scope, string $key, string $requestHash, int $ttlSeconds): bool
    {
        // A record whose window has passed answers no retry, but its row still holds the
        // unique key. Removing that one row is what lets the key be used again, which is
        // what its expiry means; the sweep in purge() is for the table as a whole.
        $this->database->execute(self::FORGET_EXPIRED, [
            $this->database->table(CoreTables::IDEMPOTENCY),
            $scope,
            $key,
        ]);

        $claimed = $this->database->execute(self::CLAIM, [
            $this->database->table(CoreTables::IDEMPOTENCY),
            $scope,
            $key,
            $requestHash,
            $ttlSeconds,
        ]) === 1;

        $this->cache->delete(self::GROUP, $this->cacheKey($scope, $key));

        return $claimed;
    }

    /**
     * The live record of a key, served from the cache when it can be.
     *
     * @return array<string, string|null>|null
     */
    public function find(string $scope, string $key): ?array
    {
        $cacheKey = $this->cacheKey($scope, $key);
        $cached = $this->cache->get(self::GROUP, $cacheKey);

        if (is_array($cached)) {
            /** @var array<string, string|null> $cached */
            return $cached;
        }

        $row = $this->database->row(self::FIND, [$this->database->table(CoreTables::IDEMPOTENCY), $scope, $key]);

        if ($row !== null) {
            $this->cache->set(self::GROUP, $cacheKey, $row, self::CACHE_TTL);
        }

        return $row;
    }

    /**
     * Give a claimed key up again, because the attempt that held it could not answer.
     *
     * A claim nothing will ever complete would refuse every retry of that key until it
     * expired, so an attempt that fails for a reason of ours removes its own row and the
     * caller retries as if it were the first.
     */
    public function release(string $scope, string $key): void
    {
        $this->database->execute(
            self::RELEASE,
            [$this->database->table(CoreTables::IDEMPOTENCY), $scope, $key],
        );
        $this->cache->delete(self::GROUP, $this->cacheKey($scope, $key));
    }

    /**
     * Store the answer a claimed key produced, for the retries that follow.
     */
    public function complete(string $scope, string $key, string $response, int $statusCode): void
    {
        $this->database->execute(
            self::COMPLETE,
            [$this->database->table(CoreTables::IDEMPOTENCY), $response, $statusCode, $scope, $key],
        );
        $this->cache->delete(self::GROUP, $this->cacheKey($scope, $key));
    }

    /**
     * Remove every record past its expiry.
     *
     * @return int how many rows were removed
     */
    public function purge(): int
    {
        return $this->database->execute(self::PURGE, [$this->database->table(CoreTables::IDEMPOTENCY)]);
    }

    private function cacheKey(string $scope, string $key): string
    {
        return $scope . '|' . $key;
    }

    /**
     * Remove up to $limit records that expired more than $days days ago and that no job in
     * flight refers to. The window runs from the expiry, not the creation, so a record is
     * never removed while it can still answer a retry.
     *
     * @return int how many rows were removed
     */
    public function deleteExpiredUnreferenced(int $days, int $limit): int
    {
        $idempotency = $this->database->table(CoreTables::IDEMPOTENCY);
        $jobs = $this->database->table(CoreTables::JOBS);

        return $this->database->execute(
            self::DELETE_EXPIRED_UNREFERENCED,
            [
                $idempotency,
                $days,
                $jobs,
                $jobs,
                $idempotency,
                $jobs,
                JobRepository::STATUS_COMPLETED,
                JobRepository::STATUS_FAILED,
                $jobs,
                $jobs,
                $limit,
            ],
        );
    }
}
