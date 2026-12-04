<?php

declare(strict_types=1);

namespace JOOservices\Core\Container;

use Psr\Container\NotFoundExceptionInterface;
use RuntimeException;

/**
 * Thrown when a container is asked for a service id it does not define.
 */
final class NotFoundException extends RuntimeException implements NotFoundExceptionInterface
{
    public static function for(string $id): self
    {
        return new self(sprintf('No service "%s" is defined.', $id));
    }
}
