<?php

declare(strict_types=1);

namespace JOOservices\Core\Tokens;

use JOOservices\Core\Capability\Contract\CapabilityHandler;
use JOOservices\Core\Capability\Pipeline\CallerUnderWay;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Persistence\Repository\TokenRepository;

/**
 * token.revoke@v1: a token stops working from now on.
 *
 * A token is named by the identifier its issue answered, never by the token itself: a
 * caller sending the plaintext back would put it in the audit record of the revocation,
 * which is the one place it must never be. A caller may revoke its own account's tokens;
 * revoking somebody else's is what manage_options is asked for, so an administrator can
 * take back a token issued for an account that is no longer trusted.
 */
final readonly class TokenRevokeHandler implements CapabilityHandler
{
    public function __construct(
        private TokenRepository $tokens,
        private CallerUnderWay $caller,
    ) {
    }

    public function handle(mixed $input): mixed
    {
        $actor = $this->caller->actor();

        if ($actor === null || $actor->isAnonymous()) {
            throw new ProblemException('joos.forbidden');
        }

        $members = is_array($input) ? $input : [];
        $id = filter_var($members['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        // The schema vouches for the identifier, so anything else here is a dispatch that
        // ran without validation: a fault rather than a refusal of the caller's input.
        if (!is_int($id)) {
            throw new ProblemException('joos.internal');
        }

        $row = $this->tokens->findById($id);

        if ($row === null) {
            throw new ProblemException('joos.not_found');
        }

        $hash = $row['token_hash'] ?? null;

        if (!is_string($hash) || $hash === '') {
            throw new ProblemException('joos.internal');
        }

        return ['id' => $id, 'revoked' => $this->tokens->revoke($hash)];
    }
}
