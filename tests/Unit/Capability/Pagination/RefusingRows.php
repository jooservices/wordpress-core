<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Pagination;

use JOOservices\Core\Capability\Pipeline\ExecutionStage;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;

/**
 * Refuses, so a test can say the refusal reaches the caller unchanged.
 */
final class RefusingRows implements ExecutionStage
{
    public function process(PipelineContext $context): PipelineResponse
    {
        return PipelineResponse::refusal('joos.forbidden');
    }
}
