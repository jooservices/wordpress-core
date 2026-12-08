<?php

declare(strict_types=1);

namespace JOOservices\Core\Settings;

use JOOservices\Core\Audit\Redactor;
use JOOservices\Core\Capability\Contract\CapabilityHandler;
use JOOservices\Core\Capability\Pagination\PagedExecution;
use JOOservices\Core\Error\ProblemException;

/**
 * settings.list@v1: answer one page of the settings Core will talk about.
 *
 * A caller that can read one option still cannot discover the rest, so the page is
 * the allowlist rather than a search of whatever the site stores. Each value is put
 * through the same redactor a single read uses, because this answer is the copy that
 * ends up in logs and bug reports.
 */
final readonly class SettingsListHandler implements CapabilityHandler
{
    public function __construct(
        private ExposedSettings $exposed,
        private SettingsReader $reader,
        private Redactor $redactor,
    ) {
    }

    public function handle(mixed $input): mixed
    {
        // The paging layer hands over an object. Anything else means this ran without
        // it, and guessing a page would skip or repeat rows without saying so.
        if (!is_array($input)) {
            throw new ProblemException('joos.internal');
        }

        $after = $this->after($input);
        $limit = $this->limit($input);
        $keys = $this->exposed->keys();
        // The same ordering the key comparison below uses, so the next page starts
        // where this one stopped. The allowlist is what makes that order stable.
        sort($keys);
        $remaining = array_values(array_filter(
            $keys,
            static fn (string $key): bool => $after === null || $key > $after,
        ));
        $page = array_slice($remaining, 0, $limit);
        $items = [];

        foreach ($page as $key) {
            $items[] = [
                'key' => $key,
                'value' => $this->redactor->redact($this->reader->read($key), $key),
            ];
        }

        $last = $page === [] ? null : $page[count($page) - 1];

        return [
            PagedExecution::ITEMS => $items,
            // The key of the last row, or null when the page already holds the rest.
            // The paging layer turns that key into the cursor the caller is given.
            PagedExecution::NEXT => count($remaining) > count($page) ? $last : null,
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
