<?php

declare(strict_types=1);

namespace JOOservices\Core\Roles;

use JOOservices\Core\Capability\Contract\CapabilityHandler;
use JOOservices\Core\Error\ProblemException;

/**
 * role.create@v1: define a new role.
 *
 * A slug that is taken is refused rather than merged into: the role may already be held
 * by users, and silently changing what it grants would change what they can do.
 */
final readonly class RoleCreateHandler implements CapabilityHandler
{
    public function __construct(private Roles $roles)
    {
    }

    public function handle(mixed $input): mixed
    {
        $members = RoleInput::members($input);
        $role = $this->roles->create(
            RoleInput::text($members, 'slug'),
            RoleInput::text($members, 'name'),
            RoleInput::capabilities($members) ?? [],
        );

        if ($role === null) {
            throw new ProblemException('joos.conflict');
        }

        return $role->toArray();
    }
}
