<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Pagination;

use JOOservices\Core\Error\ProblemException;

/**
 * What the paging layer handed a list handler: the position to start after and how many
 * rows the page may hold.
 *
 * Every list handler reads the same two members the same way, and a missing or mistyped
 * one means the handler ran without the paging layer. Refusing is then the only honest
 * answer, because inventing a start or a size would silently skip or repeat rows. It is
 * written once here so no handler carries its own copy of that rule.
 */
final readonly class PageRequest
{
    /**
     * @param array<mixed> $members everything the paging layer put on the input, the members
     *                              of the caller's own query included
     */
    private function __construct(
        private ?string $after,
        public int $limit,
        public array $members,
    ) {
    }

    /**
     * The request the paging layer put on the input, or a fault when it did not.
     */
    public static function from(mixed $input): self
    {
        if (!is_array($input)) {
            throw new ProblemException('joos.internal');
        }

        if (!array_key_exists(PagedExecution::AFTER, $input) || !array_key_exists(PagedExecution::LIMIT, $input)) {
            throw new ProblemException('joos.internal');
        }

        $after = $input[PagedExecution::AFTER];
        $limit = $input[PagedExecution::LIMIT];

        if (($after !== null && !is_string($after)) || !is_int($limit) || $limit < 1) {
            throw new ProblemException('joos.internal');
        }

        return new self($after, $limit, $input);
    }

    /**
     * The position as the id of a row, for a list whose cursor is a row id. Ids start at
     * 1, so a position that is not a positive whole number is not one this list ever
     * handed out.
     */
    public function afterRowId(): ?int
    {
        if ($this->after === null) {
            return null;
        }

        $id = filter_var($this->after, FILTER_VALIDATE_INT);

        if (!is_int($id) || $id < 1) {
            throw new ProblemException('joos.internal');
        }

        return $id;
    }
}
