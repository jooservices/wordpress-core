<?php

declare(strict_types=1);

namespace JOOservices\Core\Cache;

/**
 * Whether this deployment allows a cache flush at all.
 *
 * It is a port because the answer belongs to the deployment and not to Core: a site
 * decides whether an operator may empty its shared object cache, and Core only asks.
 * A constant compiled into Core would be no switch at all, because nobody outside Core
 * could turn it on.
 */
interface FlushSwitch
{
    public function enabled(): bool;
}
