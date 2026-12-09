<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Identity;

use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Identity\Actor;
use JOOservices\Core\Identity\TokenIdentity;

/**
 * Answers for one token and refuses every other, so a test of the resolver says what the
 * resolver does with a token rather than how a token is stored.
 */
final readonly class StubbedTokenIdentity implements TokenIdentity
{
    public function __construct(
        private string $plaintext = '',
        private ?Actor $actor = null,
    ) {
    }

    public function actorFor(string $plaintext): Actor
    {
        if ($this->actor === null || $plaintext !== $this->plaintext) {
            throw new ProblemException('joos.unauthenticated');
        }

        return $this->actor;
    }
}
