<?php

declare(strict_types=1);

namespace JOOservices\Core\Cache;

/**
 * A switch whose answer was decided when it was built.
 *
 * It is what a test uses to run the handler on either side of the decision, and what a
 * host without the WordPress adapter would supply. The deployment's real answer comes
 * from the adapter, which reads it from the site.
 */
final readonly class CacheFlushGuard implements FlushSwitch
{
    /**
     * The name an operator sets to allow flushing, quoted by the refusal so they know
     * exactly what to turn on.
     */
    public const SWITCH = 'JOOS_CACHE_FLUSH';

    public function __construct(private bool $enabled)
    {
    }

    public function enabled(): bool
    {
        return $this->enabled;
    }
}
