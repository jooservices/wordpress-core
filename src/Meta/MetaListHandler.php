<?php

declare(strict_types=1);

namespace JOOservices\Core\Meta;

use JOOservices\Core\Capability\Contract\CapabilityHandler;
use JOOservices\Core\Capability\Pagination\PagedExecution;
use JOOservices\Core\Error\ProblemException;

/**
 * meta.list@v1: answer one page of the meta keys an object holds.
 *
 * The keys are sorted before the page is cut, because the cursor is the last key
 * given out and a walk only means the same thing twice when the order is the same
 * both times. The registered and protected flags are WordPress's own answer for
 * each key, not a guess made from the key's spelling.
 */
final readonly class MetaListHandler implements CapabilityHandler
{
    public function __construct(private MetaReader $reader)
    {
    }

    public function handle(mixed $input): mixed
    {
        if (!is_array($input)) {
            throw new ProblemException('joos.internal');
        }

        $target = MetaTarget::object($input);
        $after = $this->after($input);
        $limit = $this->limit($input);
        $keys = $this->reader->keys($target->objectType, $target->objectId);
        // WordPress answers an unordered map, so sorting is what makes the key order
        // stable and the cursor a position rather than a guess.
        usort(
            $keys,
            static fn (MetaKey $left, MetaKey $right): int => strcmp($left->key, $right->key),
        );
        $remaining = array_values(array_filter(
            $keys,
            static fn (MetaKey $key): bool => $after === null || strcmp($key->key, $after) > 0,
        ));
        $page = array_slice($remaining, 0, $limit);
        $items = [];

        foreach ($page as $key) {
            $items[] = [
                'key' => $key->key,
                'registered' => $key->registered,
                'protected' => $key->protected,
            ];
        }

        // The key of the last row, but only when another page exists. An empty page
        // cannot have one, and the count comparison is already false for it.
        $next = count($remaining) > count($page)
            ? $page[count($page) - 1]->key
            : null;

        return [
            PagedExecution::ITEMS => $items,
            // The paging layer turns that key into the cursor the caller is given.
            PagedExecution::NEXT => $next,
        ];
    }

    /**
     * The key the previous page stopped at.
     *
     * The paging layer puts it on the input, so a missing or mistyped one means this
     * ran without that layer. Refusing is the only honest answer: inventing a start
     * would silently skip or repeat rows.
     *
     * @param array<mixed> $input
     */
    private function after(array $input): ?string
    {
        if (!array_key_exists(PagedExecution::AFTER, $input)) {
            throw new ProblemException('joos.internal');
        }

        $after = $input[PagedExecution::AFTER];

        if ($after !== null && !is_string($after)) {
            throw new ProblemException('joos.internal');
        }

        return $after;
    }

    /**
     * How many rows this page may hold.
     *
     * The paging layer has already bounded it, so a missing, mistyped or empty limit
     * means this ran without that layer and there is no size that would be honest.
     *
     * @param array<mixed> $input
     */
    private function limit(array $input): int
    {
        $limit = $input[PagedExecution::LIMIT] ?? null;

        if (!is_int($limit) || $limit < 1) {
            throw new ProblemException('joos.internal');
        }

        return $limit;
    }
}
