<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Roles;

use JOOservices\Core\Roles\Capabilities;

/**
 * A site's role and user capabilities held in memory.
 *
 * It keeps the two stores apart exactly as WordPress does, and records every write it
 * was asked for, so a test can say that an operation which answered "already held" did
 * not quietly write anyway.
 *
 * A slug or a user id absent from its store is a target the site does not have, which is
 * how the port reports a missing role or user as null.
 */
final class InMemoryCapabilities implements Capabilities
{
    /** @var list<string> */
    public array $writes = [];

    /**
     * @param array<string, list<string>> $roles capabilities by role slug
     * @param array<int, list<string>> $users own capabilities by user id
     * @param array<int, array<string, 'role'|'user'|'filter'>> $effective effective capabilities by user id
     */
    public function __construct(
        public array $roles = [],
        public array $users = [],
        public array $effective = [],
    ) {
    }

    public function roleHas(string $slug, string $capability): ?bool
    {
        return array_key_exists($slug, $this->roles)
            ? in_array($capability, $this->roles[$slug], true)
            : null;
    }

    public function userHasOfTheirOwn(int $userId, string $capability): ?bool
    {
        return array_key_exists($userId, $this->users)
            ? in_array($capability, $this->users[$userId], true)
            : null;
    }

    /**
     * What the site would say the user holds in effect, as the test set it up.
     *
     * @return array<string, 'role'|'user'|'filter'>|null
     */
    public function effectiveFor(int $userId): ?array
    {
        return $this->effective[$userId] ?? null;
    }

    public function grantToRole(string $slug, string $capability): void
    {
        $this->writes[] = 'grant:role:' . $slug . ':' . $capability;
        $this->roles[$slug][] = $capability;
    }

    public function revokeFromRole(string $slug, string $capability): void
    {
        $this->writes[] = 'revoke:role:' . $slug . ':' . $capability;
        $this->roles[$slug] = array_values(
            array_filter($this->roles[$slug], static fn (string $held): bool => $held !== $capability),
        );
    }

    public function grantToUser(int $userId, string $capability): void
    {
        $this->writes[] = 'grant:user:' . $userId . ':' . $capability;
        $this->users[$userId][] = $capability;
    }

    public function revokeFromUser(int $userId, string $capability): void
    {
        $this->writes[] = 'revoke:user:' . $userId . ':' . $capability;
        $this->users[$userId] = array_values(
            array_filter($this->users[$userId], static fn (string $held): bool => $held !== $capability),
        );
    }
}
