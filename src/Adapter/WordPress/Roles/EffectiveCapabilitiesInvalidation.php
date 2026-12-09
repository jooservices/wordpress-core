<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Roles;

use JOOservices\Core\Roles\EffectiveCapabilitiesCache;

/**
 * Drops the cached effective capabilities when WordPress itself changes who holds what.
 *
 * Core's own grant, revoke and role writes drop the cache where they happen, but they
 * are not the only writer: the users screen, WP-CLI's own user commands and every other
 * plugin change roles without asking Core. Without these hooks the cached answer would
 * stay wrong until something inside Core happened to change a capability, which on a
 * site that administers its users through WordPress could be never.
 *
 * The user events are not enough on their own. add_cap and remove_cap write a capability
 * straight into the roles option or into the user's own meta and fire no user event at
 * all, so those two stores are watched as well. They are watched by name, because an
 * unrelated option or meta write must not throw the whole group away.
 *
 * Every hook drops the whole group rather than one user, because a role change moves a
 * capability across a set of holders Core cannot enumerate.
 */
final readonly class EffectiveCapabilitiesInvalidation
{
    /**
     * The WordPress events that change what a user can do. profile_update is included
     * because a user's own capability map is saved with the profile.
     */
    private const EVENTS = [
        'set_user_role',
        'add_user_role',
        'remove_user_role',
        'profile_update',
        'user_register',
        'deleted_user',
    ];

    /** The meta and option writes that carry a capability, by the suffix of their key. */
    private const CAPABILITIES_KEY = 'capabilities';

    private const ROLES_KEY = 'user_roles';

    public function __construct(private EffectiveCapabilitiesCache $cache)
    {
    }

    public function listen(): void
    {
        foreach (self::EVENTS as $event) {
            // A low priority so the cache is dropped after whatever made the change has
            // finished writing it, and the next read recomputes from the new state.
            \add_action($event, [$this, 'forget'], 99);
        }

        // WP_User::add_cap and remove_cap write the user's own capability map as meta,
        // and a role's add_cap and remove_cap write the roles option. Both are prefixed
        // per site, so the name is matched by its ending rather than in full.
        foreach (['added_user_meta', 'updated_user_meta', 'deleted_user_meta'] as $event) {
            \add_action($event, [$this, 'forgetMeta'], 99, 3);
        }

        foreach (['added_option', 'updated_option', 'deleted_option'] as $event) {
            \add_action($event, [$this, 'forgetOption'], 99, 1);
        }
    }

    /**
     * Forget every cached answer. It takes no argument on purpose: each of these hooks
     * passes different ones, and the answer is the same for all of them.
     */
    public function forget(): void
    {
        $this->cache->invalidate();
    }

    /**
     * A meta write forgets the group only when the key is the one that holds a user's
     * own capabilities. Every other meta key on a user says nothing about what it may do.
     */
    public function forgetMeta(mixed $metaId, mixed $objectId, mixed $metaKey): void
    {
        unset($metaId, $objectId);

        if (self::isKey($metaKey, self::CAPABILITIES_KEY)) {
            $this->cache->invalidate();
        }
    }

    /**
     * An option write forgets the group only when the option is the one that holds the
     * roles of the site, which is what a role's own add_cap and remove_cap change.
     */
    public function forgetOption(mixed $option): void
    {
        if (self::isKey($option, self::ROLES_KEY)) {
            $this->cache->invalidate();
        }
    }

    /**
     * Whether a key is this one on this site. WordPress prefixes both the meta key and
     * the option with the table prefix, and on a multisite the prefix carries the blog,
     * so the name is matched by its ending.
     */
    private static function isKey(mixed $name, string $suffix): bool
    {
        return is_string($name) && str_ends_with($name, $suffix);
    }
}
