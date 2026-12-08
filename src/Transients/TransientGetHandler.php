<?php

declare(strict_types=1);

namespace JOOservices\Core\Transients;

use JOOservices\Core\Capability\Contract\CapabilityHandler;
use JOOservices\Core\Error\ProblemException;

/**
 * transient.get@v1: answer one allowlisted transient.
 *
 * The input has already been validated against the capability's schema, so the key
 * is a string by the time this runs; what is left to decide is whether Core answers
 * for that key at all. The value passes through untouched: a transient is a cache a
 * caller writes to be read back, so the read answers what get_transient answered,
 * which is false for a transient that is absent or whose lifetime has passed.
 */
final readonly class TransientGetHandler implements CapabilityHandler
{
    public function __construct(
        private ExposedTransients $exposed,
        private TransientReader $reader,
    ) {
    }

    public function handle(mixed $input): mixed
    {
        $key = is_array($input) ? ($input['key'] ?? null) : null;

        // The schema guarantees the shape, so a key that is not a string here means
        // the capability was dispatched without validation: refusing is the only
        // honest answer, since reading a transient named by unknown data is exactly
        // what the allowlist exists to prevent.
        if (!is_string($key)) {
            throw new ProblemException('joos.internal');
        }

        if (!$this->exposed->allows($key)) {
            throw new ProblemException('joos.setting.not_exposed');
        }

        return ['key' => $key, 'value' => $this->reader->read($key)];
    }
}
