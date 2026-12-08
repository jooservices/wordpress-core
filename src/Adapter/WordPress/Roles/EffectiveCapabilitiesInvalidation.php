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
    }

    /**
     * Forget every cached answer. It takes no argument on purpose: each of these hooks
     * passes different ones, and the answer is the same for all of them.
     */
    public function forget(): void
    {
        $this->cache->invalidate();
    }
}
