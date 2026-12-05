<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Pipeline;

/**
 * Records audit data in memory until JOOWP-107 replaces this stage with persistence.
 */
final class RecordingAuditStage implements AuditStage
{
    /** @var list<array{context: PipelineContext, response: PipelineResponse}> */
    private array $records = [];

    public function record(PipelineContext $context, PipelineResponse $response): void
    {
        $this->records[] = ['context' => $context, 'response' => $response];
    }

    /** @return list<array{context: PipelineContext, response: PipelineResponse}> */
    public function records(): array
    {
        return $this->records;
    }
}
