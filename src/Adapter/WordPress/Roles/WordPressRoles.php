<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Roles;

use JOOservices\Core\Roles\Role;
use JOOservices\Core\Roles\Roles;

/**
 * Keeps the roles of the site that is current now, through the WordPress role and user
 * functions and never through SQL.
 *
 * WordPress stores every role in one option and has no call that renames one, so a new
 * display name is written into that option through the WP_Roles object, which is the
 * state add_cap and remove_cap already change. Removing and adding the role instead would
 * reset the site's default role as a side effect.
 */
final readonly class WordPressRoles implements Roles
{
    public function find(string $slug): ?Role
    {
        $role = \get_role($slug);

        if ($role === null) {
            return null;
        }

        return $this->describe($slug, $role->capabilities);
    }

    public function create(string $slug, string $name, array $capabilities): ?Role
    {
        // add_role answers null for a slug that exists, and never overwrites it.
        if (\add_role($slug, $name, $capabilities) === null) {
            return null;
        }

        return $this->find($slug);
    }

    public function update(string $slug, ?string $name, ?array $capabilities): ?Role
    {
        $role = \get_role($slug);

        if ($role === null) {
            return null;
        }

        if ($capabilities !== null) {
            foreach (array_keys($role->capabilities) as $held) {
                if (!array_key_exists((string) $held, $capabilities)) {
                    $role->remove_cap((string) $held);
                }
            }

            foreach ($capabilities as $capability => $granted) {
                $role->add_cap($capability, $granted);
            }
        }

        if ($name !== null) {
            $roles = \wp_roles();
            $roles->roles[$slug]['name'] = $name;
            $roles->role_names[$slug] = $name;
            \update_option($roles->role_key, $roles->roles);
        }

        return $this->find($slug);
    }

    public function delete(string $slug): void
    {
        \remove_role($slug);
    }

    public function holders(string $slug): array
    {
        $ids = [];

        foreach (\get_users(['role' => $slug, 'fields' => 'ID']) as $id) {
            $ids[] = (int) $id;
        }

        return $ids;
    }

    public function reassign(array $users, string $from, string $to): int
    {
        $moved = 0;

        foreach ($users as $id) {
            $user = \get_userdata($id);

            // A user removed since the list was read has nothing left to move.
            if ($user === false) {
                continue;
            }

            $user->remove_role($from);
            $user->add_role($to);
            ++$moved;
        }

        return $moved;
    }

    /**
     * @param array<string, bool> $capabilities
     */
    private function describe(string $slug, array $capabilities): Role
    {
        $names = \wp_roles()->get_names();

        $map = array_map(static fn (mixed $granted): bool => (bool) $granted, $capabilities);

        return new Role($slug, $names[$slug] ?? $slug, $map);
    }
}
