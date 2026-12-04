<?php

declare(strict_types=1);

namespace JOOservices\Core\Container;

/**
 * A service argument that refers to another service in the compiled container.
 */
final readonly class ServiceReference
{
    public function __construct(
        public string $id,
    ) {
    }
}
