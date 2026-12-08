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
 *
 * That counter is kept in an option, not in the cache. A persistent object cache
 * evicts one entry while its neighbours survive, so a counter held in the cache
 * could fall back to zero while entries written under a later generation were
 * still there, and a get would then answer a value the site had already
 * invalidated. An option cannot be evicted, is autoloaded into the request that
 * reads it, and is per site like every other option.
 */
final class WordPressCachePort implements CachePort
{
    /** The prefix of the option that holds a group's generation. */
    private const GENERATION = 'joos_cache_generation_';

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

        // Left autoloaded on purpose: it is read on every get of the group, so loading
        // it with the request's other options costs less than a query each time.
        \update_option($this->generationOption($group), $this->generation($group) + 1);
    }

    /**
     * The key under which an entry is stored: the current site, then the group's
     * generation, then the caller's key. The generation is read on every call, so
     * an entry written before the group was invalidated is never found again.
     */
    private function realKey(string $group, string $key): string
    {
        return \get_current_blog_id() . ':' . $this->generation($group) . ':' . $key;
    }

    /**
     * The option that holds the group's generation. Options are per site already,
     * so the name carries the group alone.
     */
    private function generationOption(string $group): string
    {
        return self::GENERATION . $group;
    }

    /**
     * The group's generation, zero before anything was ever invalidated. A stored
     * value that is not a whole number is read as zero rather than trusted: the
     * only thing it could do is build a key, and a key built from nonsense would
     * miss for ever.
     */
    private function generation(string $group): int
    {
        $stored = \get_option($this->generationOption($group), 0);

        return is_int($stored) ? $stored : (int) (is_numeric($stored) ? $stored : 0);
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
