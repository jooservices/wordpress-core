<?php

declare(strict_types=1);

namespace JOOservices\Core\Kernel;

/**
 * Registers the runtime integrations supplied by the host platform.
 */
interface KernelBootRegistrar
{
    public function register(bool $containerCompiled): void;
}
