<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Pagination;

use JOOservices\Core\Capability\Pipeline\ExecutionStage;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;

/**
 * A list that can grow between two pages, which is the case an offset gets wrong.
 *
 * It reads the rows after the key it was given, in order, exactly as a database would
 * with a keyset query, so a row inserted before the position the walk has reached is
 * simply never seen again.
 */
final class InsertingList implements ExecutionStage
{
    /** @var list<string> */
    private array $rows;

    private bool $inserted = false;

    private ?string $pending = null;

    /**
     * @param list<string> $rows
     */
    public function __construct(array $rows)
    {
        $this->rows = $rows;
    }

    /**
     * Inserts a row in its sorted place, once, after the first page has been read.
     */
    public function insertAfterFirstPage(string $row): void
    {
        if ($this->inserted) {
            return;
        }

        $this->pending = $row;
    }

    public function process(PipelineContext $context): PipelineResponse
    {
        if ($this->pending !== null) {
            $this->rows[] = $this->pending;
            sort($this->rows);
            $this->pending = null;
            $this->inserted = true;
        }

        $input = is_array($context->input) ? $context->input : [];
        $after = $input['after'] ?? null;
        $limit = $input['limit'] ?? 2;
        $remaining = array_values(array_filter(
            $this->rows,
            static fn (string $row): bool => !is_string($after) || $row > $after,
        ));
        $page = array_slice($remaining, 0, is_int($limit) ? $limit : 2);
        $last = $page === [] ? null : $page[count($page) - 1];

        return PipelineResponse::success([
            'items' => $page,
            'next' => count($remaining) > count($page) ? $last : null,
        ]);
    }
}
