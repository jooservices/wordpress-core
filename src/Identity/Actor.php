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
    private function __construct(public int $id, public Mechanism $mechanism)
    {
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

    public static function anonymous(): self
    {
        return new self(0, Mechanism::ANONYMOUS);
    }

    public function isAnonymous(): bool
    {
        return $this->mechanism === Mechanism::ANONYMOUS;
    }
}
