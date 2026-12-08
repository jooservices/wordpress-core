<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Pagination;

use JOOservices\Core\Capability\Pipeline\ExecutionStage;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;

/**
 * Answers a body with no next member, so a test can say it is left as it is.
 */
final readonly class PlainBody implements ExecutionStage
{
    /**
     * @param array<string, mixed> $body
     */
    public function __construct(private array $body)
    {
    }

    public function process(PipelineContext $context): PipelineResponse
    {
        return PipelineResponse::success($this->body);
    }
}
