<?php

declare(strict_types=1);

namespace JOOservices\Core\Persistence\Cache;

/**
 * The one door every capability and repository has to a cache, so an object
 * cache, or its absence, is a deployment choice rather than a code path in each
 * module.
 *
 * A value is any cacheable value, not only a row, so a repository keeps storing
 * whole rows while a capability caches whatever it reads. A miss is null, which
 * makes null the one value nobody stores: a caller that stores null would never
 * be able to tell it from the absence of the entry.
 */
interface CachePort
{
    /**
     * The value under a group and key, or null on a miss.
     */
    public function get(string $group, string $key): mixed;

    /**
     * @param int $ttl seconds the entry may live; 0 keeps it until it is deleted or evicted
     */
    public function set(string $group, string $key, mixed $value, int $ttl = 0): void;

    public function delete(string $group, string $key): void;

    /**
     * Forget every entry of a group at once. After this call a get on any key of
     * the group is a miss, whatever it answered before.
     */
    public function invalidate(string $group): void;
}
