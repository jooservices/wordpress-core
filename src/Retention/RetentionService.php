<?php

declare(strict_types=1);

namespace JOOservices\Core\Retention;

use Closure;
use JOOservices\Core\Persistence\Migration\CoreTables;
use JOOservices\Core\Persistence\Repository\AuditRepository;
use JOOservices\Core\Persistence\Repository\IdempotencyRepository;
use JOOservices\Core\Persistence\Repository\JobRepository;
use Throwable;

/**
 * Keeps the growing Core tables bounded: deletes the rows past each table's window, a
 * batch at a time, and audits the removal with its counts.
 *
 * The rule that a row still in use is never removed lives in the repositories' statements,
 * next to the columns it reads; this class decides only how much to remove and records it.
 * Without a scheduler of its own it is called by whatever one the site has: the adapter
 * runs it from cron, and an operator can run it on demand.
 */
final readonly class RetentionService
{
    public const ACTOR = 'system:retention';

    public const CAPABILITY = 'core.retention.run';

    public function __construct(
        private AuditRepository $audit,
        private JobRepository $jobs,
        private IdempotencyRepository $idempotency,
        private RetentionPolicy $policy,
    ) {
    }

    /**
     * Remove what is past its window, up to the bounds of one run, and audit it.
     *
     * Jobs go first so the idempotency records they referred to are free to follow in the
     * same run. A failure part-way still audits what was already removed and is then raised
     * again: rows that left the table must not leave without a trace.
     *
     * @return array<string, int> rows removed, by logical table name
     */
    public function run(): array
    {
        $started = hrtime(true);
        $removed = [];

        try {
            $removed[CoreTables::JOBS] = $this->sweep(
                fn (int $limit): int => $this->jobs->deleteFinishedOlderThan($this->policy->jobsDays, $limit),
            );
            $removed[CoreTables::IDEMPOTENCY] = $this->sweep(
                fn (int $limit): int => $this->idempotency->deleteExpiredUnreferenced(
                    $this->policy->idempotencyDays,
                    $limit,
                ),
            );
            $removed[CoreTables::AUDIT] = $this->sweep(
                fn (int $limit): int => $this->audit->deleteOlderThan($this->policy->auditDays, $limit),
            );
        } catch (Throwable $failure) {
            $this->record($removed, 'error', $started);

            throw $failure;
        }

        $this->record($removed, 'ok', $started);

        return $removed;
    }

    /**
     * Delete in batches until a batch comes back short or the run's bound is reached, so
     * what is left over waits for the next run instead of stretching this one.
     *
     * @param Closure(int): int $delete removes up to the given number of rows and returns how many it removed
     */
    private function sweep(Closure $delete): int
    {
        $total = 0;

        for ($batch = 0; $batch < $this->policy->maxBatches; $batch++) {
            $removed = $delete($this->policy->batchSize);
            $total += $removed;

            if ($removed < $this->policy->batchSize) {
                break;
            }
        }

        return $total;
    }

    /**
     * @param array<string, int> $removed
     */
    private function record(array $removed, string $result, int|float $started): void
    {
        $this->audit->append(
            self::ACTOR,
            self::CAPABILITY,
            $result,
            'retention-' . bin2hex(random_bytes(8)),
            intdiv((int) (hrtime(true) - $started), 1_000_000),
            json_encode(['removed' => $removed], JSON_THROW_ON_ERROR),
        );
    }
}
