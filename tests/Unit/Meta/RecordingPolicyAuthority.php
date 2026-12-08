<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Meta;

use JOOservices\Core\Capability\Contract\PolicyRequirement;
use JOOservices\Core\Identity\Actor;
use JOOservices\Core\Identity\PolicyAuthority;

/**
 * Records the policy it was asked about, so a test can see that a protected key
 * demands the policy the contract declares and no other.
 */
final class RecordingPolicyAuthority implements PolicyAuthority
{
    /** @var list<string> */
    public array $policies = [];

    /** @var list<int> */
    public array $actorIds = [];

    public function __construct(private readonly bool $allows)
    {
    }

    public function permits(Actor $actor, PolicyRequirement $requirement): bool
    {
        $this->policies[] = $requirement->name;
        $this->actorIds[] = $actor->id;

        return $this->allows;
    }
}
