<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Pipeline;

/**
 * Keeps the audit records of this request in memory.
 *
 * JOOWP-107 replaces this with persistence; what it will write is already what this
 * observes, so the stage that stores is a change of destination and not of content.
 */
final class RecordingAuditStage implements AuditStage
{
    /** @var list<AuditRecord> */
    private array $records = [];

    public function __construct(private readonly ResolvedActors $actors)
    {
    }

    public function record(PipelineContext $context, PipelineResponse $response, int $microseconds): void
    {
        $this->records[] = new AuditRecord(
            $context->requestId,
            $context->capability->key->toString(),
            $this->actors->actorFor($context),
            $response->problemCode,
            $microseconds,
        );
    }

    /** @return list<AuditRecord> */
    public function records(): array
    {
        return $this->records;
    }
}
