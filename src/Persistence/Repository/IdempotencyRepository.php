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

        if ($cached !== null) {
            return $cached;
        }

        $row = $this->database->row(self::FIND, [$this->database->table(CoreTables::IDEMPOTENCY), $scope, $key]);

        if ($row !== null) {
            $this->cache->set(self::GROUP, $cacheKey, $row, self::CACHE_TTL);
        }

        return $row;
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
}
