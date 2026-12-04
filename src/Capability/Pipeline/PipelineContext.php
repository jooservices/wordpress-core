<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Pipeline;

use JOOservices\Core\Capability\Contract\CapabilityContract;

final readonly class PipelineContext
{
    public function __construct(
        public CapabilityContract $capability,
        public mixed $input,
    ) {
    }
}
