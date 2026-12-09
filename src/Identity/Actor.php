<?php

declare(strict_types=1);

namespace JOOservices\Core\Identity;

use InvalidArgumentException;

/**
 * Who a request acts as. Every request has one: a caller that proved nothing is the
 * anonymous actor, not the absence of an actor, so no later stage has to handle null.
 */
final readonly class Actor
{
    private function __construct(
        public int $id,
        public Mechanism $mechanism,
        /**
         * What a token-bearing caller may do, or null when the caller is not one. It
         * belongs on the actor because every stage that decides something about the
         * caller reads the actor, and a scope kept anywhere else would be a second
         * answer to the question of who is asking.
         */
        public ?TokenScope $scope = null,
    ) {
    }

    public static function authenticated(int $id, Mechanism $mechanism): self
    {
        if ($id < 1 || $mechanism === Mechanism::ANONYMOUS) {
            throw new InvalidArgumentException(
                'An authenticated actor needs a positive identifier and a mechanism that proves identity.',
            );
        }

        return new self($id, $mechanism);
    }

    /**
     * A caller that presented a scoped token. It acts as the account the token was
     * issued for, so what it may do is what that account may do, narrowed to the
     * capabilities the token names: a token can never widen access.
     */
    public static function byToken(int $id, TokenScope $scope): self
    {
        if ($id < 1) {
            throw new InvalidArgumentException('A token acts as an account, which needs a positive identifier.');
        }

        return new self($id, Mechanism::TOKEN, $scope);
    }

    public static function anonymous(): self
    {
        return new self(0, Mechanism::ANONYMOUS);
    }

    public function isAnonymous(): bool
    {
        return $this->mechanism === Mechanism::ANONYMOUS;
    }
}
