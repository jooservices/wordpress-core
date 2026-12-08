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

    public function effectiveFor(int $userId): ?array
    {
        $user = $this->user($userId);

        if ($user === null) {
            return null;
        }

        return $this->effective($user);
    }

    private function user(int $userId): ?WP_User
    {
        $user = \get_userdata($userId);

        return $user instanceof WP_User ? $user : null;
    }

    /**
     * The user's effective capabilities, each with the source that grants it.
     *
     * The three sources are told apart by where a capability appears. A capability in
     * the user's own map is theirs; otherwise one in a role's map is the role's; a
     * capability in neither but in the set the user_has_cap filter returned was added by
     * a filter. The set itself is what WordPress would answer, because it is the same
     * allcaps the filter is given, so no meta capability is reimplemented here.
     *
     * @return array<string, 'role'|'user'|'filter'>
     */
    private function effective(WP_User $user): array
    {
        $roles = array_values($user->roles);

        $roleCaps = [];
        foreach ($roles as $slug) {
            $role = \get_role((string) $slug);

            if ($role === null) {
                continue;
            }

            foreach ($role->capabilities as $capability => $granted) {
                if ($granted) {
                    $roleCaps[(string) $capability] = true;
                }
            }
        }

        // A user's own map holds what was granted on the user itself. The role names
        // are stored beside those grants, so they are left out: a role is not a
        // capability the user holds.
        $ownCaps = [];
        foreach ($user->caps as $capability => $granted) {
            if ($granted && !in_array((string) $capability, $roles, true)) {
                $ownCaps[(string) $capability] = true;
            }
        }

        // The set WordPress itself would answer: the allcaps a role and a user produce,
        // widened or narrowed by whatever hooks user_has_cap, with no one capability in
        // question because the read answers the whole set.
        $effective = \apply_filters('user_has_cap', $user->allcaps, [], [], $user);

        $sources = [];
        foreach (is_array($effective) ? $effective : [] as $capability => $granted) {
            $name = (string) $capability;

            if ($granted !== true || in_array($name, $roles, true)) {
                continue;
            }

            $sources[$name] = isset($ownCaps[$name]) ? 'user' : (isset($roleCaps[$name]) ? 'role' : 'filter');
        }

        ksort($sources);

        return $sources;
    }
}
