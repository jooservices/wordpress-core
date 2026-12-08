<?php

declare(strict_types=1);

/**
 * Stand-ins for the WordPress object cache functions the cache adapter calls. The
 * real behaviour, including per-site groups, is proved in the Integration suite.
 */

use JOOservices\Core\Tests\Unit\Fixtures\CacheProbe;

/**
 * @param-out bool $found
 */
function wp_cache_get(int|string $key, string $group = '', bool $force = false, ?bool &$found = null): mixed
{
    $stored = $group . '|' . $key;
    $expiresAt = CacheProbe::$expiresAt[$stored] ?? 0;
    $expired = $expiresAt > 0 && CacheProbe::$now >= $expiresAt;
    $found = array_key_exists($stored, CacheProbe::$store) && !$expired;

    return $found ? CacheProbe::$store[$stored] : false;
}

function wp_cache_set(int|string $key, mixed $data, string $group = '', int $expire = 0): bool
{
    $stored = $group . '|' . $key;
    CacheProbe::$store[$stored] = $data;
    CacheProbe::$expiry[$stored] = $expire;
    CacheProbe::$expiresAt[$stored] = $expire > 0 ? CacheProbe::$now + $expire : 0;

    return true;
}

function wp_cache_delete(int|string $key, string $group = ''): bool
{
    unset(CacheProbe::$store[$group . '|' . $key], CacheProbe::$expiry[$group . '|' . $key]);

    return true;
}

/**
 * @param string[] $groups
 */
function wp_cache_add_global_groups(array $groups): void
{
}

function get_current_blog_id(): int
{
    return CacheProbe::$blogId;
}
