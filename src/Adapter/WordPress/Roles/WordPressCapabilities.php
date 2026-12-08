<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Roles;

use JOOservices\Core\Roles\Capabilities;
use WP_User;

/**
 * The Capabilities port over the WordPress role and user functions.
 *
 * A role's capabilities and a user's own capabilities are separate stores in WordPress,
 * and this keeps them separate: WP_Role::add_cap changes the role for everyone who holds
 * it, WP_User::add_cap changes that one person. Neither is ever written with SQL.
 */
final readonly class WordPressCapabilities implements Capabilities
{
    public function roleHas(string $slug, string $capability): ?bool
    {
        $role = \get_role($slug);

        return $role === null ? null : $role->has_cap($capability);
    }

    public function userHasOfTheirOwn(int $userId, string $capability): ?bool
    {
        $user = $this->user($userId);

        if ($user === null) {
            return null;
        }

        // The user's own capabilities only: what their roles give them is not theirs to
        // revoke, and counting it would report a change that cannot be made here.
        return ($user->caps[$capability] ?? false) === true;
    }

    public function grantToRole(string $slug, string $capability): void
    {
        \get_role($slug)?->add_cap($capability);
    }

    public function revokeFromRole(string $slug, string $capability): void
    {
        \get_role($slug)?->remove_cap($capability);
    }

    public function grantToUser(int $userId, string $capability): void
    {
        $this->user($userId)?->add_cap($capability);
    }

    public function revokeFromUser(int $userId, string $capability): void
    {
        $this->user($userId)?->remove_cap($capability);
    }

    private function user(int $userId): ?WP_User
    {
        $user = \get_userdata($userId);

        return $user instanceof WP_User ? $user : null;
    }
}
