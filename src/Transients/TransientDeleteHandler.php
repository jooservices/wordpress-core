<?php

declare(strict_types=1);

namespace JOOservices\Core\Transients;

use JOOservices\Core\Capability\Contract\CapabilityHandler;
use JOOservices\Core\Error\ProblemException;

/**
 * transient.delete@v1: remove one allowlisted transient.
 *
 * A key outside the allowlist is refused with the same code a read or write uses,
 * before anything is removed, so the refusal never says whether the site holds that
 * transient. Removing one that is already gone succeeds rather than reports missing:
 * delete_transient answers false both for a transient that was not there and for a
 * removal the site refused, and telling those apart would mean reading the
 * _transient_* options the port must not touch.
 */
final readonly class TransientDeleteHandler implements CapabilityHandler
{
    public function __construct(
        private ExposedTransients $exposed,
        private TransientWriter $writer,
    ) {
    }

    public function handle(mixed $input): mixed
    {
        // The schema guarantees the key, so anything else here means the capability
        // was dispatched without validation, which is a fault and not a refusal.
        if (!is_array($input)) {
            throw new ProblemException('joos.internal');
        }

        $key = $input['key'] ?? null;

        if (!is_string($key)) {
            throw new ProblemException('joos.internal');
        }

        if (!$this->exposed->allows($key)) {
            throw new ProblemException('joos.setting.not_exposed');
        }

        $this->writer->delete($key);

        return ['key' => $key];
    }
}
