<?php

declare(strict_types=1);

namespace JOOservices\Core\Cache;

use JOOservices\Core\Capability\Contract\CapabilityHandler;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Persistence\Cache\CachePort;

/**
 * cache.delete@v1: remove one entry from an allowlisted group.
 *
 * A group outside the allowlist is refused with the same code a write uses, before
 * anything is removed, so the refusal never says whether the site holds that entry.
 * The port cannot report whether an entry was there, so removal is best effort: a
 * key the group does not hold answers the same as one that was removed.
 */
final readonly class CacheDeleteHandler implements CapabilityHandler
{
    public function __construct(
        private ExposedCacheGroups $exposed,
        private CachePort $cache,
    ) {
    }

    public function handle(mixed $input): mixed
    {
        // The schema guarantees both members, so anything else here means the capability
        // was dispatched without validation, which is a fault and not a refusal.
        if (!is_array($input)) {
            throw new ProblemException('joos.internal');
        }

        $group = $input['group'] ?? null;
        $key = $input['key'] ?? null;

        if (!is_string($group) || !is_string($key)) {
            throw new ProblemException('joos.internal');
        }

        if (!$this->exposed->allows($group)) {
            throw new ProblemException('joos.cache.not_exposed');
        }

        $this->cache->delete($group, $key);

        return ['group' => $group, 'key' => $key];
    }
}
