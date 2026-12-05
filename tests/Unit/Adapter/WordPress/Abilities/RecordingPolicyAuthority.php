<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Abilities;

use JOOservices\Core\Capability\Contract\PolicyRequirement;
use JOOservices\Core\Identity\Actor;
use JOOservices\Core\Identity\PolicyAuthority;

/**
 * A policy authority that permits only user 1, the administrator of these tests, and
 * remembers every question it was asked.
 */
final class RecordingPolicyAuthority implements PolicyAuthority
{
    /** @var list<array{actor: Actor, policy: string}> */
    public array $asked = [];

    public function permits(Actor $actor, PolicyRequirement $requirement): bool
    {
        $this->asked[] = ['actor' => $actor, 'policy' => $requirement->name];

        return $actor->id === 1;
    }
}
