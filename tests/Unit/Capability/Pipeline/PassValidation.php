<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Pipeline;

use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;
use JOOservices\Core\Capability\Pipeline\ValidationStage;

final class PassValidation implements ValidationStage
{
    public function process(PipelineContext $context): ?PipelineResponse
    {
        return null;
    }
}
