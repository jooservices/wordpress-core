<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Registry;

use JOOservices\Core\Capability\Contract\CapabilityKey;

final class DuplicateCapabilityException extends RegistryException
{
    public const ERROR_CODE = 'joos.capability.duplicate';

    public function __construct(CapabilityKey $key)
    {
        parent::__construct(
            sprintf('Capability "%s" is already registered.', $key->toString()),
            self::ERROR_CODE,
        );
    }
}
