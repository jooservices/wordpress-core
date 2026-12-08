<?php

declare(strict_types=1);

use JOOservices\Core\Tests\Unit\Fixtures\RolesState;

/**
 * Stands in for the WordPress role and user functions the roles adapter calls, backed by
 * RolesState. The real behaviour is
 * proved in the Integration suite.
 */

require_once __DIR__ . '/options.php';

if (!class_exists('WP_Role')) {
    class WP_Role
    {
        /** @param array<string, bool> $capabilities */
        public function __construct(public string $name, public array $capabilities)
        {
        }

        public function add_cap(string $cap, bool $grant = true): void
        {
            RolesState::$roles[$this->name]['capabilities'][$cap] = $grant;
            $this->capabilities[$cap] = $grant;
        }

        public function remove_cap(string $cap): void
        {
            unset(RolesState::$roles[$this->name]['capabilities'][$cap], $this->capabilities[$cap]);
        }

        public function has_cap(string $cap): bool
        {
            return ($this->capabilities[$cap] ?? false) === true;
        }
    }

    class WP_Roles
    {
        public string $role_key = 'wp_user_roles';

        /** @var array<string, array{name: string, capabilities: array<string, bool>}> */
        public array $roles = [];

        /** @var array<string, string> */
        public array $role_names = [];

        public function __construct()
        {
            $this->roles = RolesState::$roles;

            foreach ($this->roles as $slug => $role) {
                $this->role_names[$slug] = $role['name'];
            }
        }

        /** @return array<string, string> */
        public function get_names(): array
        {
            return $this->role_names;
        }
    }

    class WP_User
    {
        /** @var array<string, bool> the capabilities the user holds in their own right */
        public array $caps;

        public function __construct(public int $ID)
        {
            $this->caps = RolesState::$ownCapabilities[$this->ID] ?? [];
        }

        public function add_cap(string $cap, bool $grant = true): void
        {
            RolesState::$ownCapabilities[$this->ID][$cap] = $grant;
            $this->caps[$cap] = $grant;
        }

        public function remove_cap(string $cap): void
        {
            unset(RolesState::$ownCapabilities[$this->ID][$cap], $this->caps[$cap]);
        }

        public function remove_role(string $role): void
        {
            $members = RolesState::$members[$this->ID] ?? [];
            RolesState::$members[$this->ID] = array_values(array_diff($members, [$role]));
        }

        public function add_role(string $role): void
        {
            $members = RolesState::$members[$this->ID] ?? [];
            RolesState::$members[$this->ID] = array_values(array_unique([...$members, $role]));
        }
    }
}

function wp_roles(): WP_Roles
{
    RolesState::$wpRoles ??= new WP_Roles();

    return RolesState::$wpRoles;
}

function get_role(string $role): ?WP_Role
{
    return isset(RolesState::$roles[$role]) ? new WP_Role($role, RolesState::$roles[$role]['capabilities']) : null;
}

/** @param array<string, bool> $capabilities */
function add_role(string $role, string $display_name, array $capabilities = []): ?WP_Role
{
    if (isset(RolesState::$roles[$role])) {
        return null;
    }

    RolesState::$roles[$role] = ['name' => $display_name, 'capabilities' => $capabilities];
    RolesState::$wpRoles = null;

    return new WP_Role($role, $capabilities);
}

function remove_role(string $role): void
{
    unset(RolesState::$roles[$role]);
}

/**
 * @param array<string, mixed> $args
 * @return list<string>
 */
function get_users(array $args = []): array
{
    $ids = [];

    foreach (RolesState::$members as $id => $roles) {
        if (in_array($args['role'] ?? '', $roles, true)) {
            $ids[] = (string) $id;
        }
    }

    return $ids;
}

function get_userdata(int $id): WP_User|false
{
    return array_key_exists($id, RolesState::$members) ? new WP_User($id) : false;
}
