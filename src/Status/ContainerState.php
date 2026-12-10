<?php

declare(strict_types=1);

namespace JOOservices\Core\Status;

/**
 * Whether the container this request is served by is the compiled one.
 *
 * It is a port because the answer is a fact of the boot that already happened, and a
 * reader that asked the kernel statically could not be tested against both answers.
 */
interface ContainerState
{
    public function isCompiled(): bool;
}
