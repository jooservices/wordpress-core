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

        // The WP_User is unpacked here and the rest of the work is done on plain
        // values. Three fixtures in this project declare their own WP_User, so a method
        // typed on the class compiles to a different shape depending on which one is
        // loaded, and the coverage of those shapes is merged into branches no test can
        // reach. Plain arrays have one shape everywhere.
        // A super administrator of a network holds every capability WordPress does not
        // refuse, through has_cap and not through any map, so no map of theirs names what
        // they may do. The names to ask about are then every capability the site defines.
        $candidates = \is_super_admin($user->ID) ? self::definedByTheSite() : [];

        return self::sourcesOf($user->roles, $user->caps, $user->allcaps, $user->ID, $candidates);
    }

    private function user(int $userId): ?WP_User
    {
        $user = \get_userdata($userId);

        return $user instanceof WP_User ? $user : null;
    }

    /**
     * The user's effective capabilities, each with the source that grants it.
     *
     * Two questions are answered here and they are not the same question. What a user
     * holds is read from the maps: a capability in the user's own map is theirs,
     * otherwise one in a role's map is the role's, and one in neither but in the set the
     * user_has_cap filter returned was added by a filter. Whether WordPress will act on
     * it is then asked of WordPress itself, once per candidate, because map_meta_cap
     * denies capabilities that sit in the map all the same: manage_links while the links
     * manager is off, unfiltered_upload without the constant that allows it, and
     * whatever a plugin denies in its own rules. Reporting the map alone would tell a
     * caller it may do something the next request refuses.
     *
     * @param list<string> $roles the role slugs the user holds
     * @param array<string, bool> $caps what was granted on the user itself
     * @param array<string, bool> $allcaps what a role and a user produce together
     * @param list<string> $candidates further names to ask WordPress about, for a user whose
     *                                 rights no map lists
     * @return array<string, 'role'|'user'|'filter'>
     */
    private static function sourcesOf(
        array $roles,
        array $caps,
        array $allcaps,
        int $userId,
        array $candidates,
    ): array {
        $roleCaps = self::fromRoles($roles);
        $ownCaps = self::ownOf($caps, $roles);

        // Every name that could be a capability of this user: what a role and the user
        // produce together, plus whatever hooks user_has_cap adds to that map. The map a
        // filter answers with no capability in question is not the answer, only a list of
        // names to ask about: a filter may grant a capability only when it is the one
        // being checked, and such a grant is held even though this map says false.
        $filtered = \apply_filters('user_has_cap', $allcaps, [], [], \get_userdata($userId));
        // Merged by value, not by key: two lists added with + would keep the first one's
        // entries and drop every name of the second that shares an index with it.
        $names = array_merge(
            array_keys($allcaps),
            array_keys(is_array($filtered) ? $filtered : []),
            $candidates,
        );
        $sources = [];

        foreach (array_unique($names) as $capability) {
            $name = (string) $capability;

            // user_can is the decision, every time: it runs the same filters and
            // map_meta_cap WordPress runs when it asks whether this user may do this.
            if (in_array($name, $roles, true) || !\user_can($userId, $name)) {
                continue;
            }

            $sources[$name] = isset($ownCaps[$name]) ? 'user' : (isset($roleCaps[$name]) ? 'role' : 'filter');
        }

        ksort($sources);

        return $sources;
    }

    /**
     * Every capability any role of this site defines, which is every name WordPress could be
     * asked about for a user it grants everything to.
     *
     * @return list<string>
     */
    private static function definedByTheSite(): array
    {
        $names = [];

        foreach (\wp_roles()->roles as $role) {
            foreach (array_keys($role['capabilities']) as $capability) {
                $names[] = (string) $capability;
            }
        }

        return $names;
    }

    /**
     * What the roles grant. A role the site no longer defines contributes nothing.
     *
     * @param list<string> $roles
     * @return array<string, true>
     */
    private static function fromRoles(array $roles): array
    {
        $granted = [];

        foreach ($roles as $slug) {
            $role = \get_role((string) $slug);

            foreach ($role === null ? [] : $role->capabilities as $capability => $allowed) {
                if ($allowed) {
                    $granted[(string) $capability] = true;
                }
            }
        }

        return $granted;
    }

    /**
     * What was granted on the user itself. WordPress keeps the user's role names in the
     * same map, so they are left out: a role is not a capability the user holds.
     *
     * @param array<string, bool> $caps
     * @param list<string> $roles
     * @return array<string, true>
     */
    private static function ownOf(array $caps, array $roles): array
    {
        $own = [];

        foreach ($caps as $capability => $granted) {
            if ($granted && !in_array((string) $capability, $roles, true)) {
                $own[(string) $capability] = true;
            }
        }

        return $own;
    }
}
