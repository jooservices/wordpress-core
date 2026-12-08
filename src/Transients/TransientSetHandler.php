<?php

declare(strict_types=1);

namespace JOOservices\Core\Transients;

use JOOservices\Core\Capability\Contract\CapabilityHandler;
use JOOservices\Core\Error\ProblemException;

/**
 * transient.set@v1: store one allowlisted transient for the lifetime the caller asks.
 *
 * The answer carries the value as it was sent and the lifetime it asked for. A
 * transient's lifetime is part of what is stored, so it is a field of the contract
 * rather than something the handler invents: settings never expire, and this is the
 * one operation whose write is incomplete without a lifetime.
 */
final readonly class TransientSetHandler implements CapabilityHandler
{
    public function __construct(
        private ExposedTransients $exposed,
        private TransientWriter $writer,
    ) {
    }

    public function handle(mixed $input): mixed
    {
        // The schema guarantees both members, so anything else here means the
        // capability was dispatched without validation, which is a fault and not a
        // refusal.
        if (!is_array($input) || !array_key_exists('value', $input)) {
            throw new ProblemException('joos.internal');
        }

        $key = $input['key'] ?? null;

        if (!is_string($key)) {
            throw new ProblemException('joos.internal');
        }

        $expiration = $input['expiration'] ?? null;

        if (!is_int($expiration) || $expiration < 0) {
            throw new ProblemException('joos.internal');
        }

        if (!$this->exposed->allows($key)) {
            throw new ProblemException('joos.setting.not_exposed');
        }

        $this->writer->write($key, $input['value'], $expiration);

        return [
            'key' => $key,
            'value' => $input['value'],
            'expiration' => $expiration,
        ];
    }
}
