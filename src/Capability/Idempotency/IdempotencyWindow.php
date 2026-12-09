<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Idempotency;

/**
 * How long a recorded attempt answers the retries of its key, in seconds.
 *
 * It is a port rather than a value on the stage because the window is the site's, and
 * the site is only there to be asked once a request is being served: a container that
 * read it while building services would need WordPress to be loaded to build anything.
 */
interface IdempotencyWindow
{
    public function seconds(): int;
}
