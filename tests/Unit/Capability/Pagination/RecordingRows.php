<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Pagination;

use JOOservices\Core\Capability\Pipeline\ExecutionStage;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;

/**
 * Answers a fixed page and records the input it was given, so a test can say what the
 * handler saw rather than what the caller sent.
 */
final class RecordingRows implements ExecutionStage
{
    /** @var list<array<mixed>> */
    public array $seen = [];

    /**
     * @param list<string> $items
     */
    public function __construct(private readonly array $items, private readonly ?string $next = null)
    {
    }

    public function process(PipelineContext $context): PipelineResponse
    {
        $this->seen[] = is_array($context->input) ? $context->input : [];

        return PipelineResponse::success(['items' => $this->items, 'next' => $this->next]);
    }
}
