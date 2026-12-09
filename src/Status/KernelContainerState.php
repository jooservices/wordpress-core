<?php

declare(strict_types=1);

namespace JOOservices\Core\Status;

use JOOservices\Core\Kernel\Kernel;

/**
 * What the kernel recorded when it loaded the container for this request.
 */
final readonly class KernelContainerState implements ContainerState
{
    public function isCompiled(): bool
    {
        return Kernel::containerIsCompiled();
    }
}
