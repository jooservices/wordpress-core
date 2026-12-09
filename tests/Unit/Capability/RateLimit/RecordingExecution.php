<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\RateLimit;

use JOOservices\Core\Capability\Pipeline\ExecutionStage;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;

/**
 * The execution the limit wraps: it answers what the test told it to and counts how
 * often it ran, so a refusal that let the operation through is a count that grew.
 */
final class RecordingExecution implements ExecutionStage
{
    public int $calls = 0;

    public function __construct(private readonly ?PipelineResponse $response = null)
    {
    }

    public function process(PipelineContext $context): ?PipelineResponse
    {
        ++$this->calls;

        return $this->response;
    }
}
