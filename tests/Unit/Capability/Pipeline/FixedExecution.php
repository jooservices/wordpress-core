<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Pipeline;

use JOOservices\Core\Capability\Pipeline\ExecutionStage;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;

final class FixedExecution implements ExecutionStage
{
    public int $runs = 0;

    public function __construct(private readonly ?PipelineResponse $response)
    {
    }

    public function process(PipelineContext $context): ?PipelineResponse
    {
        ++$this->runs;

        return $this->response;
    }
}
