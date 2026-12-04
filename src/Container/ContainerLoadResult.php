<?php

declare(strict_types=1);

namespace JOOservices\Core\Container;

use Psr\Container\ContainerInterface;

/**
 * The container selected for this request and whether it came from the build.
 */
final readonly class ContainerLoadResult
{
    public function __construct(
        public ContainerInterface $container,
        public bool $compiled,
    ) {
    }
}
