<?php

declare(strict_types=1);

namespace JOOservices\Core\Cache;

use JOOservices\Core\Audit\Redactor;
use JOOservices\Core\Capability\Contract\CapabilityHandler;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Persistence\Cache\CachePort;

/**
 * cache.set@v1: store one entry in an allowlisted group.
 *
 * The answer carries the value as it was stored, put through the redactor first: a
 * caller that just wrote a credential does not need it read back, and the answer is
 * copied into logs and bug reports where the audit row's own redaction would not help.
 */
final readonly class CacheSetHandler implements CapabilityHandler
{
    public function __construct(
        private ExposedCacheGroups $exposed,
        private CachePort $cache,
        private Redactor $redactor,
    ) {
    }

    public function handle(mixed $input): mixed
    {
        // The schema guarantees both members, so anything else here means the capability
        // was dispatched without validation, which is a fault and not a refusal.
        if (!is_array($input) || !array_key_exists('value', $input)) {
            throw new ProblemException('joos.internal');
        }

        $group = $input['group'] ?? null;
        $key = $input['key'] ?? null;
        $ttl = $input['ttl'] ?? 0;

        if (!is_string($group) || !is_string($key) || !is_int($ttl) || $ttl < 0) {
            throw new ProblemException('joos.internal');
        }

        if (!$this->exposed->allows($group)) {
            throw new ProblemException('joos.cache.not_exposed');
        }

        $this->cache->set($group, $key, $input['value'], $ttl);

        return [
            'group' => $group,
            'key' => $key,
            'value' => $this->redactor->redact($input['value'], $key),
        ];
    }
}
