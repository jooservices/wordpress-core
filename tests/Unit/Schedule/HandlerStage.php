<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Schedule;

use JOOservices\Core\Capability\Contract\CapabilityHandler;
use JOOservices\Core\Capability\Pipeline\ExecutionStage;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;

/**
 * Runs a handler as the execution stage, so a test can put the real paging in front of
 * the real list handler without a dispatcher or a schema.
 */
final readonly class HandlerStage implements ExecutionStage
{
    public function __construct(private CapabilityHandler $handler)
    {
    }

    public function process(PipelineContext $context): PipelineResponse
    {
        return PipelineResponse::success($this->handler->handle($context->input));
    }
}
