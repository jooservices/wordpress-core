<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Roles;

use JOOservices\Core\Roles\Role;
use JOOservices\Core\Roles\Roles;

/**
 * A site's roles held in memory, keeping what the handler asked of it so a test can say
 * that nothing was moved or deleted.
 */
final class InMemoryRoles implements Roles
{
    /** @var list<string> */
    public array $calls = [];

    /**
     * @param array<string, Role> $roles
     * @param array<string, list<int>> $holders
     */
    public function __construct(public array $roles = [], public array $holders = [])
    {
    }

    public function find(string $slug): ?Role
    {
        return $this->roles[$slug] ?? null;
    }

    public function create(string $slug, string $name, array $capabilities): ?Role
    {
        $this->calls[] = 'create:' . $slug;

        if (isset($this->roles[$slug])) {
            return null;
        }

        return $this->roles[$slug] = new Role($slug, $name, $capabilities);
    }

    public function update(string $slug, ?string $name, ?array $capabilities): ?Role
    {
        $this->calls[] = 'update:' . $slug;
        $role = $this->roles[$slug] ?? null;

        if ($role === null) {
            return null;
        }

        return $this->roles[$slug] = new Role($slug, $name ?? $role->name, $capabilities ?? $role->capabilities);
    }

    public function delete(string $slug): void
    {
        $this->calls[] = 'delete:' . $slug;
        unset($this->roles[$slug]);
    }

    public function holders(string $slug): array
    {
        return $this->holders[$slug] ?? [];
    }

    public function reassign(array $users, string $from, string $to): int
    {
        $this->calls[] = 'reassign:' . $from . '>' . $to;
        $this->holders[$to] = [...($this->holders[$to] ?? []), ...$users];
        $this->holders[$from] = [];

        return count($users);
    }
}
