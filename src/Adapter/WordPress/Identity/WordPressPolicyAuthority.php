<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Identity;

use JOOservices\Core\Capability\Contract\PolicyRequirement;
use JOOservices\Core\Identity\Actor;
use JOOservices\Core\Identity\PolicyAuthority;

/**
 * A policy name is a WordPress capability and WordPress answers for it, so roles, plugins that
 * add capabilities and the user_has_cap filter all keep working. The anonymous actor is user 0.
 */
final class WordPressPolicyAuthority implements PolicyAuthority
{
    public function permits(Actor $actor, PolicyRequirement $requirement): bool
    {
        return user_can($actor->id, $requirement->name);
    }
}
