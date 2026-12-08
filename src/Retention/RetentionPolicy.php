<?php

declare(strict_types=1);

namespace JOOservices\Core\Retention;

use JOOservices\Core\Persistence\Migration\CoreTables;

/**
 * How long each growing Core table keeps its rows, and how much one run may delete.
 *
 * The defaults live here, in one list, and are documented in docs/retention.md. A site
 * overrides a window by naming the table; a value that is not a whole number of days of
 * at least one is ignored and the default applies, because a window of zero or less would
 * make the next run delete every row, which no typo should be able to do.
 */
final readonly class RetentionPolicy
{
    /**
     * Days a row is kept, by logical table name. Audit is kept longest because it is the
     * record of who did what; finished jobs and expired idempotency records are only
     * useful for a short while after they stop mattering.
     *
     * @var array<string, int>
     */
    public const DEFAULT_DAYS = [
        CoreTables::JOBS => 30,
        CoreTables::IDEMPOTENCY => 7,
        CoreTables::AUDIT => 180,
    ];

    /** Rows one statement may delete, so no statement holds a table for long. */
    public const BATCH_SIZE = 500;

    /** Statements one run may issue per table, so a run is bounded however large the backlog. */
    public const MAX_BATCHES = 20;

    public int $jobsDays;

    public int $idempotencyDays;

    public int $auditDays;

    public int $batchSize;

    public int $maxBatches;

    /**
     * @param array<mixed> $days the site's windows by logical table name; anything unusable falls back
     */
    public function __construct(
        array $days = [],
        int $batchSize = self::BATCH_SIZE,
        int $maxBatches = self::MAX_BATCHES,
    ) {
        $this->jobsDays = self::window($days, CoreTables::JOBS);
        $this->idempotencyDays = self::window($days, CoreTables::IDEMPOTENCY);
        $this->auditDays = self::window($days, CoreTables::AUDIT);
        $this->batchSize = max(1, $batchSize);
        $this->maxBatches = max(1, $maxBatches);
    }

    /**
     * @param array<mixed> $days
     */
    private static function window(array $days, string $table): int
    {
        $wanted = filter_var($days[$table] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $wanted === false ? self::DEFAULT_DAYS[$table] : $wanted;
    }
}
