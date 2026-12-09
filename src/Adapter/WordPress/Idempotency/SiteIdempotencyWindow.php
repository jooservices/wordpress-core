<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Idempotency;

use JOOservices\Core\Adapter\WordPress\Retention\SiteRetention;
use JOOservices\Core\Capability\Idempotency\IdempotencyWindow;

/**
 * The window this site keeps an idempotency record for: the retention it declares for the
 * table the record lives in.
 *
 * The two are one window on purpose. A record that answered a retry after the sweep had
 * removed its row would be answering from nothing, and a row kept after the record
 * stopped answering would hold its key for no reason.
 */
final readonly class SiteIdempotencyWindow implements IdempotencyWindow
{
    private const SECONDS_A_DAY = 86400;

    public function seconds(): int
    {
        return SiteRetention::policy()->idempotencyDays * self::SECONDS_A_DAY;
    }
}
