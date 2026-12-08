<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Persistence;

use JOOservices\Core\Persistence\Cache\CachePort;

/**
 * The CachePort over the WordPress object cache.
 *
 * The adapter carries the site in the key, resolved on every call, because on
 * multisite the object cache is shared between sites. The group is registered
 * global, which turns off WordPress's own per-blog key prefix, and the adapter
 * resolves the current blog id into the key instead, exactly as WpdbDatabase
 * resolves the table prefix on every call. A value written on one site can
 * therefore never be read on another.
 *
 * Group invalidation uses a generation counter because WordPress has no
 * reliable group flush: the real key embeds the group's generation, and
 * invalidating a group increments that generation, which orphans every entry of
 * the group at once.
 */
final class WordPressCachePort implements CachePort
{
    /** The reserved key inside each group that holds that group's generation. */
    private const GENERATION = ':joos:generation';

    public function get(string $group, string $key): mixed
    {
        $this->ensureGlobal($group);

        $found = false;
        $value = wp_cache_get($this->realKey($group, $key), $group, false, $found);

        return $found === true ? $value : null;
    }

    public function set(string $group, string $key, mixed $value, int $ttl = 0): void
    {
        $this->ensureGlobal($group);

        wp_cache_set($this->realKey($group, $key), $value, $group, $ttl);
    }

    public function delete(string $group, string $key): void
    {
        $this->ensureGlobal($group);

        wp_cache_delete($this->realKey($group, $key), $group);
    }

    public function invalidate(string $group): void
    {
        $this->ensureGlobal($group);

        wp_cache_set($this->generationKey($group), $this->generation($group) + 1, $group);
    }

    /**
     * The key under which an entry is stored: the current site, then the group's
     * generation, then the caller's key. The generation is read on every call, so
     * an entry written before the group was invalidated is never found again.
     */
    private function realKey(string $group, string $key): string
    {
        return get_current_blog_id() . ':' . $this->generation($group) . ':' . $key;
    }

    /**
     * The key under which the group's generation is stored, resolved on every
     * call so a switch of site never reads another site's generation.
     */
    private function generationKey(string $group): string
    {
        return get_current_blog_id() . self::GENERATION;
    }

    private function generation(string $group): int
    {
        $found = false;
        $value = wp_cache_get($this->generationKey($group), $group, false, $found);

        return is_int($value) ? $value : 0;
    }

    /**
     * The group is registered global so WordPress adds no second site prefix of its
     * own; the adapter's key already carries the site.
     */
    private function ensureGlobal(string $group): void
    {
        wp_cache_add_global_groups([$group]);
    }
}
