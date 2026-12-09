<?php

declare(strict_types=1);

namespace JOOservices\Core\Persistence\Repository;

use JOOservices\Core\Persistence\Database;
use JOOservices\Core\Persistence\Migration\CoreTables;

/**
 * The one owner of joos_tokens. Only the hash of a token is ever stored.
 *
 * Nothing here is cached, and that is a decision about revocation rather than about
 * speed. A cached row would be filled by a read and dropped by a write, so a read that
 * began before a revocation could write its entry after the revocation dropped it, and
 * the row left behind would authenticate a token that is no longer valid. Revocation has
 * to hold for every request that starts after it returns, so every read of a token goes
 * to the database: one indexed lookup on the hash.
 */
final class TokenRepository
{
    private const INSERT = 'INSERT IGNORE INTO %i (token_hash, label, account_id, scopes, expires_at, created_at)'
        . " VALUES (%s, %s, %d, %s, NULLIF(%s, ''), UTC_TIMESTAMP())";

    private const BY_HASH = 'SELECT id, token_hash, label, account_id, scopes, expires_at, last_used_at, revoked_at,'
        . ' created_at FROM %i WHERE token_hash = %s LIMIT 1';

    private const REVOKE = 'UPDATE %i SET revoked_at = UTC_TIMESTAMP() WHERE token_hash = %s AND revoked_at IS NULL';

    private const BY_ID = 'SELECT id, token_hash, label, account_id, scopes, expires_at, last_used_at, revoked_at,'
        . ' created_at FROM %i WHERE id = %d LIMIT 1';

    private const MARK_USED = 'UPDATE %i SET last_used_at = UTC_TIMESTAMP() WHERE token_hash = %s';

    public function __construct(private readonly Database $database)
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
        return $this->database->execute(self::INSERT, [
            $this->database->table(CoreTables::TOKENS),
            $tokenHash,
            $label,
            $accountId,
            $scopes,
            $expiresAt,
        ]) === 1;
    }

    /**
     * The row for a token hash, read from the database on every call.
     *
     * @return array<string, string|null>|null
     */
    public function findByHash(string $tokenHash): ?array
    {
        return $this->database->row(self::BY_HASH, [$this->database->table(CoreTables::TOKENS), $tokenHash]);
    }

    /**
     * The row with this identifier, or null when the site has no such token. It answers
     * an operator naming a token to revoke.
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
        return $this->database->execute(
            self::REVOKE,
            [$this->database->table(CoreTables::TOKENS), $tokenHash],
        ) === 1;
    }

    /**
     * Stamp the time a token was last used.
     */
    public function markUsed(string $tokenHash): void
    {
        $this->database->execute(self::MARK_USED, [$this->database->table(CoreTables::TOKENS), $tokenHash]);
    }
}
