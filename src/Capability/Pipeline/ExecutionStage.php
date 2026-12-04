<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Pipeline;

/**
 * The stage that performs the capability and must return its response: it is the
 * last link, so returning null there leaves the chain with no result.
 */
interface ExecutionStage extends PipelineStage
{
}
