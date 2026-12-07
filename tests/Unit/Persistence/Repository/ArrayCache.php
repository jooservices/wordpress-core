<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Persistence\Repository;

use JOOservices\Core\Persistence\Cache\CachePort;

/**
 * An in-memory CachePort that keeps a log of what was set and deleted.
 */
final class ArrayCache implements CachePort
{
    /** @var array<string, array<string, string|null>> */
    public array $entries = [];

    /** @var list<string> */
    public array $log = [];

    /** @var array<string, int> */
    public array $ttls = [];

    public function get(string $group, string $key): ?array
    {
        return $this->entries[$group . '|' . $key] ?? null;
    }

    public function set(string $group, string $key, array $row, int $ttl = 0): void
    {
        $this->entries[$group . '|' . $key] = $row;
        $this->ttls[$group . '|' . $key] = $ttl;
        $this->log[] = 'set ' . $group . '|' . $key;
    }

    public function delete(string $group, string $key): void
    {
        unset($this->entries[$group . '|' . $key]);
        $this->log[] = 'delete ' . $group . '|' . $key;
    }
}
