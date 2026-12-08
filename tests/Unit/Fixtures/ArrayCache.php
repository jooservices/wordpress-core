<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Fixtures;

use JOOservices\Core\Persistence\Cache\CachePort;

/**
 * An in-memory CachePort for tests, which keeps a log of what was set, deleted
 * and invalidated so a test can assert the writes a repository sent.
 */
final class ArrayCache implements CachePort
{
    /** @var array<string, mixed> */
    public array $entries = [];

    /** @var list<string> */
    public array $log = [];

    /** @var array<string, int> */
    public array $ttls = [];

    public function get(string $group, string $key): mixed
    {
        return $this->entries[$group . '|' . $key] ?? null;
    }

    public function set(string $group, string $key, mixed $value, int $ttl = 0): void
    {
        $this->entries[$group . '|' . $key] = $value;
        $this->ttls[$group . '|' . $key] = $ttl;
        $this->log[] = 'set ' . $group . '|' . $key;
    }

    public function delete(string $group, string $key): void
    {
        unset($this->entries[$group . '|' . $key]);
        $this->log[] = 'delete ' . $group . '|' . $key;
    }

    public function invalidate(string $group): void
    {
        $prefix = $group . '|';

        foreach ($this->entries as $stored => $_) {
            if (str_starts_with($stored, $prefix)) {
                unset($this->entries[$stored], $this->ttls[$stored]);
            }
        }

        $this->log[] = 'invalidate ' . $group;
    }
}
