<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Pipeline;

/**
 * The record of one dispatch, written after the chain has finished.
 *
 * The elapsed time is given rather than measured here, because only the pipeline knows
 * where the attempt began: a stage that measured from its own call would time itself.
 */
interface AuditStage
{
    public function record(PipelineContext $context, PipelineResponse $response, int $microseconds): void;
}
