<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Registry;

use JOOservices\Core\Capability\Contract\CapabilityKey;
use RuntimeException;
use Throwable;

final class UnresolvableCapabilityHandlerException extends RuntimeException
{
    public function __construct(string $serviceId, CapabilityKey $key, ?Throwable $previous = null)
    {
        parent::__construct(
            sprintf(
                'Handler service "%s" for capability "%s" could not be resolved as a capability handler.',
                $serviceId,
                $key->toString(),
            ),
            0,
            $previous,
        );
    }
}
