<?php

declare(strict_types=1);

namespace JOOservices\Core\Identity;

use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Persistence\Repository\TokenRepository;

/**
 * Turns the token a request presented into the actor it acts as.
 *
 * Only the hash of a token is ever stored, so the plaintext is hashed here and the row
 * is looked up by that hash: a token nobody issued, one that was revoked and one whose
 * expiry has passed are all the same answer, because telling them apart would tell a
 * caller which of its guesses was once a token.
 */
final readonly class TokenAuthenticator implements TokenIdentity
{
    /** The scheme the token is presented with, as HTTP writes it. */
    public const SCHEME = 'Bearer ';

    public function __construct(private TokenRepository $tokens)
    {
    }

    /**
     * The token in an Authorization header, or null when the header carries another
     * scheme or nothing at all. A header with the scheme and no value is nothing
     * presented rather than a token that cannot be found.
     */
    public static function presented(mixed $authorization): ?string
    {
        if (!is_string($authorization) || stripos($authorization, self::SCHEME) !== 0) {
            return null;
        }

        $token = trim(substr($authorization, strlen(self::SCHEME)));

        return $token === '' ? null : $token;
    }

    /**
     * The actor a token acts as. Every reason a token is not usable answers the same
     * refusal, and using one stamps the row so an operator can see it is in use.
     */
    public function actorFor(string $plaintext): Actor
    {
        $hash = self::hash($plaintext);
        $row = $this->tokens->findByHash($hash);
        $scope = is_array($row) ? TokenScope::fromJson((string) ($row['scopes'] ?? '')) : null;
        $account = is_array($row)
            ? filter_var($row['account_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;

        if (!is_array($row) || $scope === null || !is_int($account) || self::isSpent($row)) {
            throw new ProblemException('joos.unauthenticated');
        }

        $this->tokens->markUsed($hash);

        return Actor::byToken($account, $scope);
    }

    /**
     * What is stored for a token. The plaintext is never written anywhere: the hash is
     * what the row is found by, and a stolen database holds no usable token.
     */
    public static function hash(string $plaintext): string
    {
        return hash('sha256', $plaintext);
    }

    /**
     * Whether the row can no longer authenticate anything: revoked, or past an expiry it
     * declared. A row with no expiry does not expire.
     *
     * @param array<string, string|null> $row
     */
    private static function isSpent(array $row): bool
    {
        if (($row['revoked_at'] ?? null) !== null) {
            return true;
        }

        $expiry = $row['expires_at'] ?? null;

        if (!is_string($expiry) || $expiry === '') {
            return false;
        }

        $expiresAt = strtotime($expiry . ' UTC');

        return $expiresAt === false || $expiresAt <= time();
    }
}
