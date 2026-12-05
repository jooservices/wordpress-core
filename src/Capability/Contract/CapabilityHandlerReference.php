<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Contract;

use InvalidArgumentException;

/**
 * A serializable container service id for a capability handler.
 */
final readonly class CapabilityHandlerReference
{
    public string $serviceId;

    public function __construct(string $serviceId)
    {
        if ($serviceId === '' || trim($serviceId) !== $serviceId) {
            throw new InvalidArgumentException('Capability handler service ids must be non-empty and trimmed.');
        }

        $this->serviceId = $serviceId;
    }
}
