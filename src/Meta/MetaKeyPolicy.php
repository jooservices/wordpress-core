<?php

declare(strict_types=1);

namespace JOOservices\Core\Meta;

use JOOservices\Core\Capability\Contract\PolicyRequirement;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Identity\ActorResolver;
use JOOservices\Core\Identity\PolicyAuthority;

/**
 * Refuses a meta key WordPress marks as protected unless the actor holds the
 * policy the capability declares for it.
 *
 * The check happens before any read or write. An ordinary key does not ask who
 * the actor is: the capability's own policy already did, and asking again would
 * make a read depend on a second resolution the contract does not require.
 */
final readonly class MetaKeyPolicy
{
    public function __construct(
        private MetaReader $reader,
        private ActorResolver $actors,
        private PolicyAuthority $authority,
    ) {
    }

    /**
     * Lets the key through, or refuses it with joos.meta.protected. The refusal is
     * the capability's own: the pipeline has a single policy for the whole call and
     * cannot see which key was asked for.
     */
    public function assertAllowed(string $objectType, string $key): void
    {
        if (!$this->reader->isProtected($objectType, $key)) {
            return;
        }

        $requirement = new PolicyRequirement(MetaCapabilities::PROTECTED_KEY_POLICY);

        if ($this->authority->permits($this->actors->resolve(), $requirement)) {
            return;
        }

        throw new ProblemException('joos.meta.protected');
    }
}
