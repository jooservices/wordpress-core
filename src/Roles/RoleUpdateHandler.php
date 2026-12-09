<?php

declare(strict_types=1);

namespace JOOservices\Core\Roles;

use JOOservices\Core\Capability\Contract\CapabilityHandler;
use JOOservices\Core\Error\ProblemException;

/**
 * role.update@v1: rename a role, replace its capability map, or both.
 *
 * The slug names the role and is never changed: users hold the role by that slug, so a
 * new one would be a different role and strand them.
 */
final readonly class RoleUpdateHandler implements CapabilityHandler
{
    public function __construct(
        private Roles $roles,
        private EffectiveCapabilitiesCache $cache,
    ) {
    }

    public function handle(mixed $input): mixed
    {
        $members = RoleInput::members($input);
        $role = $this->roles->update(
            RoleInput::text($members, 'slug'),
            RoleInput::optionalText($members, 'name'),
            RoleInput::capabilities($members),
        );

        if ($role === null) {
            throw new ProblemException('joos.not_found');
        }

        // A role whose capabilities changed changes every user who holds it, so the
        // cached effective answer is stale however many holders there are.
        $this->cache->invalidate();

        return $role->toArray();
    }
}
