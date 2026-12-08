<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Pagination;

use InvalidArgumentException;

/**
 * A list capability's declaration that it answers one page at a time.
 *
 * The declaration sits on the contract, so the pipeline, the generated description and
 * the client all learn about paging from the same place and a list operation writes no
 * paging code of its own. A capability that does not declare this answers whole.
 */
final readonly class Pagination
{
    public function __construct(
        public int $defaultSize = 50,
        public int $maximumSize = 200,
    ) {
        if ($defaultSize < 1 || $maximumSize < $defaultSize) {
            throw new InvalidArgumentException(
                'A page size must be at least one, and the maximum cannot be below the default.',
            );
        }
    }

    /**
     * The size to use for a request that asked for one, bounded by the maximum. A caller
     * that asks for more than the maximum gets the maximum rather than a refusal: the
     * number is a request, and refusing it would make a client guess the limit.
     */
    public function size(?int $requested): int
    {
        if ($requested === null || $requested < 1) {
            return $this->defaultSize;
        }

        return min($requested, $this->maximumSize);
    }
}
