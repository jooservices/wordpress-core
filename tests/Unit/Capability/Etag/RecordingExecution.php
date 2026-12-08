<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Etag;

use JOOservices\Core\Capability\Pipeline\ExecutionStage;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;

/**
 * Answers one fixed response and counts how many times it was asked, so a test can say
 * that a guarded write was not allowed to run.
 */
final class RecordingExecution implements ExecutionStage
{
    public int $calls = 0;

    public function __construct(private readonly PipelineResponse $response)
    {
    }

    public function process(PipelineContext $context): PipelineResponse
    {
        ++$this->calls;

        return $this->response;
    }
}
