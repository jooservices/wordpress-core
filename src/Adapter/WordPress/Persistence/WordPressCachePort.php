<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Persistence;

use JOOservices\Core\Persistence\Cache\CachePort;

/**
 * The CachePort over the WordPress object cache, which is per request unless the
 * site runs a persistent backend, and per site on multisite for a non-global group.
 */
final class WordPressCachePort implements CachePort
{
    public function get(string $group, string $key): ?array
    {
        $found = false;
        $value = wp_cache_get($key, $group, false, $found);

        if ($found !== true || !is_array($value)) {
            return null;
        }

        $row = [];

        foreach ($value as $name => $column) {
            $row[(string) $name] = is_scalar($column) ? (string) $column : null;
        }

        return $row;
    }

    public function set(string $group, string $key, array $row, int $ttl = 0): void
    {
        wp_cache_set($key, $row, $group, $ttl);
    }

    public function delete(string $group, string $key): void
    {
        wp_cache_delete($key, $group);
    }
}
