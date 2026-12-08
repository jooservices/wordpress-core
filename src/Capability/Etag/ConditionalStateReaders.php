<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Etag;

use JOOservices\Core\Capability\Contract\CapabilityKey;

/**
 * Which reader answers the current state of which capability.
 *
 * One reader for every capability would compare a write in one area against the state of
 * another, which is worse than no comparison at all: it would refuse a correct write and
 * accept a stale one. A reader therefore belongs to the capability whose state it reads,
 * and a capability with no reader is one whose preconditions Core cannot evaluate, which
 * the pipeline says out loud rather than passing over.
 */
final readonly class ConditionalStateReaders
{
    /** @var array<string, ConditionalStateReader> */
    private array $readers;

    /**
     * @param array<string, ConditionalStateReader> $readers by versioned capability key
     */
    public function __construct(array $readers = [])
    {
        $this->readers = $readers;
    }

    /**
     * The reader of one capability, or null when Core holds none for it.
     */
    public function of(CapabilityKey $key): ?ConditionalStateReader
    {
        return $this->readers[$key->toString()] ?? null;
    }
}
