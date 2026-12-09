<?php

declare(strict_types=1);

namespace JOOservices\Core\Modules;

use JOOservices\Core\Capability\Contract\CapabilityHandler;
use JOOservices\Core\Capability\Pagination\PagedExecution;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Persistence\Repository\ModuleStateRepository;

/**
 * module.list@v1: answer one page of what the module lifecycle recorded.
 *
 * An operator diagnosing a site asks what is loaded and whether anything is broken,
 * and until this read exists only SQL can answer. The rows are the lifecycle's own:
 * this adds nothing and judges nothing, so a failed module is reported with the reason
 * the lifecycle wrote rather than one invented here.
 */
final readonly class ModuleListHandler implements CapabilityHandler
{
    /** The columns a row holds, which are the members the answer carries. */
    private const MODULE = 'module';

    private const STATE = 'state';

    private const VERSION = 'version';

    private const MESSAGE = 'message';

    private const UPDATED_AT = 'updated_at';

    public function __construct(private ModuleStateRepository $modules)
    {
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
        // The order is decided here and not in SQL. The database sorts by its own
        // collation — utf8mb4_unicode_ci puts a_b before a-b — while the cursor below
        // compares the names byte by byte, and two modules whose names differ only in
        // that way would make a page skip one of them. One comparison, used for both
        // the order and the cursor, is what makes the walk complete.
        $rows = $this->modules->all();
        usort(
            $rows,
            static fn (array $first, array $second): int => strcmp(self::module($first), self::module($second)),
        );
        $remaining = array_values(array_filter(
            $rows,
            static fn (array $row): bool => $after === null || strcmp(self::module($row), $after) > 0,
        ));
        $page = array_slice($remaining, 0, $limit);
        $items = [];

        foreach ($page as $row) {
            $items[] = [
                self::MODULE => self::module($row),
                self::STATE => self::text($row[self::STATE] ?? null),
                self::VERSION => self::text($row[self::VERSION] ?? null),
                self::MESSAGE => self::textOrNothing($row[self::MESSAGE] ?? null),
                self::UPDATED_AT => self::textOrNothing($row[self::UPDATED_AT] ?? null),
            ];
        }

        $last = $items === [] ? null : $items[count($items) - 1][self::MODULE];

        return [
            PagedExecution::ITEMS => $items,
            // The module of the last row, or null when the page already holds the
            // rest. The paging layer turns that name into the cursor.
            PagedExecution::NEXT => count($remaining) > count($page) ? $last : null,
        ];
    }

    /**
     * The module the previous page stopped at.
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

    /**
     * The name of the module a row is about, read the one way: the order, the cursor and
     * the answer all take it from here, so a row the site wrote without a name cannot be
     * ordered as one thing and filtered as another.
     *
     * @param array<string, mixed> $row
     */
    private static function module(array $row): string
    {
        return self::text($row[self::MODULE] ?? null);
    }

    /**
     * A column read as the text it holds. A row the site wrote without one is
     * answered as an empty string rather than refused: the lifecycle owns the row,
     * and a listing that failed on one odd row would hide every other module.
     */
    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    /**
     * A column that is allowed to hold nothing: a module with no failure has no
     * message, and saying null is not the same as saying the empty string.
     */
    private static function textOrNothing(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }
}
