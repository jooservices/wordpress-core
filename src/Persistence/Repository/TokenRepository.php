<?php

declare(strict_types=1);

namespace JOOservices\Core\Persistence\Repository;

use JOOservices\Core\Persistence\Cache\CachePort;
use JOOservices\Core\Persistence\Database;
use JOOservices\Core\Persistence\Migration\CoreTables;

/**
 * The one owner of joos_tokens. Only the hash of a token is ever stored. The read
 * by hash runs on every authenticated request, so it is cached, and every write
 * that changes a row drops its entry.
 */
final class TokenRepository
{
    private const GROUP = 'joos_tokens';

    private const INSERT = 'INSERT IGNORE INTO %i (token_hash, label, account_id, scopes, expires_at, created_at)'
        . " VALUES (%s, %s, %d, %s, NULLIF(%s, ''), UTC_TIMESTAMP())";

    private const BY_HASH = 'SELECT id, token_hash, label, account_id, scopes, expires_at, last_used_at, revoked_at,'
        . ' created_at FROM %i WHERE token_hash = %s LIMIT 1';

    private const REVOKE = 'UPDATE %i SET revoked_at = UTC_TIMESTAMP() WHERE token_hash = %s AND revoked_at IS NULL';

    private const BY_ID = 'SELECT id, token_hash, label, account_id, scopes, expires_at, last_used_at, revoked_at,'
        . ' created_at FROM %i WHERE id = %d LIMIT 1';

    private const MARK_USED = 'UPDATE %i SET last_used_at = UTC_TIMESTAMP() WHERE token_hash = %s';

    public function __construct(private readonly Database $database, private readonly CachePort $cache)
    {
    }

    /**
     * Store a token by its hash. The scopes are JSON the caller encoded; an empty
     * expiry means the token does not expire.
     *
     * @return bool false when the hash is already stored
     */
    public function create(
        string $tokenHash,
        string $label,
        int $accountId,
        string $scopes,
        string $expiresAt = '',
    ): bool {
        $written = $this->database->execute(self::INSERT, [
            $this->database->table(CoreTables::TOKENS),
            $tokenHash,
            $label,
            $accountId,
            $scopes,
            $expiresAt,
        ]) === 1;

        $this->cache->delete(self::GROUP, $tokenHash);

        return $written;
    }

    /**
     * The row for a token hash, served from the cache when it can be.
     *
     * @return array<string, string|null>|null
     */
    public function findByHash(string $tokenHash): ?array
    {
        $cached = $this->cache->get(self::GROUP, $tokenHash);

        if (is_array($cached)) {
            /** @var array<string, string|null> $cached */
            return $cached;
        }

        $row = $this->database->row(self::BY_HASH, [$this->database->table(CoreTables::TOKENS), $tokenHash]);

        if ($row !== null) {
            $this->cache->set(self::GROUP, $tokenHash, $row);
        }

        return $row;
    }

    /**
     * The row with this identifier, or null when the site has no such token. The read is
     * not cached: it answers an operator naming a token, not the authentication of every
     * request, and a stale answer there would revoke the wrong row.
     *
     * @return array<string, string|null>|null
     */
    public function findById(int $id): ?array
    {
        return $this->database->row(self::BY_ID, [$this->database->table(CoreTables::TOKENS), $id]);
    }

    /**
     * Revoke a token once; a token already revoked keeps its first revocation time.
     *
     * @return bool true when this call revoked it
     */
    public function revoke(string $tokenHash): bool
    {
        $revoked = $this->database->execute(
            self::REVOKE,
            [$this->database->table(CoreTables::TOKENS), $tokenHash],
        ) === 1;

        $this->cache->delete(self::GROUP, $tokenHash);

        return $revoked;
    }

    /**
     * Stamp the time a token was last used.
     */
    public function markUsed(string $tokenHash): void
    {
        $this->database->execute(self::MARK_USED, [$this->database->table(CoreTables::TOKENS), $tokenHash]);
        $this->cache->delete(self::GROUP, $tokenHash);
    }
}
