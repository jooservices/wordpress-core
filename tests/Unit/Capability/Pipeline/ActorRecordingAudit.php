<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Pipeline;

use JOOservices\Core\Capability\Pipeline\AuditStage;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;
use JOOservices\Core\Capability\Pipeline\ResolvedActors;

/**
 * Stands in for the audit stage JOOWP-107 will persist: it records the row it would write.
 */
final class ActorRecordingAudit implements AuditStage
{
    /** @var list<array{capability: string, actor: ?int, mechanism: ?string, code: ?string, requestId: string, microseconds: int}> */
    public array $rows = [];

    public function __construct(private readonly ResolvedActors $actors)
    {
    }

    public function record(PipelineContext $context, PipelineResponse $response, int $microseconds): void
    {
        $actor = $this->actors->actorFor($context);
        $this->rows[] = [
            'capability' => $context->capability->key->toString(),
            'actor' => $actor?->id,
            'mechanism' => $actor?->mechanism->value,
            'code' => $response->problemCode,
            'requestId' => $context->requestId,
            'microseconds' => $microseconds,
        ];
    }
}
