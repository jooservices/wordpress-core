<?php

declare(strict_types=1);

namespace JOOservices\Core\Identity;

use JOOservices\Core\Capability\Contract\PolicyRequirement;

/**
 * The one place that knows whether an actor holds a named policy. Core never decides this
 * itself: the implementation asks the system that owns the answer, which is WordPress.
 */
interface PolicyAuthority
{
    public function permits(Actor $actor, PolicyRequirement $requirement): bool;
}
