<?php

declare(strict_types=1);

namespace JOOservices\Core\Roles;

/**
 * Moves a capability on and off a role or a single user.
 *
 * A user's own capability is a different thing from the capabilities of the role they
 * hold: WordPress stores both, and granting one on a user leaves their role alone. The
 * port keeps the two apart for that reason, so a caller cannot change a whole role by
 * aiming at one person.
 */
interface Capabilities
{
    /**
     * Whether the role exists and already holds the capability, as the site stores it.
     * Null means the site has no such role.
     */
    public function roleHas(string $slug, string $capability): ?bool;

    /**
     * Whether the user exists and holds the capability in their own right, that is
     * without counting the capabilities their roles give them. Null means no such user.
     */
    public function userHasOfTheirOwn(int $userId, string $capability): ?bool;

    public function grantToRole(string $slug, string $capability): void;

    public function revokeFromRole(string $slug, string $capability): void;

    public function grantToUser(int $userId, string $capability): void;

    public function revokeFromUser(int $userId, string $capability): void;

    /**
     * The capabilities one user holds in effect, each with the source that grants it.
     *
     * A capability reaches a user through a role, through a grant on the user itself,
     * or through a filter WordPress applies after both, and a caller cannot tell the
     * three apart from outside. The answer keeps them apart; null means the site has
     * no such user.
     *
     * @return array<string, 'role'|'user'|'filter'>|null
     */
    public function effectiveFor(int $userId): ?array;
}
