<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Pipeline;

use JOOservices\Core\Identity\Actor;

/**
 * Who the dispatch now running is acting as, for the few handlers that must decide
 * something about the caller rather than about the input.
 *
 * Almost no handler needs this: a capability declares the policy it requires and the
 * policy stage has already refused anyone who does not hold it. The exception is an
 * operation whose answer depends on the caller's own rights, such as granting a
 * capability, where the rule is not "may you grant" but "may you grant this".
 *
 * It exists because a handler must never take the caller from its input: the input is
 * what the caller sent, so a handler that trusted it would let anyone claim to be
 * anyone. The authentication stage is the one writer, and it writes what it resolved.
 */
final class CallerUnderWay
{
    private ?Actor $actor = null;

    /**
     * Called by the authentication stage with the actor it resolved, before any later
     * stage runs.
     */
    public function is(Actor $actor): void
    {
        $this->actor = $actor;
    }

    /**
     * The caller of the dispatch now running, or null when authentication has not run,
     * which a handler must treat as knowing nothing rather than as the anonymous caller.
     */
    public function actor(): ?Actor
    {
        return $this->actor;
    }
}
