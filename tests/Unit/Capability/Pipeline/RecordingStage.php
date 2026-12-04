<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Pipeline;

use JOOservices\Core\Capability\Pipeline\AuthenticationStage;
use JOOservices\Core\Capability\Pipeline\ExecutionStage;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;
use JOOservices\Core\Capability\Pipeline\PolicyStage;
use JOOservices\Core\Capability\Pipeline\ValidationStage;
use Throwable;

final class RecordingStage implements AuthenticationStage, ValidationStage, PolicyStage, ExecutionStage
{
    public function __construct(
        private string $name,
        private RecordingLog $calls,
        private ?PipelineResponse $response = null,
        private ?Throwable $failure = null,
    ) {
    }

    public function process(PipelineContext $context): ?PipelineResponse
    {
        $this->calls->append($this->name);

        if ($this->failure !== null) {
            throw $this->failure;
        }

        return $this->response;
    }
}
