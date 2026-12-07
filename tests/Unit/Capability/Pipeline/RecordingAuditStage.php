<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Pipeline;

use JOOservices\Core\Capability\Pipeline\AuditStage;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;
use Throwable;

final class RecordingAuditStage implements AuditStage
{
    public function __construct(
        private RecordingLog $calls,
        private ?Throwable $failure = null,
    ) {
    }

    public function record(PipelineContext $context, PipelineResponse $response, int $microseconds): void
    {
        $this->calls->append('audit');

        if ($this->failure !== null) {
            throw $this->failure;
        }
    }
}
