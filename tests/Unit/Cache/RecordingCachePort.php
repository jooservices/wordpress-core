<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Cache;

use JOOservices\Core\Persistence\Cache\CachePort;

/**
 * Keeps what the handler asked to store or remove, so a test can say that nothing
 * was written and that a ttl reached the port.
 */
final class RecordingCachePort implements CachePort
{
    /** @var array<string, mixed> */
    public array $entries = [];

    /** @var list<array{0: string, 1: string, 2: mixed, 3: int}> */
    public array $writes = [];

    /** @var list<array{0: string, 1: string}> */
    public array $deletes = [];

    /** @var list<string> the groups the handler asked to invalidate, in order */
    public array $invalidated = [];

    public function get(string $group, string $key): mixed
    {
        return $this->entries[$group . '|' . $key] ?? null;
    }

    public function set(string $group, string $key, mixed $value, int $ttl = 0): void
    {
        $this->entries[$group . '|' . $key] = $value;
        $this->writes[] = [$group, $key, $value, $ttl];
    }

    public function delete(string $group, string $key): void
    {
        unset($this->entries[$group . '|' . $key]);
        $this->deletes[] = [$group, $key];
    }

    public function invalidate(string $group): void
    {
        $this->invalidated[] = $group;

        foreach (array_keys($this->entries) as $stored) {
            if (str_starts_with((string) $stored, $group . '|')) {
                unset($this->entries[$stored]);
            }
        }
    }
}
