<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Pagination;

use JOOservices\Core\Capability\Pipeline\ExecutionStage;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;

/**
 * Stands aside instead of answering, which the last stage of a chain may not do.
 */
final class SilentRows implements ExecutionStage
{
    public function process(PipelineContext $context): ?PipelineResponse
    {
        return null;
    }
}
