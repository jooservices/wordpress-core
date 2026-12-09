<?php

declare(strict_types=1);

namespace JOOservices\Core\Roles;

use JOOservices\Core\Capability\Contract\CapabilityHandler;
use JOOservices\Core\Error\FieldError;
use JOOservices\Core\Error\ProblemException;

/**
 * role.delete@v1: remove a role, moving its users first when the caller asks.
 *
 * A role that users hold is not deleted on a bare request: those users would be left
 * with a role the site no longer defines, and so with no capabilities. The caller must
 * name the role to move them to, and the answer says how many were moved. Everything
 * that can be refused is checked before the first user is touched, so a refusal never
 * leaves the site half moved.
 *
 * The administrator role is never deleted. WordPress has no way back from that: there
 * would be nobody left who could create it again, from the admin screens or from this
 * capability, and a framework that can brick a site on one request is a liability
 * whatever the caller asked for.
 */
final readonly class RoleDeleteHandler implements CapabilityHandler
{
    /**
     * The role WordPress itself depends on. Removing it leaves no one who can administer
     * the site, including no one who could put it back.
     */
    private const PROTECTED = 'administrator';

    public function __construct(
        private Roles $roles,
        private EffectiveCapabilitiesCache $cache,
    ) {
    }

    public function handle(mixed $input): mixed
    {
        $members = RoleInput::members($input);
        $slug = RoleInput::text($members, 'slug');
        $target = RoleInput::optionalText($members, 'reassign_to');

        if ($slug === self::PROTECTED) {
            throw new ProblemException('joos.role.protected');
        }

        if ($this->roles->find($slug) === null) {
            throw new ProblemException('joos.not_found');
        }

        $holders = $this->roles->holders($slug);

        if ($holders !== [] && $target === null) {
            throw new ProblemException('joos.conflict');
        }

        $moved = 0;

        if ($target !== null) {
            $this->requireDestination($slug, $target);
            $moved = $holders === [] ? 0 : $this->roles->reassign($holders, $slug, $target);
        }

        $this->roles->delete($slug);

        // The removed role no longer grants its capabilities, and any holder that was
        // moved gained the destination's, so every cached effective answer is stale.
        $this->cache->invalidate();

        return ['slug' => $slug, 'deleted' => true, 'reassigned' => $moved, 'reassigned_to' => $target];
    }

    /**
     * A destination that is the role being deleted or does not exist is a refusal of the
     * input, not a quiet drop: the users would otherwise end up with no role at all.
     */
    private function requireDestination(string $slug, string $target): void
    {
        if ($target === $slug) {
            throw ProblemException::validation([
                new FieldError('/reassign_to', 'invalid', 'The users cannot move to the role being deleted.'),
            ]);
        }

        if ($this->roles->find($target) === null) {
            throw ProblemException::validation([
                new FieldError('/reassign_to', 'invalid', 'The role to reassign to does not exist.'),
            ]);
        }
    }
}
