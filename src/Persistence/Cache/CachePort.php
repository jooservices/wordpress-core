<?php

declare(strict_types=1);

namespace JOOservices\Core\Persistence\Cache;

/**
 * Where a repository keeps the rows it reads often, so a hot read does not reach
 * the database. Entries are whole rows; a miss is null, so a repository never
 * stores the absence of a row and a row it has just written is never hidden.
 */
interface CachePort
{
    /**
     * @return array<string, string|null>|null null on a miss
     */
    public function get(string $group, string $key): ?array;

    /**
     * @param array<string, string|null> $row
     * @param int $ttl seconds the entry may live; 0 keeps it until it is deleted or evicted
     */
    public function set(string $group, string $key, array $row, int $ttl = 0): void;

    public function delete(string $group, string $key): void;
}
