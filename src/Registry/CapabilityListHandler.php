<?php

declare(strict_types=1);

namespace JOOservices\Core\Registry;

use JOOservices\Core\Capability\Contract\CapabilityContract;
use JOOservices\Core\Capability\Contract\CapabilityHandler;
use JOOservices\Core\Capability\Pagination\PagedExecution;
use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Error\ProblemException;

/**
 * capability.list@v1: answer one page of the capabilities this installation registered.
 *
 * A screen that drives Core, and a runner that builds a form from a schema, both need
 * the registry itself. Without this read they would hold a copy of the contract, and a
 * copy drifts: the generated client exists to stop exactly that. The answer therefore
 * comes from the live registry of this process, so a module that registered a
 * capability of its own is listed beside Core's without anything else being told.
 */
final readonly class CapabilityListHandler implements CapabilityHandler
{
    public function __construct(
        private CapabilityRegistry $registry,
        private ContractDescription $description,
    ) {
    }

    public function handle(mixed $input): mixed
    {
        // The paging layer hands over an object. Anything else means this ran without
        // it, and guessing a page would skip or repeat entries without saying so.
        if (!is_array($input)) {
            throw new ProblemException('joos.internal');
        }

        $after = $this->after($input);
        $limit = $this->limit($input);
        $contracts = $this->registry->contracts();
        // The registry answers in registration order, which depends on which areas and
        // modules booted first. A cursor needs an order that does not move between two
        // requests, so the page is ordered by the key and walked by the same comparison.
        usort(
            $contracts,
            static fn (CapabilityContract $first, CapabilityContract $second): int => strcmp(
                $first->key->toString(),
                $second->key->toString(),
            ),
        );
        $remaining = array_values(array_filter(
            $contracts,
            static fn (CapabilityContract $contract): bool => $after === null
                || strcmp($contract->key->toString(), $after) > 0,
        ));
        $page = array_slice($remaining, 0, $limit);
        $items = [];

        foreach ($page as $contract) {
            $items[] = $this->description->describe($contract);
        }

        $last = $page === [] ? null : $page[count($page) - 1]->key->toString();

        return [
            PagedExecution::ITEMS => $items,
            // The key of the last entry, or null when the page already holds the rest.
            // The paging layer turns that key into the cursor.
            PagedExecution::NEXT => count($remaining) > count($page) ? $last : null,
        ];
    }

    /**
     * The key the previous page stopped at.
     *
     * The paging layer puts it on the input, so a missing or mistyped one means this
     * ran without that layer. Refusing is the only honest answer: inventing a start
     * would silently skip or repeat entries.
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
     * How many entries this page may hold.
     *
     * The paging layer has already bounded it, so a missing, mistyped or empty limit
     * means this ran without that layer and there is no size that would be honest.
     *
     * @param array<mixed> $input
     */
    private function limit(array $input): int
    {
        if (!array_key_exists(PagedExecution::LIMIT, $input)) {
            throw new ProblemException('joos.internal');
        }

        $limit = $input[PagedExecution::LIMIT];

        if (!is_int($limit) || $limit < 1) {
            throw new ProblemException('joos.internal');
        }

        return $limit;
    }
}
