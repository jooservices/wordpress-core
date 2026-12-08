<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Etag;

use JOOservices\Core\Capability\Pipeline\ExecutionStage;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;

/**
 * An execution stage that stands aside, so a test can prove that nothing is reported as
 * a successful empty answer.
 */
final class SilentExecution implements ExecutionStage
{
    public function process(PipelineContext $context): ?PipelineResponse
    {
        return null;
    }
}
