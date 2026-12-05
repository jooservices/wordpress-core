<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Contract;

/**
 * A WordPress-independent operation invoked by a capability contract.
 */
interface CapabilityHandler
{
    public function handle(mixed $input): mixed;
}
