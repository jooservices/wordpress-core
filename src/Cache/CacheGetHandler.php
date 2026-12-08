<?php

declare(strict_types=1);

namespace JOOservices\Core\Cache;

use JOOservices\Core\Audit\Redactor;
use JOOservices\Core\Capability\Contract\CapabilityHandler;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Persistence\Cache\CachePort;

/**
 * cache.get@v1: answer one entry of an allowlisted group.
 *
 * The input has already been validated against the capability's schema, so the
 * group and key are strings by the time this runs; what is left to decide is
 * whether Core answers for that group at all. A miss is null by construction of
 * the port, which is how an absent entry and an expired one are both reported as
 * absent rather than as an error.
 */
final readonly class CacheGetHandler implements CapabilityHandler
{
    public function __construct(
        private ExposedCacheGroups $exposed,
        private CachePort $cache,
        private Redactor $redactor,
    ) {
    }

    public function handle(mixed $input): mixed
    {
        // The schema guarantees the shape, so a group or key that is not a string here
        // means the capability was dispatched without validation: refusing is the only
        // honest answer, since reading a key named by unknown data is exactly what the
        // allowlist exists to prevent.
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

        // The value is redacted on the way out as well as on the way into the audit
        // row: the answer is the one copy of a value that ends up in logs and bug
        // reports. A miss stays null, which the caller reads as the absence of the entry.
        return [
            'group' => $group,
            'key' => $key,
            'value' => $this->redactor->redact($this->cache->get($group, $key), $key),
        ];
    }
}
