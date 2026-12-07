<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Rest;

use JOOservices\Core\Capability\Pipeline\AuditStage;
use JOOservices\Core\Capability\Pipeline\AuthenticationStage;
use JOOservices\Core\Capability\Pipeline\CapabilityDispatcher;
use JOOservices\Core\Capability\Pipeline\ExecutionStage;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;
use JOOservices\Core\Capability\Pipeline\PolicyStage;
use JOOservices\Core\Capability\Pipeline\ValidationStage;
use JOOservices\Core\Capability\Registry\CapabilityRegistry;

/**
 * A dispatcher whose stages are inert, for tests of the transport that only need one to hand
 * over. It keeps the production stages out of the processes these tests run in.
 */
final class StubbedDispatcher
{
    public static function over(CapabilityRegistry $registry): CapabilityDispatcher
    {
        return new CapabilityDispatcher(
            $registry,
            new class implements AuthenticationStage {
                public function process(PipelineContext $context): ?PipelineResponse
                {
                    return null;
                }
            },
            new class implements ValidationStage {
                public function process(PipelineContext $context): ?PipelineResponse
                {
                    return null;
                }
            },
            new class implements PolicyStage {
                public function process(PipelineContext $context): ?PipelineResponse
                {
                    return null;
                }
            },
            new class implements ExecutionStage {
                public function process(PipelineContext $context): PipelineResponse
                {
                    return PipelineResponse::success(null);
                }
            },
            new class implements AuditStage {
                public function record(PipelineContext $context, PipelineResponse $response, int $microseconds): void
                {
                }
            },
        );
    }
}
