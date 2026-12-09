<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Roles;

use JOOservices\Core\Persistence\Cache\CachePort;

/**
 * A cache that keeps what it was told, so a test can say an answer was stored and that
 * a write dropped it, rather than only that the next read differed.
 */
final class RecordingCachePort implements CachePort
{
    /** @var array<string, mixed> */
    public array $entries = [];

    /** @var list<string> the groups something asked to invalidate, in order */
    public array $invalidated = [];

    public function get(string $group, string $key): mixed
    {
        return $this->entries[$group . '|' . $key] ?? null;
    }

    public function set(string $group, string $key, mixed $value, int $ttl = 0): void
    {
        $this->entries[$group . '|' . $key] = $value;
    }

    public function delete(string $group, string $key): void
    {
        unset($this->entries[$group . '|' . $key]);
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
