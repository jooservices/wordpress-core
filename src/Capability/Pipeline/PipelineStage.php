<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Pipeline;

interface PipelineStage
{
    public function process(PipelineContext $context): ?PipelineResponse;
}
