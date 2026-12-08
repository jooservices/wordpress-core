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
    $found = array_key_exists($group . '|' . $key, CacheProbe::$store);

    return $found ? CacheProbe::$store[$group . '|' . $key] : false;
}

function wp_cache_set(int|string $key, mixed $data, string $group = '', int $expire = 0): bool
{
    CacheProbe::$store[$group . '|' . $key] = $data;
    CacheProbe::$expiry[$group . '|' . $key] = $expire;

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
