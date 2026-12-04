<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Pipeline;

interface AuditStage
{
    public function record(PipelineContext $context, PipelineResponse $response): void;
}
