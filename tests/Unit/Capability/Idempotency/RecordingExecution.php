<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Idempotency;

use JOOservices\Core\Capability\Pipeline\ExecutionStage;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;
use Throwable;

/**
 * The execution the idempotency stage wraps: it answers what the test told it to, or
 * throws what the test told it to, and counts how often it ran. A replay that answered
 * without the effect running again is a count of one.
 */
final class RecordingExecution implements ExecutionStage
{
    public int $calls = 0;

    public function __construct(
        private readonly ?PipelineResponse $response = null,
        private readonly ?Throwable $failure = null,
    ) {
    }

    public function process(PipelineContext $context): ?PipelineResponse
    {
        ++$this->calls;

        if ($this->failure !== null) {
            throw $this->failure;
        }

        return $this->response;
    }
}
