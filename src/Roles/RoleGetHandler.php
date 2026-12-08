<?php

declare(strict_types=1);

namespace JOOservices\Core\Roles;

use JOOservices\Core\Capability\Contract\CapabilityHandler;
use JOOservices\Core\Error\ProblemException;

/**
 * role.get@v1: answer one role with its capability map.
 */
final readonly class RoleGetHandler implements CapabilityHandler
{
    public function __construct(private Roles $roles)
    {
    }

    public function handle(mixed $input): mixed
    {
        $role = $this->roles->find(RoleInput::text(RoleInput::members($input), 'slug'));

        if ($role === null) {
            throw new ProblemException('joos.not_found');
        }

        return $role->toArray();
    }
}
