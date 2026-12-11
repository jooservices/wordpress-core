<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Fixtures;

/**
 * The roles and role holders the stand-in WordPress role functions answer from.
 */
final class RolesState
{
    /** @var array<string, array{name: string, capabilities: array<string, bool>}> roles by slug */
    public static array $roles = [];

    /** @var array<int, list<string>> the role slugs each user holds, by user id */
    public static array $members = [];

    /**
     * The capabilities each user holds in their own right, as WordPress keeps them on
     * the user beside the role names, by user id.
     *
     * @var array<int, array<string, bool>>
     */
    public static array $ownCapabilities = [];

    public static ?\WP_Roles $wpRoles = null;

    /**
     * The ids of the super administrators of a multisite network. WordPress grants them
     * every capability it does not refuse itself, through has_cap and not through any
     * map, which is why no map of theirs names what they may do.
     *
     * @var list<int>
     */
    public static array $superAdmins = [];

    /** A stand-in for a plugin hooking user_has_cap, or null when none does. */
    public static ?\Closure $capabilityFilter = null;

    /**
     * Capabilities WordPress itself refuses however the maps read them, as map_meta_cap
     * does for manage_links with the links manager off.
     *
     * @var list<string>
     */
    public static array $denied = [];

    /**
     * What WordPress hands the user_has_cap filter: the role capabilities and the user's
     * own together, with each role name among them as WordPress stores it.
     *
     * @return array<string, bool>
     */
    public static function effectiveFor(int $userId): array
    {
        $all = [];

        foreach (self::$members[$userId] ?? [] as $slug) {
            foreach (self::$roles[$slug]['capabilities'] ?? [] as $capability => $granted) {
                $all[(string) $capability] = (bool) $granted;
            }

            $all[$slug] = true;
        }

        foreach (self::$ownCapabilities[$userId] ?? [] as $capability => $granted) {
            $all[(string) $capability] = (bool) $granted;
        }

        return $all;
    }
}
