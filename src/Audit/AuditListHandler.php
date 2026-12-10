<?php

declare(strict_types=1);

namespace JOOservices\Core\Audit;

use JOOservices\Core\Capability\Contract\CapabilityHandler;
use JOOservices\Core\Capability\Pagination\PagedExecution;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Persistence\Repository\AuditRepository;

/**
 * audit.list@v1: answer one page of the audit trail, newest first.
 *
 * The trail is written on every dispatch and an operator asks it who changed what, so
 * the page is read straight from the rows the pipeline wrote. The context of a row was
 * redacted when it was written and is answered as it was recorded; nothing here
 * re-reads or re-judges it.
 */
final readonly class AuditListHandler implements CapabilityHandler
{
    /** The members of the input that narrow the answer, which the repository knows by the same names. */
    private const FILTERS = ['actor', 'capability', 'request_id'];

    public function __construct(private AuditRepository $audit)
    {
    }

    public function handle(mixed $input): mixed
    {
        // The paging layer hands over an object. Anything else means this ran without
        // it, and guessing a page would skip or repeat rows without saying so.
        if (!is_array($input)) {
            throw new ProblemException('joos.internal');
        }

        $before = $this->before($input);
        $limit = $this->limit($input);
        // One row more than the page: it is never answered, it only proves the walk is
        // not over. Counting the rows instead would cost a second query on a table that
        // grows with every call.
        $rows = $this->audit->page($this->filters($input), $before, $limit + 1);
        $page = array_slice($rows, 0, $limit);
        $items = [];

        foreach ($page as $row) {
            $items[] = self::item($row);
        }

        $last = $items === [] ? null : $items[count($items) - 1]['id'];

        return [
            PagedExecution::ITEMS => $items,
            // The id of the last row answered, or null when the page already holds the
            // rest. The paging layer turns that into the cursor.
            PagedExecution::NEXT => count($rows) > $limit && $last !== null ? (string) $last : null,
        ];
    }

    /**
     * The row the previous page stopped at.
     *
     * The paging layer puts it on the input as the text it was given, so a missing,
     * mistyped or non-numeric one means this ran without that layer, and refusing is the
     * only honest answer: inventing a start would silently skip or repeat rows.
     *
     * @param array<mixed> $input
     */
    private function before(array $input): ?int
    {
        if (!array_key_exists(PagedExecution::AFTER, $input)) {
            throw new ProblemException('joos.internal');
        }

        $after = $input[PagedExecution::AFTER];

        if ($after === null) {
            return null;
        }

        $id = is_string($after) ? filter_var($after, FILTER_VALIDATE_INT) : false;

        if (!is_int($id) || $id < 1) {
            throw new ProblemException('joos.internal');
        }

        return $id;
    }

    /**
     * How many rows this page may hold. The paging layer has already bounded it.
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

    /**
     * The filters the caller named. Validation judged them before this ran, so one that
     * is empty or not text means this ran without it, and dropping it would widen the
     * answer without saying so.
     *
     * @param array<mixed> $input
     * @return array{actor?: string, capability?: string, request_id?: string}
     */
    private function filters(array $input): array
    {
        $filters = [];

        foreach (self::FILTERS as $name) {
            if (!array_key_exists($name, $input)) {
                continue;
            }

            $value = $input[$name];

            if (!is_string($value) || $value === '') {
                throw new ProblemException('joos.internal');
            }

            $filters[$name] = $value;
        }

        return $filters;
    }

    /**
     * One row as the answer carries it. A row the site wrote without a column is still
     * listed: a page that failed on one odd row would hide every other row on it.
     *
     * @param array<string, string|null> $row
     * @return array{
     *     id: int,
     *     actor: string,
     *     capability: string,
     *     result: string,
     *     request_id: string,
     *     duration_ms: int,
     *     context: mixed,
     *     created_at: string
     * }
     */
    private static function item(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'actor' => $row['actor'] ?? '',
            'capability' => $row['capability'] ?? '',
            'result' => $row['result'] ?? '',
            'request_id' => $row['request_id'] ?? '',
            'duration_ms' => (int) ($row['duration_ms'] ?? 0),
            'context' => self::context($row['context'] ?? null),
            'created_at' => $row['created_at'] ?? '',
        ];
    }

    /**
     * The recorded input as the JSON it was, or null when there is none or it cannot be
     * read: the row is still the operator's evidence that the call happened.
     */
    private static function context(?string $recorded): mixed
    {
        if ($recorded === null || $recorded === '') {
            return null;
        }

        $decoded = json_decode($recorded, false);

        return json_last_error() === JSON_ERROR_NONE ? $decoded : null;
    }
}
