<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Pipeline;

/**
 * One link of the chain the dispatcher owns.
 *
 * Returning null passes the context to the next stage; returning a response
 * short-circuits the chain, and every later stage but audit is skipped. The
 * execution stage is the one that must answer: a chain in which every stage
 * returns null produced no result and is reported as joos.internal.
 */
interface PipelineStage
{
    public function process(PipelineContext $context): ?PipelineResponse;
}
