<?php

declare(strict_types=1);

namespace JOOservices\Core\Audit;

use JOOservices\Core\Capability\Contract\CapabilityHandler;
use JOOservices\Core\Capability\Pagination\PageRequest;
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
        // The paging layer hands over the position and the size. Without them this ran
        // without it, and guessing a page would skip or repeat rows without saying so.
        $request = PageRequest::from($input);
        $input = is_array($input) ? $input : [];
        // One row more than the page: it is never answered, it only proves the walk is
        // not over. Counting the rows instead would cost a second query on a table that
        // grows with every call.
        $rows = $this->audit->page($this->filters($input), $request->afterRowId(), $request->limit + 1);
        $page = array_slice($rows, 0, $request->limit);
        $items = [];

        $last = 0;

        foreach ($page as $row) {
            $answered = self::item($row);
            $items[] = $answered;
            $last = $answered['id'];
        }

        return [
            PagedExecution::ITEMS => $items,
            // The id of the last row answered (the page is never empty when there is more
            // to read, because its size is at least one), or null when the page already
            // holds the rest. The paging layer turns that into the cursor.
            PagedExecution::NEXT => count($rows) > $request->limit ? (string) $last : null,
        ];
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
