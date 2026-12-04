<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Registry;

use JOOservices\Core\Capability\Contract\CapabilityContract;
use JOOservices\Core\Capability\Contract\CapabilityKey;

final class CapabilityRegistry
{
    /** @var array<string, CapabilityContract> */
    private array $contracts = [];

    public function register(CapabilityContract $contract): void
    {
        $key = $contract->key->toString();

        if (isset($this->contracts[$key])) {
            throw new DuplicateCapabilityException($contract->key);
        }

        $this->contracts[$key] = $contract;
    }

    public function resolve(CapabilityKey $key): CapabilityContract
    {
        $versionedKey = $key->toString();

        if (!isset($this->contracts[$versionedKey])) {
            throw new UnknownCapabilityException($key);
        }

        return $this->contracts[$versionedKey];
    }
}
