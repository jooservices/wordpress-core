<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Pipeline;

use JOOservices\Core\Identity\Actor;

/**
 * What is known about one finished dispatch: who asked, which capability, which attempt,
 * how long it took and how it ended.
 *
 * The actor is nullable because a chain can end before authentication runs, and recording
 * "nobody" would claim the anonymous caller made a request that never reached a caller.
 */
final readonly class AuditRecord
{
    public function __construct(
        public string $requestId,
        public string $capability,
        public ?Actor $actor,
        public ?string $refusal,
        public int $microseconds,
    ) {
    }
}
